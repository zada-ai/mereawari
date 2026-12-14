<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceReview;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Services\EcommerceHealthService;
use Modules\Ecommerce\Services\EcommerceReviewService;

/**
 * Reviews and questions: who may review, the rating maths, moderation, the seller's reply, the APIs and the admin queue.
 */
class ReviewsTest extends EcommerceReturnTestCase
{
    private function reviews(): EcommerceReviewService
    {
        return app(EcommerceReviewService::class);
    }

    private function code(callable $fn): ?string
    {
        try {
            $fn();
        } catch (EcommerceOrderException $e) {
            return $e->errorCode;
        }

        return null;
    }

    private function eve(): \App\Models\User
    {
        return \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve Adams', 'mobile' => '8'.random_int(1000000, 9999999)]));
    }

    private function teeProduct(): int
    {
        return (int) $this->variant()->ecommerce_product_id;
    }

    private function seller(): void
    {
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->seller->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($this->seller->user_id));
    }

    // ------------------------------------------------------------------ eligibility

    public function test_only_delivered_lines_of_my_own_orders_can_be_reviewed_once(): void
    {
        $placed = $this->place('cod', 1);   // not delivered
        $sub = $this->delivered();
        $items = $this->reviews()->reviewable($this->user);

        $this->assertEqualsCanonicalizing([$this->teeItem, $this->oddItem], $items->pluck('id')->all());
        $this->assertCount(0, $this->reviews()->reviewable($this->eve()));
        $this->assertNotNull($placed);

        $notDelivered = $placed->subOrders[0]->items()->value('id');
        $this->assertSame('not_delivered', $this->code(fn () => $this->reviews()->create($this->user, $notDelivered, 5, null, null)));
        $this->assertSame('not_found', $this->code(fn () => $this->reviews()->create($this->eve(), $this->teeItem, 5, null, null)));
        $this->assertSame('invalid_rating', $this->code(fn () => $this->reviews()->create($this->user, $this->teeItem, 6, null, null)));

        $this->reviews()->create($this->user, $this->teeItem, 5, 'Great', 'Fits well');
        $this->assertSame('already_reviewed', $this->code(fn () => $this->reviews()->create($this->user, $this->teeItem, 4, null, null)));
        $this->assertSame([$this->oddItem], $this->reviews()->reviewable($this->user)->pluck('id')->all());

        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['delivered_at' => now()->subDays(100)]);
        $this->assertSame('review_closed', $this->code(fn () => $this->reviews()->create($this->user, $this->oddItem, 5, null, null)));
    }

    // ------------------------------------------------------------------ the maths

    public function test_averages_follow_every_create_edit_delete_and_hide(): void
    {
        $this->delivered();
        $r1 = $this->reviews()->create($this->user, $this->teeItem, 5, null, 'Lovely');
        $r2 = $this->reviews()->create($this->user, $this->oddItem, 2, null, 'Meh');
        $odd = DB::table('ecommerce_sub_order_items')->where('id', $this->oddItem)->value('ecommerce_product_id');
        $tee = $this->teeProduct();
        $store = fn () => DB::table('ecommerce_stores')->where('id', $this->seller->id)->first();

        $this->assertEquals(5.0, (float) DB::table('ecommerce_products')->where('id', $tee)->value('rating_avg'));
        $this->assertEquals(2.0, (float) DB::table('ecommerce_products')->where('id', $odd)->value('rating_avg'));
        $this->assertSame(2, (int) $store()->rating_count);
        $this->assertEquals(3.5, (float) $store()->rating, 'the store averages across its products');

        $this->reviews()->update($this->user, $r2->id, 4, null, 'Better on second look');
        $this->assertEquals(4.5, (float) $store()->rating);

        $this->reviews()->hide($r1->id, 9, 'Not about the product');
        $this->assertSame(0, (int) DB::table('ecommerce_products')->where('id', $tee)->value('rating_count'));
        $this->assertEquals(4.0, (float) $store()->rating);

        $this->reviews()->restore($r1->id, 9);
        $this->assertEquals(4.5, (float) $store()->rating);
        $this->reviews()->delete($this->user, $r2->id);
        $this->assertSame(1, (int) $store()->rating_count);
        $this->assertTrue(app(EcommerceHealthService::class)->run()['ok']);
    }

    // ------------------------------------------------------------------ moderation

    public function test_text_with_a_phone_number_a_link_or_a_banned_word_waits_for_an_admin(): void
    {
        $this->delivered();
        \App\Models\Setting::query()->updateOrCreate(['name' => 'ecommerce_review_banned_words'], ['value' => 'scam, fraud']);
        $cases = [[$this->teeItem, 'Call me on +91 98765 43210'], [$this->oddItem, 'See www.example.com for a better deal']];
        foreach ($cases as [$item, $text]) {
            $r = $this->reviews()->create($this->user, $item, 1, null, $text);
            $this->assertSame('flagged', $r->status);
        }
        $this->assertSame(0, (int) DB::table('ecommerce_stores')->where('id', $this->seller->id)->value('rating_count'), 'flagged reviews count nowhere');

        $this->delivered();
        $bad = $this->reviews()->create($this->user, $this->teeItem, 1, 'This is a SCAM', null);
        $this->assertSame('flagged', $bad->status);

        $this->reviews()->restore($bad->id, 9);
        $this->assertSame(1, (int) DB::table('ecommerce_stores')->where('id', $this->seller->id)->value('rating_count'));
    }

    public function test_three_different_reporters_hold_a_review_and_the_author_cannot_report_it(): void
    {
        $this->delivered();
        $r = $this->reviews()->create($this->user, $this->teeItem, 5, null, 'Fine');
        $a = $this->eve()->id;
        $b = $this->eve()->id;
        $c = $this->eve()->id;

        $this->reviews()->report($a, $r->id, 'spam');
        $this->reviews()->report($a, $r->id, 'spam again');
        $this->reviews()->report($b, $r->id, null);
        $this->assertSame('published', $r->fresh()->status);
        $this->assertSame(2, $r->fresh()->report_count, 'the same reporter counts once');
        $this->reviews()->report($c, $r->id, null);
        $this->assertSame('flagged', $r->fresh()->status);
        $this->assertSame(0, (int) DB::table('ecommerce_products')->where('id', $this->teeProduct())->value('rating_count'));

        $this->assertSame('not_found', $this->code(fn () => $this->reviews()->report($this->user->id, $r->id, null)));
        $this->reviews()->restore($r->id, 9);
        $this->assertSame(['published', 0], [$r->fresh()->status, $r->fresh()->report_count]);
    }

    public function test_a_review_can_be_changed_for_seven_days_by_its_author_only(): void
    {
        $this->delivered();
        $r = $this->reviews()->create($this->user, $this->teeItem, 3, null, 'ok');
        $this->assertSame('not_found', $this->code(fn () => $this->reviews()->update($this->eve(), $r->id, 5, null, null)));
        $this->assertTrue($this->reviews()->update($this->user, $r->id, 4, null, 'good')->edited_at !== null);

        DB::table('ecommerce_reviews')->where('id', $r->id)->update(['created_at' => now()->subDays(8)]);
        $this->assertSame('edit_closed', $this->code(fn () => $this->reviews()->update($this->user, $r->id, 5, null, null)));
        $this->reviews()->delete($this->user, $r->id);   // deleting is always allowed
        $this->assertSame(0, EcommerceReview::query()->count());
    }

    // ------------------------------------------------------------------ the seller's reply

    public function test_a_seller_replies_once_and_can_change_it_for_a_week(): void
    {
        $this->recordFirebase();
        $this->delivered();
        $r = $this->reviews()->create($this->user, $this->teeItem, 4, null, 'Nice');

        $this->assertSame('not_found', $this->code(fn () => $this->reviews()->reply($this->makeSeller('Rival', self::ZONE_A)->id, $r->id, 'Thanks')));
        $this->assertSame('empty_reply', $this->code(fn () => $this->reviews()->reply($this->seller->id, $r->id, ' ')));

        $this->reviews()->reply($this->seller->id, $r->id, 'Thank you!');
        $this->assertStringContainsString('replied', collect($this->pushesTo('customer-token'))->last()['title']);
        $this->reviews()->reply($this->seller->id, $r->id, 'Thank you, come again!');
        $this->assertSame(1, DB::table('ecommerce_review_replies')->count());
        $this->assertSame('Thank you, come again!', DB::table('ecommerce_review_replies')->value('body'));

        DB::table('ecommerce_review_replies')->update(['created_at' => now()->subDays(9)]);
        $this->assertSame('edit_closed', $this->code(fn () => $this->reviews()->reply($this->seller->id, $r->id, 'Changed my mind')));

        $hidden = $this->reviews()->create($this->user, $this->oddItem, 1, null, 'bad');
        $this->reviews()->hide($hidden->id, 9, 'abuse');
        $this->assertSame('review_hidden', $this->code(fn () => $this->reviews()->reply($this->seller->id, $hidden->id, 'Sorry')));
    }

    // ------------------------------------------------------------------ the customer API

    public function test_the_public_list_shows_published_reviews_with_a_summary_and_no_ids(): void
    {
        $this->delivered();
        $this->reviews()->create($this->user, $this->teeItem, 5, 'Great', 'Loved it');
        $this->reviews()->create($this->user, $this->oddItem, 1, null, 'Call 9876543210 now');   // flagged
        $this->reviews()->reply($this->seller->id, EcommerceReview::query()->where('status', 'published')->value('id'), 'Thanks!');

        $json = $this->getJson('/api/v1/ecommerce/products/'.$this->teeProduct().'/reviews')->assertOk()->json();
        $this->assertSame(1, $json['meta']['summary']['count']);
        $this->assertEquals(5.0, $json['meta']['summary']['average']);
        $this->assertSame(1, $json['meta']['summary']['distribution'][5]);
        $row = $json['data'][0];
        $this->assertSame('Great', $row['title']);
        $this->assertSame('Thanks!', $row['reply']['body']);
        $this->assertArrayNotHasKey('user_id', $row);
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]+( [A-Z]\.)?$/', $row['author']);

        $odd = DB::table('ecommerce_sub_order_items')->where('id', $this->oddItem)->value('ecommerce_product_id');
        $this->assertCount(0, $this->getJson("/api/v1/ecommerce/products/{$odd}/reviews")->json('data'), 'a flagged review is not public');
        $this->getJson('/api/v1/ecommerce/products/999999/reviews')->assertNotFound();
        $this->assertEquals(5.0, $this->getJson('/api/v1/ecommerce/products/'.$this->teeProduct(), ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'])->json('data.rating'));
    }

    public function test_writing_editing_reporting_through_the_api_with_photos(): void
    {
        Storage::fake('local');
        $this->delivered();
        Sanctum::actingAs($this->user);

        $eligible = $this->getJson('/api/v1/ecommerce/reviews/eligible')->assertOk()->json('data');
        $this->assertCount(2, $eligible);

        $this->post("/api/v1/ecommerce/order-items/{$this->teeItem}/review", ['rating' => 6], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post("/api/v1/ecommerce/order-items/{$this->teeItem}/review", ['rating' => 5, 'photos' => [UploadedFile::fake()->create('x.php', 5, 'application/x-php')]], ['Accept' => 'application/json'])->assertStatus(422);
        $made = $this->post("/api/v1/ecommerce/order-items/{$this->teeItem}/review", ['rating' => 5, 'title' => 'Great', 'body' => 'Fits', 'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')]], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertCount(2, $made['photos']);
        $this->assertSame('published', $made['status']);
        $this->post("/api/v1/ecommerce/order-items/{$this->teeItem}/review", ['rating' => 4], ['Accept' => 'application/json'])->assertStatus(409)->assertJsonPath('error_code', 'already_reviewed');

        $this->putJson("/api/v1/ecommerce/reviews/{$made['id']}", ['rating' => 4, 'body' => 'Fits, a bit long'])->assertOk()->assertJsonPath('data.rating', 4)->assertJsonPath('data.edited', true);
        $this->assertCount(1, $this->getJson('/api/v1/ecommerce/reviews/mine')->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/ecommerce/reviews/eligible')->json('data'));

        Sanctum::actingAs($this->eve());
        $this->putJson("/api/v1/ecommerce/reviews/{$made['id']}", ['rating' => 1])->assertNotFound();
        $this->deleteJson("/api/v1/ecommerce/reviews/{$made['id']}")->assertNotFound();
        $this->postJson("/api/v1/ecommerce/reviews/{$made['id']}/report", ['reason' => 'fake'])->assertOk();

        Sanctum::actingAs($this->user);
        $this->deleteJson("/api/v1/ecommerce/reviews/{$made['id']}")->assertOk();
        $this->assertSame(0, EcommerceReview::query()->count());
    }

    // ------------------------------------------------------------------ the seller API and questions

    public function test_the_seller_inbox_replies_and_reports(): void
    {
        $this->delivered();
        $r = $this->reviews()->create($this->user, $this->teeItem, 2, 'Slow', 'Took long');
        $this->seller();

        $inbox = $this->getJson('/api/v1/ecommerce/store/reviews')->assertOk()->json();
        $this->assertSame(1, $inbox['meta']['counts']['new']);
        $this->assertSame('Tee', $inbox['data'][0]['product_name']);
        $this->assertTrue($inbox['data'][0]['can_reply']);

        $this->postJson("/api/v1/ecommerce/store/reviews/{$r->id}/reply", ['body' => 'x'])->assertStatus(422);
        $this->postJson("/api/v1/ecommerce/store/reviews/{$r->id}/reply", ['body' => 'Sorry about the wait'])->assertOk()->assertJsonPath('data.reply.body', 'Sorry about the wait');
        $this->assertSame(0, $this->getJson('/api/v1/ecommerce/store/reviews')->json('meta.counts.new'));
        $this->assertCount(1, $this->getJson('/api/v1/ecommerce/store/reviews?tab=all')->json('data'));
        $this->postJson("/api/v1/ecommerce/store/reviews/{$r->id}/report", ['reason' => 'unfair'])->assertOk();
    }

    public function test_another_seller_cannot_see_or_answer_them(): void
    {
        $this->delivered();
        $r = $this->reviews()->create($this->user, $this->teeItem, 2, null, 'meh');
        $other = $this->makeSeller('Rival', self::ZONE_A);
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $other->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($other->user_id));

        $this->getJson('/api/v1/ecommerce/store/reviews?tab=all')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/ecommerce/store/reviews/{$r->id}/reply", ['body' => 'hello there'])->assertNotFound();
        $this->postJson("/api/v1/ecommerce/store/reviews/{$r->id}/report", [])->assertNotFound();
    }

    public function test_a_question_is_public_only_once_the_seller_has_answered_it(): void
    {
        $this->recordFirebase();
        $product = $this->teeProduct();
        Sanctum::actingAs($this->user);

        $this->postJson("/api/v1/ecommerce/products/{$product}/questions", ['question' => 'hi'])->assertStatus(422);
        $q = $this->postJson("/api/v1/ecommerce/products/{$product}/questions", ['question' => 'Does it shrink after washing?'])->assertCreated()->json('data');
        $this->assertCount(0, $this->getJson("/api/v1/ecommerce/products/{$product}/questions")->json('data'), 'unanswered: not on the page');
        $this->assertStringContainsString('question', strtolower(collect($this->pushesTo('seller-token'))->last()['title']));

        $this->app->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        $this->seller();
        $inbox = $this->getJson('/api/v1/ecommerce/store/questions')->assertOk()->json();
        $this->assertSame(1, $inbox['meta']['counts']['unanswered']);
        $this->postJson("/api/v1/ecommerce/store/questions/{$q['id']}/answer", ['answer' => 'A little, wash cold.'])->assertOk()->assertJsonPath('data.answer', 'A little, wash cold.');
        $this->postJson("/api/v1/ecommerce/store/questions/{$q['id']}/answer", ['answer' => 'Again'])->assertStatus(409);

        $public = $this->getJson("/api/v1/ecommerce/products/{$product}/questions")->json('data');
        $this->assertSame('A little, wash cold.', $public[0]['answer']);
        $this->assertStringContainsString('answered', strtolower(collect($this->pushesTo('customer-token'))->last()['title']));
    }

    public function test_questions_are_limited_and_suspicious_ones_stay_hidden(): void
    {
        $product = $this->teeProduct();
        for ($i = 0; $i < 5; $i++) {
            $this->reviews()->ask($this->user, $product, "Question number {$i} about it?");
        }
        $this->assertSame('too_many_open', $this->code(fn () => $this->reviews()->ask($this->user, $product, 'One more question here?')));

        $q = $this->reviews()->ask($this->eve(), $product, 'Message me on www.shop.example for cheaper');
        $this->assertSame('hidden', $q->status);
    }

    // ------------------------------------------------------------------ the admin queue

    public function test_the_admin_queue_lists_what_waits_and_hides_or_publishes_with_a_trail(): void
    {
        $this->delivered();
        $flagged = $this->reviews()->create($this->user, $this->teeItem, 1, null, 'Text me 9876543210');
        $fine = $this->reviews()->create($this->user, $this->oddItem, 5, null, 'Good');
        $admin = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Admin']));
        Sanctum::actingAs($admin);
        $this->withoutMiddleware();

        $rows = $this->getJson('/ecommerce/admin/reviews/list')->assertOk()->json('data');
        $this->assertSame([$flagged->id], array_column($rows, 'id'));

        $this->postJson("/ecommerce/admin/reviews/{$fine->id}/hide", [])->assertStatus(422);
        $this->postJson("/ecommerce/admin/reviews/{$fine->id}/hide", ['reason' => 'Off topic'])->assertOk()->assertJsonPath('status', 'hidden');
        $this->postJson("/ecommerce/admin/reviews/{$flagged->id}/restore")->assertOk()->assertJsonPath('status', 'published');
        $this->assertSame(0, count($this->getJson('/ecommerce/admin/reviews/list')->json('data')));
        $this->assertSame(['hide_review', 'restore_review'], \Modules\Ecommerce\Models\EcommerceAdminAction::query()->orderBy('id')->pluck('action')->all());
        $this->getJson('/ecommerce/admin/reviews/list?status=hidden')->assertJsonPath('data.0.hidden_reason', 'Off topic');

        $q = $this->reviews()->ask($this->user, $this->teeProduct(), 'A fair question about sizes?');
        $this->postJson("/ecommerce/admin/reviews/questions/{$q->id}/hide")->assertOk()->assertJsonPath('status', 'hidden');
        $this->getJson('/ecommerce/admin/reviews/list?kind=questions&status=hidden')->assertJsonPath('total', 1);
    }

    public function test_the_health_check_finds_a_rating_that_no_longer_matches_its_reviews(): void
    {
        $this->delivered();
        $this->reviews()->create($this->user, $this->teeItem, 4, null, 'Good');
        DB::table('ecommerce_products')->where('id', $this->teeProduct())->update(['rating_count' => 9]);

        $codes = collect(app(EcommerceHealthService::class)->run()['findings'])->pluck('code')->all();
        $this->assertContains('product_rating_drift', $codes);
    }

    /** Real JSON for the Flutter contract tests (only when ECOMMERCE_DUMP_FIXTURES is set). */
    public function test_dump_review_fixtures(): void
    {
        $dir = getenv('ECOMMERCE_DUMP_FIXTURES');
        if (! $dir) {
            $this->markTestSkipped('Set ECOMMERCE_DUMP_FIXTURES=<dir> to write fixtures.');
        }
        @mkdir($dir, 0777, true);
        $dump = fn (string $name, $json) => file_put_contents(rtrim($dir, '/')."/{$name}.json", json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $this->delivered();
        Sanctum::actingAs($this->user);
        $dump('customer_reviews_eligible', $this->getJson('/api/v1/ecommerce/reviews/eligible')->assertOk()->json());
        $dump('customer_review_created', $this->postJson("/api/v1/ecommerce/order-items/{$this->teeItem}/review", ['rating' => 4, 'title' => 'Good fit', 'body' => 'Soft cotton, runs a little long.'])->assertCreated()->json());
        $dump('customer_review_error', $this->postJson("/api/v1/ecommerce/order-items/{$this->teeItem}/review", ['rating' => 5])->assertStatus(409)->json());
        $id = EcommerceReview::query()->value('id');
        $this->reviews()->reply($this->seller->id, $id, 'Thanks for the feedback!');
        $dump('customer_product_reviews', $this->getJson('/api/v1/ecommerce/products/'.$this->teeProduct().'/reviews')->assertOk()->json());
        $dump('customer_reviews_mine', $this->getJson('/api/v1/ecommerce/reviews/mine')->assertOk()->json());
        $q = $this->postJson('/api/v1/ecommerce/products/'.$this->teeProduct().'/questions', ['question' => 'Does it shrink after washing?'])->assertCreated()->json();
        $dump('customer_question_created', $q);

        $this->app->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        $this->seller();
        $dump('store_questions', $this->getJson('/api/v1/ecommerce/store/questions')->assertOk()->json());
        $dump('store_review_answered', $this->getJson('/api/v1/ecommerce/store/reviews?tab=all')->assertOk()->json());
        $other = $this->delivered();
        $this->reviews()->create($this->user, $other->items()->value('id'), 2, 'Slow', 'Took a week to arrive');
        $dump('store_reviews_new', $this->getJson('/api/v1/ecommerce/store/reviews')->assertOk()->json());
        $this->postJson('/api/v1/ecommerce/store/questions/'.$q['data']['id'].'/answer', ['answer' => 'A little, wash cold.'])->assertOk();
        $dump('customer_questions_public', $this->getJson('/api/v1/ecommerce/products/'.$this->teeProduct().'/questions')->assertOk()->json());
        $this->assertTrue(true);
    }
}
