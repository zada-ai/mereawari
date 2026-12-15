<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Admin\Driver;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Models\CourierSizeTier;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;

/**
 * Marketplace + Courier together: both modules' real migrations on one sqlite database, with the REAL shipping
 * quoter (so the price snapshot comes from Courier's rate card, not a flat stub).
 *
 * Seller "One" sits at (12.90, 77.60), the customer at (12.97, 77.59). Orders contain one Tee (100) from seller one.
 */
abstract class EcommerceCourierTestCase extends EcommerceTestCase
{
    protected User $user;

    protected $seller;

    protected function setUp(): void
    {
        parent::setUp();

        // Courier's richer stand-ins for the core tables the Ecommerce base only sketched.
        Schema::table('zones', function ($t) {
            $t->string('name')->nullable();
            $t->boolean('active')->default(true);
            $t->string('service_location_id')->nullable();
            $t->softDeletes();
        });
        Schema::create('vehicle_types', function ($t) {
            $t->uuid('id')->primary();
            $t->string('name')->nullable();
            $t->softDeletes();
        });
        Schema::create('request_stops', fn ($t) => $t->increments('id'));
        Schema::create('admin_details', fn ($t) => $t->increments('id'));
        Schema::create('card_info', fn ($t) => $t->uuid('id')->primary());
        Schema::create('requests', function ($t) {
            $t->uuid('id')->primary();
            $t->unsignedInteger('driver_id')->nullable();
            $t->string('transport_type')->nullable();
            $t->boolean('is_trip_start')->default(false);
            $t->boolean('is_completed')->default(false);
            $t->boolean('is_cancelled')->default(false);
        });
        Schema::create('drivers', function ($t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->string('mobile')->nullable();
            $t->boolean('active')->default(true);
            $t->boolean('approve')->default(true);
            $t->string('transport_type')->default('delivery');
            $t->string('vehicle_type')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->string('service_location_id')->nullable();
            $t->boolean('available')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('driver_vehicle_types', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('driver_id');
            $t->string('vehicle_type')->nullable();
            $t->boolean('signed_vehicle')->default(false);
            $t->timestamps();
        });
        Schema::create('mobile_app_settings', function ($t) {
            $t->uuid('id')->primary();
            $t->string('name')->nullable();
            $t->string('mobile_menu_icon')->nullable();
            $t->string('service_type')->nullable();
            $t->string('transport_type')->nullable();
            $t->string('short_description')->nullable();
            $t->text('description')->nullable();
            $t->string('order_by')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        foreach ([
            'database/migrations/2020_08_30_114603_create_driver_wallet.php',
            'database/migrations/2020_08_30_114743_create_driver_wallet_history.php',
            'database/migrations/2020_09_01_174718_update_driver_wallet_history_table.php',
        ] as $path) {
            Artisan::call('migrate', ['--path' => $path, '--realpath' => false, '--force' => true]);
        }
        Artisan::call('migrate', ['--path' => 'modules/FoodDelivery/Database/migrations/2026_07_14_000005_create_driver_cod_settlement_tables.php', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'modules/Courier/Database/migrations', '--force' => true]);

        foreach (['courier-delivery-addon' => '1', 'courier_show_on_driver_app' => '1', 'courier_pool_radius_km' => '5', 'courier_pool_max_radius_km' => '20', 'courier_distance_factor' => '1', 'ecommerce-addon' => '1'] as $k => $v) {
            Setting::query()->updateOrCreate(['name' => $k], ['value' => $v]);
        }
        CourierSizeTier::query()->create(['code' => 'S', 'name' => 'Small', 'max_weight_kg' => 5, 'fare_amount' => 0, 'sort_order' => 1]);
        CourierPricingRule::query()->create([
            'service_level' => 'standard', 'base_fare' => 50, 'base_distance_km' => 2, 'per_km_fare' => 10,
            'per_extra_stop_fare' => 15, 'min_fare' => 60, 'platform_commission_percent' => 20, 'active' => true,
        ]);

        $this->fakeZones();
        $this->user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara', 'mobile' => '9990001', 'fcm_token' => 'customer-token']));
        $this->seller = $this->makeSeller('One', self::ZONE_A, ['latitude' => 12.90, 'longitude' => 77.60, 'handling_fee' => 5, 'address' => '1 Market Street', 'city' => 'Bengaluru']);
        DB::table('users')->where('id', $this->seller->user_id)->update(['fcm_token' => 'seller-token', 'mobile' => '8880001']);
        $this->liveProduct($this->seller, $this->makeCategory('Fashion', ['commission_percent' => 10])->id, 'Tee', 100, ['M' => 20]);
    }

    protected function variant(): EcommerceProductVariant
    {
        return EcommerceProductVariant::query()->firstOrFail();
    }

    protected function makeDriver(array $overrides = []): Driver
    {
        return Driver::unguarded(fn () => Driver::query()->create($overrides + [
            'name' => 'Ravi', 'active' => 1, 'approve' => 1, 'transport_type' => 'delivery', 'vehicle_type' => 'bike', 'accepts_courier_delivery' => 1,
        ]));
    }

    /** Place a one-item order (quantity $qty) with the given payment method; wallet orders are funded first. */
    protected function place(string $method = 'cod', int $qty = 2, ?string $token = null): EcommerceOrder
    {
        if ($method === 'wallet' && ! DB::table('user_wallet')->where('user_id', $this->user->id)->exists()) {
            DB::table('user_wallet')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->user->id, 'amount_balance' => 5000, 'amount_added' => 5000, 'amount_spent' => 0]);
        }
        app(EcommerceCartService::class)->addItem($this->user, $this->variant()->id, $qty, self::ZONE_A);
        $quote = app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);

        return app(EcommerceCheckoutService::class)->place($this->user, [
            'client_token' => $token ?? 'tok-'.bin2hex(random_bytes(6)), 'quote_token' => $quote['quote_token'], 'payment_method' => $method,
            'address' => '12 MG Road', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];
    }

    /** Move a fresh order through seller confirm + pack; returns the sub-order (status awaiting_courier when Courier is up). */
    protected function packed(string $method = 'cod', int $qty = 2): EcommerceSubOrder
    {
        $order = $this->place($method, $qty);
        $sub = $order->subOrders[0];
        $orders = app(\Modules\Ecommerce\Services\EcommerceOrderService::class);
        $orders->confirm($sub->id, $this->seller->id);
        $orders->pack($sub->id, $this->seller->id);

        return $sub->fresh(['order']);
    }

    protected function courierJob(EcommerceSubOrder $sub): \Modules\Courier\Models\CourierOrder
    {
        return \Modules\Courier\Models\CourierOrder::query()->with(['stops', 'parcels', 'driver'])->findOrFail($sub->fresh()->courier_order_id);
    }

    /** The driver goes through pickup (with the seller's code) and the drop-off. */
    protected function claimAndPickUp(EcommerceSubOrder $sub, Driver $driver): void
    {
        $job = $this->courierJob($sub);
        app(\Modules\Courier\Services\CourierPoolService::class)->claim($driver, $job->id);
        $pickup = $job->stops->firstWhere('type', 'pickup');
        $stops = app(\Modules\Courier\Services\CourierStopService::class);
        $stops->arrive($driver, $pickup->id, (float) $pickup->latitude, (float) $pickup->longitude, 5.0);
        $stops->complete($driver, $pickup->id, [['type' => 'otp', 'value' => $pickup->otp]]);
    }

    protected function arriveAtDropoff(EcommerceSubOrder $sub, Driver $driver): \Modules\Courier\Models\CourierStop
    {
        $drop = $this->courierJob($sub)->stops->firstWhere('type', 'dropoff');
        app(\Modules\Courier\Services\CourierStopService::class)->arrive($driver, $drop->id, (float) $drop->latitude, (float) $drop->longitude, 5.0);

        return $drop;
    }
}
