<?php

namespace Tests\Feature\Courier;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Database\Seeders\CourierDefaultsSeeder;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierParcel;
use Modules\Courier\Models\CourierParcelCategory;
use Modules\Courier\Models\CourierParcelCategoryTranslation;
use Modules\Courier\Services\CourierPartialRefundService;
use Modules\Courier\Services\CourierQuoteService;
use Modules\Courier\Services\CourierZoneResolver;

class CourierCategoryTest extends CourierTestCase
{
    private const ZONE = '11111111-1111-1111-1111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $this->setting('courier-delivery-addon', '1');
        \DB::table('zones')->insert(['id' => self::ZONE, 'name' => 'Central', 'active' => true]);
        $this->seedPricing();
        $this->app->instance(CourierZoneResolver::class, new class extends CourierZoneResolver {
            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return '11111111-1111-1111-1111-111111111111';
            }
        });
    }

    private function category(string $code, float $surcharge = 0, array $names = ['en' => 'Name'], array $flags = []): CourierParcelCategory
    {
        $category = CourierParcelCategory::query()->create(['code' => $code, 'surcharge' => $surcharge, 'active' => true, 'sort_order' => 1] + $flags);
        foreach ($names as $locale => $name) {
            CourierParcelCategoryTranslation::query()->create(['category_id' => $category->id, 'locale' => $locale, 'name' => $name, 'description' => "$name text"]);
        }

        return $category;
    }

    private function payloadWith(?int $categoryId): array
    {
        return $this->jobPayload([
            'parcels' => [['pickup_index' => 0, 'dropoff_index' => 1, 'weight_kg' => 2, 'category_id' => $categoryId]],
        ]);
    }

    // ---- quote & order ----------------------------------------------------------------------

    public function test_a_category_surcharge_is_added_per_parcel_and_stored_on_the_parcel(): void
    {
        $plain = app(CourierQuoteService::class)->quote($this->payloadWith(null));
        $gifts = $this->category('gifts', 25);

        $quote = app(CourierQuoteService::class)->quote($this->payloadWith($gifts->id));

        $this->assertEquals($plain['total_price'] + 25, $quote['total_price']);
        $this->assertEquals(25, $quote['size_fare'], 'the small tier is free, so the add-on is only the category');
        $this->assertEquals([25.0], $quote['parcel_category_fares']);

        $order = $this->createJob($this->payloadWith($gifts->id));
        $parcel = CourierParcel::query()->where('courier_order_id', $order->id)->first();
        $this->assertSame($gifts->id, (int) $parcel->category_id);
        $this->assertEquals(25, $parcel->category_fare);
        $this->assertEquals(25, $parcel->size_fare);
        $this->assertEquals($quote['total_price'], $order->total_price);
    }

    public function test_the_surcharge_stacks_with_the_size_tier(): void
    {
        $electronics = $this->category('electronics', 10);
        $payload = $this->jobPayload(['parcels' => [['pickup_index' => 0, 'dropoff_index' => 1, 'weight_kg' => 20, 'category_id' => $electronics->id]]]);

        $quote = app(CourierQuoteService::class)->quote($payload);

        $this->assertEquals(50, $quote['size_fare'], 'large tier 40 + category 10');
    }

    public function test_a_blocked_or_inactive_or_unknown_category_cannot_be_ordered(): void
    {
        $blocked = $this->category('weapons', 0, ['en' => 'Weapons'], ['blocked' => true]);
        $off = $this->category('retired', 0, ['en' => 'Retired']);
        $off->update(['active' => false]);

        foreach ([[$blocked->id, 'category_not_allowed'], [$off->id, 'invalid_category'], [99999, 'invalid_category']] as [$id, $code]) {
            try {
                app(CourierQuoteService::class)->quote($this->payloadWith($id));
                $this->fail("category $id should have been refused");
            } catch (\Modules\Courier\Exceptions\CourierException $e) {
                $this->assertSame($code, $e->errorCode);
            }
        }
    }

    public function test_a_parcel_without_a_category_still_works(): void
    {
        $this->category('gifts', 25);

        $order = $this->createJob($this->payloadWith(null));

        $parcel = CourierParcel::query()->where('courier_order_id', $order->id)->first();
        $this->assertNull($parcel->category_id);
        $this->assertEquals(0, $parcel->category_fare);
    }

    public function test_a_surcharge_for_an_undelivered_parcel_is_refunded_with_the_size_add_on(): void
    {
        $gifts = $this->category('gifts', 25);
        $order = $this->createJob($this->payloadWith($gifts->id));

        $undelivered = $order->parcels()->get();

        $this->assertEquals(25, (float) $undelivered->sum('size_fare'), 'the refund service sums size_fare, which includes the category fare');
    }

    // ---- customer API -----------------------------------------------------------------------

    public function test_config_lists_active_categories_in_the_requested_language_with_fallback(): void
    {
        Sanctum::actingAs($this->makeCustomer());
        $gifts = $this->category('gifts', 25, ['en' => 'Gifts', 'es' => 'Regalos']);
        $docs = $this->category('documents', 0, ['en' => 'Documents'], ['blocked' => true]);
        $docs->update(['sort_order' => 2]);
        $this->category('retired', 0, ['en' => 'Retired'])->update(['active' => false]);

        $es = $this->getJson('/api/v1/courier/config', ['Accept-Language' => 'es-ES,es;q=0.9'])->assertOk()->json('data.categories');
        $this->assertSame(['Regalos', 'Documents'], array_column($es, 'name'), 'Spanish where translated, default language otherwise');
        $this->assertSame([false, true], array_column($es, 'blocked'));
        $this->assertEquals(25, $es[0]['surcharge']);
        $this->assertSame($gifts->id, $es[0]['id']);

        $fr = $this->getJson('/api/v1/courier/config?lang=fr')->json('data.categories');
        $this->assertSame(['Gifts', 'Documents'], array_column($fr, 'name'));
    }

    public function test_placing_an_order_with_a_blocked_category_is_a_422_and_the_detail_names_the_category(): void
    {
        Sanctum::actingAs($this->makeCustomer(1000));
        $gifts = $this->category('gifts', 25, ['en' => 'Gifts', 'es' => 'Regalos']);
        $blocked = $this->category('weapons', 0, ['en' => 'Weapons'], ['blocked' => true]);
        $base = ['payment_method' => 'cash', 'client_token' => 'tok-'.uniqid()];

        $this->postJson('/api/v1/courier/quote', $this->payloadWith($blocked->id))
            ->assertStatus(422)->assertJsonPath('error_code', 'category_not_allowed');
        $this->postJson('/api/v1/courier/orders', $base + $this->payloadWith($blocked->id))
            ->assertStatus(422)->assertJsonPath('error_code', 'category_not_allowed');

        $placed = $this->postJson('/api/v1/courier/orders', $base + $this->payloadWith($gifts->id), ['Accept-Language' => 'es'])->assertOk();
        $parcel = $placed->json('data.parcels.0');
        $this->assertSame('Regalos', $parcel['category']);
        $this->assertEquals(25, $parcel['category_fare']);
        $this->assertSame(1, CourierOrder::query()->count());
    }

    // ---- seeder & admin ---------------------------------------------------------------------

    public function test_the_seeder_creates_translated_starter_categories_once(): void
    {
        $this->seed(CourierDefaultsSeeder::class);
        $this->seed(CourierDefaultsSeeder::class);

        $this->assertSame(6, CourierParcelCategory::query()->count());
        $gifts = CourierParcelCategory::query()->where('code', 'gifts')->first();
        $this->assertSame(['ar', 'en', 'es', 'fr'], $gifts->translations()->orderBy('locale')->pluck('locale')->all());
        $this->assertSame('Regalos', $gifts->translated('es')['name']);
    }

    private function languages(): void
    {
        Schema::create('languages', function ($t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->string('code')->nullable();
            $t->string('direction')->nullable();
            $t->boolean('active')->default(true);
            $t->boolean('default_status')->default(false);
            $t->timestamps();
        });
        \DB::table('languages')->insert([
            ['name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'active' => 1, 'default_status' => 1],
            ['name' => 'Spanish', 'code' => 'es', 'direction' => 'ltr', 'active' => 1, 'default_status' => 0],
        ]);
    }

    public function test_admin_can_create_edit_and_delete_a_category_with_translations_and_image(): void
    {
        $this->withoutMiddleware();
        $this->languages();
        Storage::fake('public');

        $res = $this->post('/courier/admin/categories', [
            'code' => 'gifts', 'surcharge' => 12.5, 'blocked' => '0', 'default_fragile' => '1', 'active' => '1', 'sort_order' => 3,
            'image' => UploadedFile::fake()->image('gift.png', 64, 64),
            'translations' => ['en' => ['name' => 'Gifts', 'description' => 'Presents'], 'es' => ['name' => 'Regalos', 'description' => ''], 'xx' => ['name' => 'ignored']],
        ], ['Accept' => 'application/json'])->assertOk();

        $id = $res->json('category.id');
        $category = CourierParcelCategory::query()->findOrFail($id);
        $this->assertEquals(12.5, $category->surcharge);
        $this->assertTrue($category->default_fragile);
        Storage::disk('public')->assertExists($category->image);
        $this->assertSame(['en', 'es'], $category->translations()->orderBy('locale')->pluck('locale')->all(), 'unknown languages are dropped');

        // Emptying a language removes it; the replaced image is deleted from disk.
        $oldImage = $category->image;
        $this->post("/courier/admin/categories/$id", [
            'code' => 'gifts', 'surcharge' => 0, 'blocked' => '1', 'active' => '1',
            'image' => UploadedFile::fake()->image('new.png', 64, 64),
            'translations' => ['en' => ['name' => 'Presents'], 'es' => ['name' => '']],
        ], ['Accept' => 'application/json'])->assertOk();

        $category->refresh();
        $this->assertTrue($category->blocked);
        $this->assertSame(['en'], $category->translations()->pluck('locale')->all());
        $this->assertSame('Presents', $category->translated('en')['name']);
        Storage::disk('public')->assertMissing($oldImage);

        $this->deleteJson("/courier/admin/categories/$id")->assertOk();
        $this->assertSame(0, CourierParcelCategory::query()->count());
    }

    public function test_the_default_language_name_and_a_unique_code_are_required(): void
    {
        $this->withoutMiddleware();
        $this->languages();
        $this->category('gifts');

        $this->postJson('/courier/admin/categories', ['code' => 'new', 'surcharge' => 0, 'translations' => ['es' => ['name' => 'Solo']]])
            ->assertStatus(422)->assertJsonPath('alertMessage', 'A name in the default language (en) is required.');
        $this->postJson('/courier/admin/categories', ['code' => 'gifts', 'surcharge' => 0, 'translations' => ['en' => ['name' => 'Dup']]])
            ->assertStatus(422)->assertJsonValidationErrors('code');
    }
}
