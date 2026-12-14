<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ecommerce\Models\EcommerceBrand;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceStore;
use Tests\TestCase;

/**
 * Ecommerce feature tests run on sqlite. The full app schema is not loaded: minimal stand-ins for
 * the core tables the Ecommerce migrations reference are created, then the REAL Ecommerce
 * migrations run on top (the payments column migration no-ops without a payments table).
 */
abstract class EcommerceTestCase extends TestCase
{
    protected ?\ArrayObject $shippingRates = null;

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
        Schema::create('service_locations', fn ($t) => $t->uuid('id')->primary());
        Schema::create('zones', fn ($t) => $t->uuid('id')->primary());
        // Parents of the payout-info foreign keys (shared with the Food module).
        Schema::create('food_store_payout_methods', fn ($t) => $t->id());
        Schema::create('food_store_payout_method_fields', fn ($t) => $t->id());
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

        // Gateway payments: only the columns the Ecommerce payment code reads.
        Schema::create('payments', function ($t) {
            $t->uuid('id')->primary();
            $t->unsignedInteger('user_id')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('payment_for')->nullable();
            $t->string('status')->nullable();
            $t->uuid('ecommerce_order_id')->nullable();
            $t->boolean('is_paid')->default(false);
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

        Artisan::call('migrate', ['--path' => 'modules/Ecommerce/Database/migrations', '--force' => true]);
    }

    /** Hook: multi-process tests point everything at a shared database file here. */
    protected function useDatabase(): void
    {
    }

    public const ZONE_A = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    public const ZONE_B = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    protected function makeSeller(string $name = 'Acme Threads', ?string $zoneId = null, array $overrides = []): EcommerceStore
    {
        $userId = DB::table('users')->insertGetId(['name' => $name.' owner']);
        if ($zoneId !== null) {
            $this->makeZone($zoneId);
        }

        return EcommerceStore::query()->create($overrides + [
            'user_id' => $userId,
            'name' => $name,
            'address' => '1 Market Street',
            'zone_id' => $zoneId,
            'approve' => true,
            'active' => true,
            'is_open' => true,
            'status' => 'approved',
        ]);
    }

    protected function makeZone(string $id): void
    {
        if (! DB::table('zones')->where('id', $id)->exists()) {
            DB::table('zones')->insert(['id' => $id]);
        }
    }

    /**
     * Stand-in for the spatial zone lookup: latitudes below 20 are zone A, 20-40 zone B, else none.
     * Customers in tests send e.g. lat 12.97 (zone A) or 28.6 (zone B).
     */
    protected function fakeZones(): void
    {
        $this->app->instance(\Modules\Ecommerce\Services\EcommerceZoneResolver::class, new class extends \Modules\Ecommerce\Services\EcommerceZoneResolver
        {
            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return match (true) {
                    $lat < 20 => EcommerceTestCase::ZONE_A,
                    $lat < 40 => EcommerceTestCase::ZONE_B,
                    default => null,
                };
            }
        });
    }

    /**
     * Stand-in for the Courier rate card: a flat fee per seller id (default $default). A seller mapped
     * to null cannot be priced (shipping_unavailable).
     *
     * @param  array<int, float|null>  $feesBySeller
     */
    protected function fakeShipping(array $feesBySeller = [], float $default = 40.0): void
    {
        // One shared, mutable rate card: services (and cached controllers) keep the same quoter instance, so a
        // later call must update it in place rather than bind a new one.
        if ($this->shippingRates !== null) {
            $this->shippingRates['fees'] = $feesBySeller;
            $this->shippingRates['default'] = $default;

            return;
        }
        $rates = $this->shippingRates = new \ArrayObject(['fees' => $feesBySeller, 'default' => $default]);

        $this->app->instance(\Modules\Ecommerce\Services\EcommerceShippingQuoter::class, new class($rates) extends \Modules\Ecommerce\Services\EcommerceShippingQuoter
        {
            public function __construct(private \ArrayObject $rates)
            {
            }

            public function quote(array $pickup, array $dropoff, array $parcel, ?string $zoneId): array
            {
                $fees = $this->rates['fees'];
                $fee = array_key_exists((int) $pickup['lat'], $fees) ? $fees[(int) $pickup['lat']] : $this->rates['default'];
                if ($fee === null) {
                    throw new \Modules\Ecommerce\Exceptions\EcommerceShippingException('shipping_unavailable', 'No rate.');
                }

                return ['fee' => $fee, 'size_tier_id' => 7, 'distance_km' => 3.2];
            }
        });
    }

    /** A sellable, published product with one variant per entry of $stocks (size label => stock). */
    protected function liveProduct(EcommerceStore $store, int $categoryId, string $name, float $price = 100, array $stocks = ['One' => 10], array $overrides = []): EcommerceProduct
    {
        $service = app(\Modules\Ecommerce\Services\EcommerceProductService::class);
        $variants = [];
        foreach ($stocks as $label => $stock) {
            $label = (string) $label;
            $variants[] = ['sku' => strtoupper(substr(preg_replace('/\W+/', '', $name), 0, 6)).'-'.$store->id.'-'.$label, 'price' => $price, 'stock_qty' => $stock, 'options' => [$label]];
        }
        $payload = $overrides + [
            'category_id' => $categoryId,
            'name' => $name,
            'status' => 'active',
            'options' => [['name' => 'Size', 'values' => array_map('strval', array_keys($stocks))]],
            'variants' => $variants,
        ];

        return $service->save($store, $service->validate($payload, $store));
    }

    protected function makeCategory(string $name = 'Fashion', array $overrides = []): EcommerceCategory
    {
        return EcommerceCategory::query()->create($overrides + ['name' => $name]);
    }

    protected function makeBrand(string $name = 'Northwind'): EcommerceBrand
    {
        return EcommerceBrand::query()->create(['name' => $name]);
    }

    /**
     * A valid product payload; override any key. Defaults to a T-shirt in S/M x Red/Blue.
     *
     * @return array<string, mixed>
     */
    protected function productPayload(int $categoryId, array $overrides = []): array
    {
        $variants = [];
        foreach (['S', 'M'] as $size) {
            foreach (['Red', 'Blue'] as $colour) {
                $variants[] = [
                    'sku' => "TEE-$size-".strtoupper(substr($colour, 0, 3)),
                    'price' => 499,
                    'stock_qty' => 10,
                    'options' => [$size, $colour],
                ];
            }
        }

        return $overrides + [
            'category_id' => $categoryId,
            'name' => 'Classic Tee',
            'status' => 'active',
            'options' => [
                ['name' => 'Size', 'values' => ['S', 'M']],
                ['name' => 'Colour', 'values' => ['Red', 'Blue']],
            ],
            'variants' => $variants,
        ];
    }

    /** A product without options: one plain variant. */
    protected function simplePayload(int $categoryId, string $sku = 'MUG-1', array $overrides = []): array
    {
        return $overrides + [
            'category_id' => $categoryId,
            'name' => 'Mug',
            'status' => 'active',
            'options' => [],
            'variants' => [['sku' => $sku, 'price' => 150, 'stock_qty' => 5, 'options' => []]],
        ];
    }
}
