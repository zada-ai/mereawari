<?php

namespace Tests\Feature\Home;

use App\Models\User;
use App\Services\UnifiedCustomerOrderService;
use App\Services\UnifiedOrderStage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Tests\TestCase;

/**
 * The single Orders page: one newest-first list across rides, food, grocery, pharmacy, marketplace and parcels, with
 * module and stage filters and counts. Tables are stand-ins with only the columns the list reads.
 */
class UnifiedOrdersTest extends TestCase
{
    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['food_orders', 'grocery_orders', 'pharmacy_orders'] as $table) {
            Schema::create($table, function ($t) {
                $t->string('id')->primary();
                $t->unsignedInteger('user_id');
                $t->string('status');
                $t->timestamp('created_at')->nullable();
            });
        }
        Schema::create('courier_orders', function ($t) {
            $t->string('id')->primary();
            $t->unsignedInteger('user_id');
            $t->string('status');
            $t->string('source_type')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('ecommerce_orders', function ($t) {
            $t->string('id')->primary();
            $t->unsignedInteger('user_id');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('ecommerce_sub_orders', function ($t) {
            $t->increments('id');
            $t->string('ecommerce_order_id');
            $t->string('status');
        });
        Schema::create('requests', function ($t) {
            $t->string('id')->primary();
            $t->unsignedInteger('user_id')->nullable();
            $t->string('transport_type')->nullable();
            $t->boolean('is_later')->default(false);
            $t->boolean('is_driver_started')->default(false);
            $t->boolean('is_completed')->default(false);
            $t->boolean('is_cancelled')->default(false);
            $t->timestamp('created_at')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
        $this->me = (new User())->forceFill(['id' => 5]);
    }

    private function svc(): UnifiedCustomerOrderService
    {
        return app(UnifiedCustomerOrderService::class);
    }

    /** @param array<string, mixed> $options */
    private function rows(array $options = [], bool $courier = false, ?User $user = null): array
    {
        $svc = $this->svc();

        return $svc->pageRows($user ?? $this->me, $svc->filters($options, $courier))->get()->map(fn ($r) => $r->vertical.':'.$r->id)->all();
    }

    private function counts(array $options = [], bool $courier = true): array
    {
        $svc = $this->svc();

        return $svc->counts($this->me, $svc->filters($options + ['include_rides' => true], $courier));
    }

    private function shop(string $table, string $id, string $status, string $when, int $user = 5): void
    {
        DB::table($table)->insert(['id' => $id, 'user_id' => $user, 'status' => $status, 'created_at' => $when]);
    }

    private function ride(string $id, string $when, array $over = []): void
    {
        DB::table('requests')->insert($over + ['id' => $id, 'user_id' => 5, 'transport_type' => 'taxi', 'is_completed' => true, 'created_at' => $when]);
    }

    private function market(string $id, array $subStatuses, string $when, int $user = 5): void
    {
        DB::table('ecommerce_orders')->insert(['id' => $id, 'user_id' => $user, 'created_at' => $when]);
        foreach ($subStatuses as $s) {
            DB::table('ecommerce_sub_orders')->insert(['ecommerce_order_id' => $id, 'status' => $s]);
        }
    }

    // ------------------------------------------------------------------ the list

    public function test_every_module_in_one_list_newest_first(): void
    {
        $this->ride('r1', '2026-10-20 10:00:00');
        $this->shop('food_orders', 'f1', 'delivered', '2026-10-21 10:00:00');
        $this->shop('grocery_orders', 'g1', 'placed', '2026-10-22 10:00:00');
        $this->shop('pharmacy_orders', 'p1', 'delivered', '2026-10-19 10:00:00');
        $this->market('e1', ['delivered'], '2026-10-23 10:00:00');
        DB::table('courier_orders')->insert(['id' => 'c1', 'user_id' => 5, 'status' => 'completed', 'created_at' => '2026-10-24 10:00:00']);

        $this->assertSame(['courier:c1', 'ecommerce:e1', 'grocery:g1', 'food:f1', 'ride:r1', 'pharmacy:p1'], $this->rows(['include_rides' => true], true));
    }

    public function test_rides_and_parcels_only_when_asked_so_older_apps_see_what_they_always_saw(): void
    {
        $this->ride('r1', '2026-10-20 10:00:00');
        $this->shop('food_orders', 'f1', 'delivered', '2026-10-21 10:00:00');
        DB::table('courier_orders')->insert(['id' => 'c1', 'user_id' => 5, 'status' => 'completed', 'created_at' => '2026-10-24 10:00:00']);

        $this->assertSame(['food:f1'], $this->rows());
        $this->assertSame(['food:f1', 'ride:r1'], $this->rows(['include_rides' => true]));
        $this->assertSame(['courier:c1', 'food:f1'], $this->rows([], true));
    }

    public function test_only_my_orders_and_unpaid_shop_orders_stay_out(): void
    {
        $this->shop('food_orders', 'mine', 'delivered', '2026-10-21 10:00:00');
        $this->shop('food_orders', 'theirs', 'delivered', '2026-10-22 10:00:00', user: 9);
        $this->shop('food_orders', 'unpaid', 'pending_payment', '2026-10-23 10:00:00');
        $this->ride('mine-ride', '2026-10-20 10:00:00');
        $this->ride('their-ride', '2026-10-20 11:00:00', ['user_id' => 9]);

        $this->assertSame(['food:mine', 'ride:mine-ride'], $this->rows(['include_rides' => true]));
    }

    public function test_paging_is_one_sequence_across_modules(): void
    {
        foreach (range(1, 5) as $i) {
            $this->shop('food_orders', "f$i", 'delivered', "2026-10-2$i 10:00:00");
            $this->ride("r$i", "2026-10-2$i 12:00:00");
        }
        $svc = $this->svc();
        $filters = $svc->filters(['include_rides' => true]);

        $first = $svc->pageRows($this->me, $filters)->paginate(4, ['*'], 'page', 1);
        $third = $svc->pageRows($this->me, $filters)->paginate(4, ['*'], 'page', 3);

        $this->assertSame(10, $first->total());
        $this->assertSame(['r5', 'f5', 'r4', 'f4'], array_map(fn ($r) => $r->id, $first->items()));
        $this->assertSame(['f1', 'r1'], array_map(fn ($r) => $r->id, array_reverse($third->items())));
        $this->assertTrue($first->hasMorePages());
        $this->assertFalse($third->hasMorePages());
    }

    // ----------------------------------------------------------------- filters

    public function test_module_filter_picks_one_several_or_none(): void
    {
        $this->ride('r1', '2026-10-20 10:00:00');
        $this->shop('food_orders', 'f1', 'delivered', '2026-10-21 10:00:00');
        $this->shop('grocery_orders', 'g1', 'delivered', '2026-10-22 10:00:00');

        $this->assertSame(['ride:r1'], $this->rows(['include_rides' => true, 'verticals' => ['ride']]));
        $this->assertSame(['grocery:g1', 'food:f1'], $this->rows(['include_rides' => true, 'verticals' => ['food', 'grocery']]));
        $this->assertSame([], $this->rows(['include_rides' => true, 'verticals' => ['nonsense']]), 'an unknown module is an empty page, not everything');
        $this->assertSame(['ride:r1'], $this->rows(['include_rides' => true, 'verticals' => ['ride', 'nonsense']]));
        $this->assertSame([], $this->rows(['verticals' => ['ride']]), 'rides asked for but not included');
    }

    public function test_stage_filter_per_module(): void
    {
        $this->shop('food_orders', 'f-active', 'preparing', '2026-10-21 10:00:00');
        $this->shop('food_orders', 'f-done', 'rated', '2026-10-21 11:00:00');
        $this->shop('food_orders', 'f-cancel', 'auto_cancelled', '2026-10-21 12:00:00');
        $this->shop('pharmacy_orders', 'p-rx', 'rx_rejected', '2026-10-21 13:00:00');
        $this->shop('pharmacy_orders', 'p-active', 'awaiting_rx_verification', '2026-10-21 14:00:00');

        $this->assertSame(['pharmacy:p-active', 'food:f-active'], $this->rows(['stage' => 'active']));
        $this->assertSame(['food:f-done'], $this->rows(['stage' => 'completed']));
        $this->assertSame(['pharmacy:p-rx', 'food:f-cancel'], $this->rows(['stage' => 'cancelled']));
        $this->assertCount(5, $this->rows(['stage' => 'bogus']), 'an unknown stage means no stage filter');
    }

    public function test_ride_stages_and_which_rides_are_orders_at_all(): void
    {
        $this->ride('done', '2026-10-20 10:00:00');
        $this->ride('cancelled', '2026-10-20 11:00:00', ['is_completed' => false, 'is_cancelled' => true]);
        $this->ride('cancelled-after-complete-flag', '2026-10-20 11:30:00', ['is_completed' => true, 'is_cancelled' => true]);
        $this->ride('scheduled', '2026-10-20 12:00:00', ['is_completed' => false, 'is_later' => true]);
        $this->ride('on-the-road', '2026-10-20 13:00:00', ['is_completed' => false, 'is_driver_started' => true]);
        $this->ride('never-found-a-driver', '2026-10-20 14:00:00', ['is_completed' => false]);
        $this->ride('deleted', '2026-10-20 15:00:00', ['deleted_at' => '2026-10-21 00:00:00']);

        $all = $this->rows(['include_rides' => true]);
        $this->assertNotContains('ride:never-found-a-driver', $all);
        $this->assertNotContains('ride:deleted', $all);
        $this->assertSame(['ride:on-the-road', 'ride:scheduled'], $this->rows(['include_rides' => true, 'stage' => 'active']));
        $this->assertSame(['ride:done'], $this->rows(['include_rides' => true, 'stage' => 'completed']));
        $this->assertSame(['ride:cancelled-after-complete-flag', 'ride:cancelled'], $this->rows(['include_rides' => true, 'stage' => 'cancelled']));
    }

    public function test_only_taxi_and_delivery_rides_count_as_rides(): void
    {
        $this->ride('taxi', '2026-10-20 10:00:00');
        $this->ride('delivery', '2026-10-20 11:00:00', ['transport_type' => 'delivery']);
        $this->ride('old-null', '2026-10-20 12:00:00', ['transport_type' => null]);
        foreach (['food', 'grocery', 'pharmacy'] as $i => $type) {
            $this->ride("trip-$type", '2026-10-20 1'.(3 + $i).':00:00', ['transport_type' => $type]);
        }

        $this->assertSame(['ride:old-null', 'ride:delivery', 'ride:taxi'], $this->rows(['include_rides' => true]));
    }

    public function test_marketplace_stage_follows_its_seller_shares(): void
    {
        $this->market('delivered', ['delivered', 'delivered'], '2026-10-20 10:00:00');
        $this->market('partly', ['delivered', 'packed'], '2026-10-20 11:00:00');
        $this->market('paying', ['pending_payment', 'pending_payment'], '2026-10-20 12:00:00');
        $this->market('all-dead', ['cancelled', 'seller_rejected', 'returned_to_seller'], '2026-10-20 13:00:00');
        $this->market('no-shares', [], '2026-10-20 14:00:00');
        $this->market('one-dead-one-delivered', ['cancelled', 'delivered'], '2026-10-20 15:00:00');
        $this->market('one-dead-one-moving', ['expired', 'out_for_delivery'], '2026-10-20 16:00:00');

        $stage = fn (string $s) => $this->rows(['stage' => $s]);

        $this->assertSame(['ecommerce:delivered', 'ecommerce:one-dead-one-delivered'], array_reverse($stage('completed')));
        $this->assertEqualsCanonicalizing(['ecommerce:partly', 'ecommerce:paying', 'ecommerce:one-dead-one-moving'], $stage('active'));
        $this->assertEqualsCanonicalizing(['ecommerce:all-dead', 'ecommerce:no-shares'], $stage('cancelled'));
    }

    // ------------------------------------------------------------------ counts

    public function test_counts_per_module_and_stage_ignore_the_module_and_stage_filters(): void
    {
        $this->ride('r-done', '2026-10-20 10:00:00');
        $this->ride('r-cancel', '2026-10-20 11:00:00', ['is_completed' => false, 'is_cancelled' => true]);
        $this->ride('r-later', '2026-10-20 12:00:00', ['is_completed' => false, 'is_later' => true]);
        $this->shop('food_orders', 'f1', 'preparing', '2026-10-21 10:00:00');
        $this->shop('food_orders', 'f2', 'delivered', '2026-10-21 11:00:00');
        $this->shop('food_orders', 'f3', 'pending_payment', '2026-10-21 12:00:00');
        $this->market('e1', ['delivered'], '2026-10-22 10:00:00');
        DB::table('courier_orders')->insert(['id' => 'c1', 'user_id' => 5, 'status' => 'in_progress', 'created_at' => '2026-10-24 10:00:00']);
        DB::table('courier_orders')->insert(['id' => 'c2', 'user_id' => 5, 'status' => 'failed', 'created_at' => '2026-10-24 11:00:00']);
        DB::table('courier_orders')->insert(['id' => 'c3', 'user_id' => 5, 'status' => 'completed', 'source_type' => 'ecommerce', 'created_at' => '2026-10-24 12:00:00']);

        $svc = $this->svc();
        $counts = $svc->countsIgnoringFilters($this->me, $svc->filters(['include_rides' => true, 'verticals' => ['food'], 'stage' => 'cancelled'], true));

        $this->assertSame(['active' => 1, 'completed' => 1, 'cancelled' => 1], $counts['ride']);
        $this->assertSame(['active' => 1, 'completed' => 1, 'cancelled' => 0], $counts['food'], 'unpaid orders are not counted');
        $this->assertSame(['active' => 0, 'completed' => 1, 'cancelled' => 0], $counts['ecommerce']);
        $this->assertSame(['active' => 1, 'completed' => 0, 'cancelled' => 1], $counts['courier'], 'a marketplace delivery is not counted twice');
        $this->assertSame(['active' => 0, 'completed' => 0, 'cancelled' => 0], $counts['grocery']);
    }

    public function test_counts_leave_out_modules_that_were_not_asked_for(): void
    {
        $svc = $this->svc();

        $this->assertArrayNotHasKey('ride', $svc->counts($this->me, $svc->filters([])));
        $this->assertArrayNotHasKey('courier', $svc->counts($this->me, $svc->filters(['include_rides' => true])));
        $this->assertArrayHasKey('courier', $svc->counts($this->me, $svc->filters([], true)));
    }

    // -------------------------------------------------- the rules stay complete

    /** @return array<string, array{class-string<\BackedEnum>, list<string>}> module => enum, statuses that are deliberately active */
    public static function statusEnums(): array
    {
        return [
            'food' => [FoodOrderStatus::class, ['pending_payment', 'placed', 'store_accepted', 'preparing', 'ready_for_pickup', 'driver_assigned', 'picked_up']],
            'grocery' => [GroceryOrderStatus::class, ['pending_payment', 'placed', 'store_accepted', 'picking', 'packed', 'ready_for_pickup', 'driver_assigned', 'picked_up']],
            'pharmacy' => [PharmacyOrderStatus::class, ['pending_payment', 'placed', 'awaiting_rx_verification', 'store_accepted', 'dispensing', 'ready_for_pickup', 'driver_assigned', 'picked_up']],
            'courier' => [CourierOrderStatus::class, ['pending_payment', 'placed', 'pooled', 'assigned', 'in_progress']],
        ];
    }

    public function test_every_status_of_every_module_is_named_as_active_completed_or_cancelled(): void
    {
        foreach (self::statusEnums() as $vertical => [$enum, $active]) {
            foreach ($enum::cases() as $case) {
                $named = in_array($case->value, UnifiedOrderStage::named($vertical), true);
                $isActive = in_array($case->value, $active, true);
                $this->assertTrue($named xor $isActive, "$vertical status '{$case->value}' must be in exactly one place: a completed/cancelled list, or this test's active list");
            }
        }
    }

    public function test_the_marketplace_dead_list_is_exactly_the_shares_the_customer_is_not_getting(): void
    {
        $dead = array_values(array_map(fn ($c) => $c->value, array_filter(EcommerceSubOrderStatus::cases(), fn ($c) => $c->isDead())));
        sort($dead);
        $listed = UnifiedOrderStage::MARKETPLACE_DEAD;
        sort($listed);

        $this->assertSame($dead, $listed);
    }

    public function test_stage_helpers(): void
    {
        $this->assertSame('completed', UnifiedOrderStage::forStatus('food', 'Delivered'));
        $this->assertSame('cancelled', UnifiedOrderStage::forStatus('pharmacy', 'rx_rejected'));
        $this->assertSame('active', UnifiedOrderStage::forStatus('grocery', 'something_new'));
        $this->assertSame('active', UnifiedOrderStage::forStatus('food', null));
        $this->assertSame('completed', UnifiedOrderStage::forMarketplace('delivered'));
        $this->assertSame('cancelled', UnifiedOrderStage::forMarketplace('cancelled'));
        $this->assertSame('active', UnifiedOrderStage::forMarketplace('partially_delivered'));
        $this->assertSame('cancelled', UnifiedOrderStage::forRide(true, true));
        $this->assertSame('completed', UnifiedOrderStage::forRide(true, false));
        $this->assertSame('active', UnifiedOrderStage::forRide(false, false));
    }
}
