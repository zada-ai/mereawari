<?php

namespace Tests\Feature\Ecommerce;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceOrderService;
use Modules\Ecommerce\Services\EcommerceReturnService;
use Symfony\Component\Process\Process;

/**
 * Returns and payouts under real parallelism (separate processes, one SQLite file): however the seller, an admin, the
 * sweep and a customer race, a return is refunded once, a share holds one open return, and a ledger entry is swept
 * into one payout at most.
 */
class EcommerceConcurrentReturnTest extends EcommerceTestCase
{
    private string $dbFile;

    protected function useDatabase(): void
    {
        $this->dbFile = sys_get_temp_dir().'/ecommerce_returns_'.uniqid().'.sqlite';
        touch($this->dbFile);
        config(['database.connections.sqlite.database' => $this->dbFile]);
        DB::purge('sqlite');
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        @unlink($this->dbFile);
        parent::tearDown();
    }

    /** @param list<array{0: string, 1: int|string, 2: int, 3?: string}> $jobs */
    private function race(array $jobs): array
    {
        $startAt = microtime(true) + 4.0;
        $processes = [];
        foreach ($jobs as $job) {
            [$action, $target, $actor] = $job;
            $p = new Process(
                [PHP_BINARY, base_path('tests/Support/ecommerce_return_worker.php'), $action, (string) $target, (string) $actor, (string) $startAt, $job[3] ?? ''],
                base_path(),
                ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->dbFile, 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'BROADCAST_CONNECTION' => 'null'],
            );
            $p->setTimeout(120);
            $p->start();
            $processes[] = $p;
        }

        $results = [];
        foreach ($processes as $p) {
            $p->wait();
            $decoded = json_decode(trim(collect(explode("\n", trim($p->getOutput())))->last() ?? ''), true);
            $this->assertIsArray($decoded, "worker gave no result. stdout: {$p->getOutput()} stderr: {$p->getErrorOutput()}");
            $results[] = $decoded;
        }

        return $results;
    }

    /**
     * A delivered wallet-paid share of 3 x Tee (100) with 10% tax, set up without Courier: [subId, storeId, userId, itemId].
     */
    private function deliveredShare(): array
    {
        $this->fakeShipping([]);
        \App\Models\Setting::query()->updateOrCreate(['name' => 'ecommerce_use_courier'], ['value' => '0']);
        \App\Models\Setting::query()->updateOrCreate(['name' => 'service_tax_for_ecommerce'], ['value' => '10']);
        \App\Models\Setting::query()->updateOrCreate(['name' => 'ecommerce_minimum_payout_amount'], ['value' => '1']);
        $user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara', 'mobile' => '1']));
        $store = $this->makeSeller('Racer', self::ZONE_A, ['latitude' => 10.5, 'longitude' => 77.5, 'handling_fee' => 5]);
        $variant = $this->liveProduct($store, $this->makeCategory('Fashion', ['commission_percent' => 10])->id, 'Tee', 100, ['M' => 10])->variants->first();
        DB::table('user_wallet')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $user->id, 'amount_balance' => 2000, 'amount_added' => 2000, 'amount_spent' => 0]);

        app(EcommerceCartService::class)->addItem($user, $variant->id, 3, self::ZONE_A);
        $quote = app(EcommerceCheckoutQuoteService::class)->build($user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
        $order = app(EcommerceCheckoutService::class)->place($user, [
            'client_token' => 'race-ret-'.uniqid(), 'quote_token' => $quote['quote_token'], 'payment_method' => 'wallet',
            'address' => 'x', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];
        $sub = $order->subOrders[0];
        $orders = app(EcommerceOrderService::class);
        $orders->confirm($sub->id, $store->id);
        $orders->pack($sub->id, $store->id);

        // Delivery itself is covered elsewhere; here the share is simply delivered, the way the sync leaves it.
        DB::transaction(function () use ($sub) {
            DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['status' => 'delivered', 'delivered_at' => now()]);
            app(EcommerceReturnService::class)->onDelivered(\Modules\Ecommerce\Models\EcommerceSubOrder::query()->find($sub->id));
        });

        return [$sub->id, $store->id, $user->id, $sub->items()->value('id')];
    }

    private function moveTo(int $returnId, string $status): void
    {
        $values = ['status' => $status];
        if ($status === 'received') {
            $values += ['picked_up_at' => now(), 'received_at' => now(), 'auto_release_at' => now()->subMinute()];
        }
        DB::table('ecommerce_return_requests')->where('id', $returnId)->update($values);
    }

    private function newReturn(int $subId, int $userId, int $itemId, int $qty = 1, string $reason = 'defective'): int
    {
        return app(EcommerceReturnService::class)->request(User::query()->findOrFail($userId), $subId, [['item_id' => $itemId, 'quantity' => $qty]], $reason, null, ['p.jpg'])['return']->id;
    }

    private function refundsPaid(): int
    {
        return DB::table('user_wallet_history')->where('remarks', 'ecommerce_return_refund')->count();
    }

    public function test_a_seller_accepting_twice_and_the_release_sweep_refund_once(): void
    {
        [$sub, $storeId, $userId, $itemId] = $this->deliveredShare();
        $return = $this->newReturn($sub, $userId, $itemId);
        $this->moveTo($return, 'received');
        $before = (float) DB::table('user_wallet')->value('amount_balance');

        $results = $this->race([
            ['accept', $return, $storeId], ['accept', $return, $storeId], ['accept', $return, $storeId],
            ['process_due', 0, 0], ['process_due', 0, 0],
        ]);

        $this->assertSame(0, collect($results)->filter(fn ($r) => str_starts_with($r['outcome'], 'error'))->count(), json_encode($results));
        $this->assertSame('refunded', DB::table('ecommerce_return_requests')->where('id', $return)->value('status'));
        $this->assertSame(1, $this->refundsPaid(), 'one refund however many raced');
        $paid = (float) DB::table('ecommerce_return_requests')->where('id', $return)->value('refund_amount');
        $this->assertEquals(round($before + $paid, 2), (float) DB::table('user_wallet')->value('amount_balance'));
        $this->assertSame(2, DB::table('ecommerce_seller_ledger')->where('ecommerce_return_request_id', $return)->count(), 'seller debited once (items + shipping)');
    }

    public function test_a_seller_problem_report_racing_the_release_has_one_outcome(): void
    {
        [$sub, $storeId, $userId, $itemId] = $this->deliveredShare();
        $return = $this->newReturn($sub, $userId, $itemId);
        $this->moveTo($return, 'received');

        $this->race([['problem', $return, $storeId], ['process_due', 0, 0], ['accept', $return, $storeId], ['problem', $return, $storeId]]);

        $status = DB::table('ecommerce_return_requests')->where('id', $return)->value('status');
        $this->assertContains($status, ['refunded', 'disputed']);
        $this->assertSame($status === 'refunded' ? 1 : 0, $this->refundsPaid());
        $this->assertSame($status === 'refunded' ? 2 : 0, DB::table('ecommerce_seller_ledger')->where('ecommerce_return_request_id', $return)->count());
    }

    public function test_an_admin_decision_racing_the_seller_never_pays_twice(): void
    {
        [$sub, $storeId, $userId, $itemId] = $this->deliveredShare();
        $return = $this->newReturn($sub, $userId, $itemId);
        $this->moveTo($return, 'received');
        DB::table('ecommerce_return_requests')->where('id', $return)->update(['status' => 'disputed', 'dispute_by' => 'seller']);

        $this->race([['admin_approve', $return, 9], ['admin_approve', $return, 9], ['accept', $return, $storeId]]);

        $this->assertSame('refunded', DB::table('ecommerce_return_requests')->where('id', $return)->value('status'));
        $this->assertSame(1, $this->refundsPaid());
    }

    public function test_simultaneous_requests_for_one_share_make_one_open_return_and_no_over_return(): void
    {
        [$sub, , $userId, $itemId] = $this->deliveredShare();

        $results = $this->race(array_fill(0, 5, ['request', $sub, $userId, "{$itemId}:2"]));

        $this->assertSame(0, collect($results)->filter(fn ($r) => str_starts_with($r['outcome'], 'error'))->count(), json_encode($results));
        $this->assertCount(1, collect($results)->where('outcome', 'ok'), json_encode($results));
        $this->assertCount(4, collect($results)->where('outcome', 'refused:return_open'), json_encode($results));
        $this->assertSame(1, DB::table('ecommerce_return_requests')->count());
    }

    public function test_withdrawing_twice_cancels_once(): void
    {
        [$sub, , $userId, $itemId] = $this->deliveredShare();
        $return = $this->newReturn($sub, $userId, $itemId, 1, 'changed_mind');

        $results = $this->race([['cancel', $return, $userId], ['cancel', $return, $userId], ['cancel', $return, $userId]]);

        $this->assertCount(1, collect($results)->where('outcome', 'ok'), json_encode($results));
        $this->assertSame('cancelled', DB::table('ecommerce_return_requests')->where('id', $return)->value('status'));
        $this->assertSame(0, $this->refundsPaid());
    }

    public function test_racing_payout_builds_sweep_each_entry_into_one_batch(): void
    {
        [$sub, $storeId] = $this->deliveredShare();
        DB::table('ecommerce_seller_ledger')->update(['available_at' => now()->subDay()]);
        $expected = (float) DB::table('ecommerce_seller_ledger')->sum('amount');

        $this->race(array_fill(0, 5, ['build_payout', $storeId, 0]));

        $this->assertSame(1, DB::table('ecommerce_seller_payouts')->count(), 'one batch');
        $this->assertEquals($expected, (float) DB::table('ecommerce_seller_payouts')->value('amount'));
        $this->assertSame(0, DB::table('ecommerce_seller_ledger')->whereNull('payout_id')->count());
    }

    public function test_marking_paid_racing_a_cancel_has_one_winner_and_a_consistent_ledger(): void
    {
        [$sub, $storeId] = $this->deliveredShare();
        DB::table('ecommerce_seller_ledger')->update(['available_at' => now()->subDay()]);
        $this->race([['build_payout', $storeId, 0]]);
        $payout = (int) DB::table('ecommerce_seller_payouts')->value('id');

        $this->race([['mark_paid', $payout, 9], ['cancel_payout', $payout, 9], ['mark_paid', $payout, 9], ['cancel_payout', $payout, 9]]);

        $status = DB::table('ecommerce_seller_payouts')->where('id', $payout)->value('status');
        $this->assertContains($status, ['paid', 'cancelled']);
        $swept = DB::table('ecommerce_seller_ledger')->where('payout_id', $payout)->count();
        $this->assertSame($status === 'paid' ? 1 : 0, $swept, 'a cancelled batch releases its entries; a paid one keeps them');
    }
}
