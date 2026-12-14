<?php

namespace Tests\Feature\Courier;

use Laravel\Sanctum\Sanctum;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

/**
 * Regenerates the JSON fixtures the customer app's contract test parses
 * (remart-user/test/features/courier/fixtures), from real API responses.
 * Skipped unless COURIER_DUMP_CUSTOMER_FIXTURES is set.
 */
class DumpCustomerContractFixturesTest extends CourierTestCase
{
    public function test_dump_fixtures(): void
    {
        $dir = env('COURIER_DUMP_CUSTOMER_FIXTURES');
        if (! $dir) {
            $this->markTestSkipped('Set COURIER_DUMP_CUSTOMER_FIXTURES=<dir> to regenerate customer-app fixtures.');
        }

        $this->setting('courier-delivery-addon', '1');
        \DB::table('zones')->insert(['id' => '11111111-1111-1111-1111-111111111111', 'name' => 'Central', 'active' => true]);
        $this->seedPricing();
        $gifts = \Modules\Courier\Models\CourierParcelCategory::query()->create(['code' => 'gifts', 'surcharge' => 25, 'default_fragile' => true, 'sort_order' => 1, 'active' => true]);
        $gifts->translations()->create(['locale' => 'en', 'name' => 'Gifts', 'description' => 'Send heartfelt presents']);
        $weapons = \Modules\Courier\Models\CourierParcelCategory::query()->create(['code' => 'weapons', 'surcharge' => 0, 'blocked' => true, 'sort_order' => 2, 'active' => true]);
        $weapons->translations()->create(['locale' => 'en', 'name' => 'Weapons', 'description' => 'Not carried']);
        \Modules\Courier\Models\CourierPromoCode::query()->create(['code' => 'SAVE20', 'type' => 'percent', 'value' => 20, 'active' => true]);
        \Modules\Courier\Models\CourierPromoCode::query()->create(['code' => 'OLD10', 'type' => 'flat', 'value' => 10, 'ends_at' => now()->subDay(), 'active' => true]);
        foreach (['food_orders', 'grocery_orders', 'pharmacy_orders', 'ecommerce_orders'] as $table) {
            \Schema::create($table, function ($t) {
                $t->string('id')->primary();
                $t->unsignedInteger('user_id');
                $t->string('status')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
        $zone = '11111111-1111-1111-1111-111111111111';
        $resolver = new class($zone) extends CourierZoneResolver {
            public ?string $zone;
            public function __construct(?string $zone) { $this->zone = $zone; }
            public function zoneIdFor(float $lat, float $lng): ?string { return $this->zone; }
        };
        $this->app->instance(CourierZoneResolver::class, $resolver);

        // One payment gateway switched on, so the config offers "online" and the app has something to list.
        $this->app->instance(\App\Services\PaymentGatewayListService::class, new class extends \App\Services\PaymentGatewayListService {
            public function __construct() {}

            public function listForApi(bool $includeSavedCards = true): array
            {
                return [['gateway' => 'razorpay', 'enabled' => true, 'image' => 'https://example.test/razorpay.png', 'url' => 'https://example.test/pay/razorpay']];
            }
        });

        $me = $this->makeCustomer(1000);
        Sanctum::actingAs($me);
        $put = fn (string $name, $res) => file_put_contents("$dir/$name.json", json_encode($res->json(), JSON_PRETTY_PRINT));

        $body = array_merge($this->jobPayload(), [
            'payment_method' => 'wallet', 'client_token' => 'fixture-1', 'require_delivery_code' => true, 'notes' => 'Ring twice',
        ]);
        $body['stops'][1]['cod_amount'] = 250;
        $body['stops'][1]['contact_name'] = 'Ravi';
        $body['parcels'][0]['description'] = 'Documents';
        $body['parcels'][0]['category_id'] = $gifts->id;

        $put('config', $this->getJson('/api/v1/courier/config')->assertOk());
        $put('quote', $this->postJson('/api/v1/courier/quote', $body)->assertOk());
        $put('quote_promo', $this->postJson('/api/v1/courier/quote', $body + ['promo_code' => 'save20'])->assertOk());
        $put('error_promo_expired', $this->postJson('/api/v1/courier/quote', $body + ['promo_code' => 'OLD10'])->assertStatus(422));
        $searching = $this->postJson('/api/v1/courier/orders', $body)->assertOk();
        $put('order_searching', $searching);

        $id = $searching->json('data.id');
        $driver = $this->makeDriver(['name' => 'Asha Rao', 'mobile' => '9845012345']);
        $claimed = app(CourierPoolService::class)->claim($driver, $id);
        $put('order_assigned', $this->getJson("/api/v1/courier/orders/$id")->assertOk());

        app(CourierStopService::class)->arrive($driver, $claimed->stops[0]->id);
        app(CourierStopService::class)->complete($driver, $claimed->stops[0]->id);
        $put('order_in_transit', $this->getJson("/api/v1/courier/orders/$id")->assertOk());

        $this->postJson('/api/v1/courier/orders', array_merge($body, ['client_token' => 'fixture-2', 'payment_method' => 'cash']))->assertOk();
        $put('orders_list', $this->getJson('/api/v1/courier/orders')->assertOk());

        // Delivered: the customer can now rate and tip. Then rated, then tipped.
        app(CourierStopService::class)->arrive($driver, $claimed->stops[1]->id);
        app(CourierStopService::class)->complete($driver, $claimed->stops[1]->id, [['type' => 'photo', 'file_path' => 'p.jpg'], ['type' => 'otp', 'value' => $claimed->stops[1]->fresh()->otp]]);
        $put('order_delivered', $this->getJson("/api/v1/courier/orders/$id")->assertOk());
        $put('order_rated', $this->postJson("/api/v1/courier/orders/$id/rating", ['rating' => 4, 'comment' => 'Quick and polite', 'tags' => ['polite', 'on_time']])->assertOk());
        $put('error_rating_not_allowed', $this->postJson("/api/v1/courier/orders/$id/rating", ['rating' => 1])->assertStatus(422));
        $put('order_tipped', $this->postJson("/api/v1/courier/orders/$id/tip", ['amount' => 20])->assertOk());

        // A problem reported on the delivered job: the reasons, a refused report, then the open report and its outcome.
        \Illuminate\Support\Facades\Storage::fake('public');
        $put('dispute_reasons', $this->getJson('/api/v1/courier/dispute-reasons')->assertOk());
        $put('error_dispute_photos_required', $this->postJson("/api/v1/courier/orders/$id/dispute", ['reason' => 'damaged'])->assertStatus(422));
        $put('order_reported', $this->post("/api/v1/courier/orders/$id/dispute", [
            'reason' => 'damaged', 'note' => 'The corner is crushed', 'photos' => [\Illuminate\Http\UploadedFile::fake()->image('dent.jpg')],
        ], ['Accept' => 'application/json'])->assertOk());
        app(\Modules\Courier\Services\CourierDisputeService::class)->approve(\Modules\Courier\Models\CourierDispute::query()->firstOrFail(), 25, false, 'Sorry about the damage', null);
        $put('order_dispute_refunded', $this->getJson("/api/v1/courier/orders/$id")->assertOk());

        // A parcel refused at the door: the original job, its return job, and the parcel back with the sender.
        $this->setting('courier_return_enabled', '1');
        $this->setting('courier_return_fee_percent', '50');
        $refused = $this->postJson('/api/v1/courier/orders', array_merge($this->jobPayload(), ['client_token' => 'fixture-return', 'payment_method' => 'cash']))->assertOk();
        $refusedId = $refused->json('data.id');
        $claimedRefused = app(CourierPoolService::class)->claim($driver, $refusedId);
        app(CourierStopService::class)->arrive($driver, $claimedRefused->stops[0]->id);
        app(CourierStopService::class)->complete($driver, $claimedRefused->stops[0]->id);
        app(CourierStopService::class)->arrive($driver, $claimedRefused->stops[1]->id);
        app(CourierStopService::class)->fail($driver, $claimedRefused->stops[1]->id, 'recipient_refused');
        $put('order_failed_returning', $this->getJson("/api/v1/courier/orders/$refusedId")->assertOk());
        $returnJob = \Modules\Courier\Models\CourierOrder::query()->where('return_of_order_id', $refusedId)->firstOrFail();
        $put('order_return_job', $this->getJson("/api/v1/courier/orders/{$returnJob->id}")->assertOk());
        $home = $returnJob->load('stops')->stops->firstWhere('type', 'dropoff');
        app(CourierStopService::class)->arrive($driver, $home->id);
        app(CourierStopService::class)->complete($driver, $home->id, [['type' => 'photo', 'file_path' => 'h.jpg'], ['type' => 'otp', 'value' => $home->otp]]);
        $put('order_returned', $this->getJson("/api/v1/courier/orders/$refusedId")->assertOk());
        // The customer's combined order history, as an app that asks for parcel jobs sees it.
        $put('orders_history', $this->getJson('/api/v1/orders?include_courier=1&per_page=50')->assertOk());

        // Cancelling: what it would cost, then the cancelled job with the reason the customer gave.
        $this->setting('courier_cancel_fee_enabled', '1');
        $this->setting('courier_cancel_fee_percent', '20');
        $this->setting('courier_cancel_free_minutes', '2');
        \App\Models\Payment\UserWallet::query()->where('user_id', $me->id)->update(['amount_balance' => 1000]);
        $toCancel = $this->postJson('/api/v1/courier/orders', array_merge($this->jobPayload(), ['client_token' => 'fixture-cancel', 'payment_method' => 'wallet']))->assertOk();
        $cancelId = $toCancel->json('data.id');
        $put('cancellation_quote', $this->postJson("/api/v1/courier/orders/$cancelId/cancellation-quote")->assertOk());
        $put('error_cancel_note_required', $this->postJson("/api/v1/courier/orders/$cancelId/cancel", ['reason' => 'other'])->assertStatus(422));
        $put('order_cancelled', $this->postJson("/api/v1/courier/orders/$cancelId/cancel", ['reason' => 'changed_mind'])->assertOk());

        // An online job waits for its payment before drivers see it.
        $put('payment_gateways', $this->getJson('/api/v1/courier/payment-gateways')->assertOk());
        $put('order_awaiting_payment', $this->postJson('/api/v1/courier/orders', array_merge($this->jobPayload(), ['client_token' => 'fixture-online', 'payment_method' => 'online']))->assertOk());

        $resolver->zone = null; // pickup outside every zone
        $put('error_outside_area', $this->postJson('/api/v1/courier/quote', $body)->assertStatus(422));
        \App\Models\Payment\UserWallet::query()->where('user_id', $me->id)->update(['amount_balance' => 1]);
        $resolver->zone = $zone;
        $put('error_insufficient_wallet', $this->postJson('/api/v1/courier/orders', array_merge($body, ['client_token' => 'fixture-3']))->assertStatus(422));

        $put('error_category_blocked', $this->postJson('/api/v1/courier/quote', array_replace_recursive($body, ['parcels' => [['category_id' => $weapons->id]]]))->assertStatus(422));

        $this->assertFileExists("$dir/order_in_transit.json");
    }
}
