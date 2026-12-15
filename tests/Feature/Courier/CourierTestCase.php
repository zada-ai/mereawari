<?php

namespace Tests\Feature\Courier;

use App\Models\Admin\Driver;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Models\CourierSizeTier;
use Modules\Courier\Services\CourierOrderService;
use Tests\TestCase;

/**
 * Courier feature tests run on in-memory sqlite. The full app schema is not loaded; instead we
 * stand in minimal versions of the core tables the Courier migrations reference, then run the
 * real Courier migrations on top.
 */
abstract class CourierTestCase extends TestCase
{
    /** Set true in a test's constructor/property to simulate an install without the FoodDelivery cash ledger. */
    protected bool $withoutCashLedger = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useDatabase();

        Schema::create('users', function ($t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->string('mobile')->nullable();
            $t->string('fcm_token')->nullable();
            $t->softDeletes();
        });
        Schema::create('zones', function ($t) {
            $t->uuid('id')->primary();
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
        // Parents of foreign keys on driver_wallet_history (the real migration is used, so these must exist).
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
        Schema::create('user_wallet', function ($t) {
            $t->uuid('id')->primary();
            $t->unsignedInteger('user_id');
            $t->decimal('amount_added', 12, 2)->default(0);
            $t->decimal('amount_balance', 12, 2)->default(0);
            $t->decimal('amount_spent', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('user_wallet_history', function ($t) {
            $t->uuid('id')->primary();
            $t->unsignedInteger('user_id');
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('transaction_id')->nullable();
            $t->string('remarks')->nullable();
            $t->boolean('is_credit')->default(false);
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
        Schema::create('settings', function ($t) {
            $t->increments('id');
            $t->string('name')->unique();
            $t->string('category')->nullable();
            $t->text('value')->nullable();
            $t->string('field')->nullable();
            $t->text('option_value')->nullable();
            $t->string('group_name')->nullable();
            $t->timestamps();
        });

        // Shared platform tables Courier posts money into. Built from the REAL migrations (not stubs)
        // so tests exercise the actual cash-ledger / wallet schema. Cash-ledger tables ship with the
        // FoodDelivery module; skip them with `$this->withoutCashLedger = true` to test their absence.
        foreach ([
            'database/migrations/2020_08_30_114603_create_driver_wallet.php',
            'database/migrations/2020_08_30_114743_create_driver_wallet_history.php',
            'database/migrations/2020_09_01_174718_update_driver_wallet_history_table.php',
        ] as $path) {
            Artisan::call('migrate', ['--path' => $path, '--realpath' => false, '--force' => true]);
        }
        if (! $this->withoutCashLedger) {
            Artisan::call('migrate', [
                '--path' => 'modules/FoodDelivery/Database/migrations/2026_07_14_000005_create_driver_cod_settlement_tables.php',
                '--force' => true,
            ]);
        }

        Artisan::call('migrate', ['--path' => 'modules/Courier/Database/migrations', '--force' => true]);

        $this->setting('courier_show_on_driver_app', '1');
        $this->setting('courier_pool_radius_km', '5');
        $this->setting('courier_pool_max_radius_km', '20');
        $this->setting('courier_distance_factor', '1');
        // Return jobs have their own tests; the others exercise refund and earnings rules on their own.
        $this->setting('courier_return_enabled', '0');
    }

    /** Hook: tests that need a different database (e.g. a shared file for multi-process runs) switch it here. */
    protected function useDatabase(): void
    {
    }

    /** A reason an admin added for drivers to give at a stop (the built-in ones come with the migration). */
    protected function addDriverReason(string $code, string $appliesTo = 'both', bool $requiresNote = false): void
    {
        \DB::table('courier_cancellation_reasons')->insert([
            'code' => $code, 'actor' => 'driver', 'applies_to' => $appliesTo, 'is_system' => false, 'requires_note' => $requiresNote,
            'active' => true, 'sort_order' => 50, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function setting(string $name, string $value): void
    {
        Setting::query()->updateOrCreate(['name' => $name], ['value' => $value]);
    }

    /** The driver taps "I've arrived" with a good GPS fix right at the stop (a verified arrival). */
    protected function arriveAt($driver, \Modules\Courier\Models\CourierStop $stop): \Modules\Courier\Models\CourierStop
    {
        return app(\Modules\Courier\Services\CourierStopService::class)
            ->arrive($driver, $stop->id, (float) $stop->latitude, (float) $stop->longitude, 5.0);
    }

    protected function makeCustomer(float $walletBalance = 0, string $name = 'Cara'): \App\Models\User
    {
        $id = \DB::table('users')->insertGetId(['name' => $name, 'mobile' => '9'.random_int(100000000, 999999999)]);
        if ($walletBalance > 0) {
            \App\Models\Payment\UserWallet::query()->create(['user_id' => $id, 'amount_balance' => $walletBalance]);
        }

        return \App\Models\User::query()->findOrFail($id);
    }

    protected function walletBalance(int $userId): float
    {
        return (float) \App\Models\Payment\UserWallet::query()->where('user_id', $userId)->value('amount_balance');
    }

    protected function makeDriver(array $overrides = []): Driver
    {
        return Driver::unguarded(fn () => Driver::query()->create($overrides + [
            'active' => 1, 'approve' => 1, 'transport_type' => 'delivery',
            'vehicle_type' => 'bike', 'accepts_courier_delivery' => 1,
        ]));
    }

    protected function seedPricing(array $overrides = []): CourierPricingRule
    {
        CourierSizeTier::query()->create(['code' => 'S', 'name' => 'Small', 'max_weight_kg' => 5, 'fare_amount' => 0, 'sort_order' => 1]);
        CourierSizeTier::query()->create(['code' => 'L', 'name' => 'Large', 'max_weight_kg' => 30, 'fare_amount' => 40, 'sort_order' => 2]);

        return CourierPricingRule::query()->create($overrides + [
            'service_level' => 'standard', 'base_fare' => 50, 'base_distance_km' => 2,
            'per_km_fare' => 10, 'per_extra_stop_fare' => 15, 'min_fare' => 60,
            'platform_commission_percent' => 20, 'active' => true,
        ]);
    }

    /** ~1.1 km north per 0.01 degree latitude. */
    protected function jobPayload(array $overrides = []): array
    {
        return $overrides + [
            'service_level' => 'standard',
            'stops' => [
                ['type' => 'pickup', 'address' => 'A', 'latitude' => 12.9000, 'longitude' => 77.6000, 'contact_name' => 'Sender'],
                ['type' => 'dropoff', 'address' => 'B', 'latitude' => 12.9500, 'longitude' => 77.6000, 'contact_name' => 'Recipient'],
            ],
            'parcels' => [['pickup_index' => 0, 'dropoff_index' => 1, 'weight_kg' => 2]],
        ];
    }

    protected function createJob(array $overrides = [])
    {
        return app(CourierOrderService::class)->create($this->jobPayload($overrides));
    }
}
