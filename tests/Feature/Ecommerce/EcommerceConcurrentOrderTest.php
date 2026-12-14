<?php

namespace Tests\Feature\Ecommerce;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Order actions under real parallelism (separate processes, one SQLite file): whoever races, a failed
 * sub-order is refunded and released exactly once, and a seller's confirm racing the customer's cancel
 * (or the expiry sweep) has exactly one winner.
 */
class EcommerceConcurrentOrderTest extends EcommerceTestCase
{
    private string $dbFile;

    protected function useDatabase(): void
    {
        $this->dbFile = sys_get_temp_dir().'/ecommerce_orders_'.uniqid().'.sqlite';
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

    /** @param list<array{0: string, 1: int|string, 2: int}> $jobs [action, target, actorId] */
    private function race(array $jobs): array
    {
        $startAt = microtime(true) + 4.0;
        $processes = [];
        foreach ($jobs as [$action, $subId, $actorId]) {
            $p = new Process(
                [PHP_BINARY, base_path('tests/Support/ecommerce_order_worker.php'), $action, (string) $subId, (string) $actorId, (string) $startAt],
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

    /** One wallet-paid sub-order of 245 (200 items + 5 handling + 40 shipping); returns [subId, storeId, userId]. */
    private function paidOrder(): array
    {
        $this->fakeShipping([]);
        $user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara']));
        $store = $this->makeSeller('Racer', self::ZONE_A, ['latitude' => 10.5, 'longitude' => 77.5, 'handling_fee' => 5]);
        $variant = $this->liveProduct($store, $this->makeCategory()->id, 'Tee', 100, ['M' => 10])->variants->first();
        DB::table('user_wallet')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $user->id, 'amount_balance' => 1000, 'amount_added' => 1000, 'amount_spent' => 0]);

        app(\Modules\Ecommerce\Services\EcommerceCartService::class)->addItem($user, $variant->id, 2, self::ZONE_A);
        $quote = app(\Modules\Ecommerce\Services\EcommerceCheckoutQuoteService::class)->build($user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
        $order = app(\Modules\Ecommerce\Services\EcommerceCheckoutService::class)->place($user, [
            'client_token' => 'race-order-1', 'quote_token' => $quote['quote_token'], 'payment_method' => 'wallet',
            'address' => 'x', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];

        return [$order->subOrders[0]->id, $store->id, $user->id, $variant->id];
    }

    public function test_many_simultaneous_cancels_refund_once(): void
    {
        [$sub, , $userId, $variantId] = $this->paidOrder();

        $results = $this->race(array_fill(0, 6, ['cancel', $sub, $userId]));

        $this->assertCount(1, collect($results)->where('outcome', 'ok'), json_encode($results));
        $this->assertCount(5, collect($results)->where('outcome', 'refused:cannot_cancel'), json_encode($results));
        $this->assertEquals(1000.0, (float) DB::table('user_wallet')->where('user_id', $userId)->value('amount_balance'), 'refunded exactly once');
        $this->assertSame(1, DB::table('user_wallet_history')->where('remarks', 'ecommerce_order_refund')->count());
        $this->assertSame(0, (int) DB::table('ecommerce_product_variants')->where('id', $variantId)->value('reserved_qty'), 'released once, never negative');
    }

    public function test_seller_confirm_racing_customer_cancel_has_one_winner(): void
    {
        [$sub, $storeId, $userId, $variantId] = $this->paidOrder();

        $results = $this->race([['confirm', $sub, $storeId], ['cancel', $sub, $userId], ['reject', $sub, $storeId], ['cancel', $sub, $userId]]);

        $status = DB::table('ecommerce_sub_orders')->where('id', $sub)->value('status');
        $this->assertContains($status, ['seller_confirmed', 'cancelled', 'seller_rejected']);
        $this->assertSame(0, collect($results)->filter(fn ($r) => str_starts_with($r['outcome'], 'error'))->count(), json_encode($results));

        $refunds = DB::table('user_wallet_history')->where('remarks', 'ecommerce_order_refund')->count();
        if ($status === 'seller_confirmed') {
            $this->assertSame(0, $refunds);
            $this->assertEquals(755.0, (float) DB::table('user_wallet')->value('amount_balance'));
            $this->assertSame(2, (int) DB::table('ecommerce_product_variants')->where('id', $variantId)->value('reserved_qty'));
        } else {
            $this->assertSame(1, $refunds, 'a failed sub-order is refunded once');
            $this->assertEquals(1000.0, (float) DB::table('user_wallet')->value('amount_balance'));
            $this->assertSame(0, (int) DB::table('ecommerce_product_variants')->where('id', $variantId)->value('reserved_qty'));
        }
    }

    public function test_expiry_sweeps_racing_each_other_refund_once(): void
    {
        [$sub, , $userId] = $this->paidOrder();
        DB::table('ecommerce_sub_orders')->where('id', $sub)->update(['seller_confirm_by' => now()->subMinute()]);

        $this->race(array_fill(0, 4, ['expire', $sub, 0]));

        $this->assertSame('expired', DB::table('ecommerce_sub_orders')->where('id', $sub)->value('status'));
        $this->assertSame(1, DB::table('user_wallet_history')->where('remarks', 'ecommerce_order_refund')->count());
        $this->assertEquals(1000.0, (float) DB::table('user_wallet')->where('user_id', $userId)->value('amount_balance'));
    }

    // ------------------------------------------------------- online payments

    /** An unpaid online order of two sellers (245 + 90 = 335); returns [orderId, paymentId, userId, [teeVariantId, mugVariantId]]. */
    private function unpaidOrder(): array
    {
        $this->fakeShipping([]);
        $user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara']));
        $cat = $this->makeCategory();
        $s1 = $this->makeSeller('One', self::ZONE_A, ['latitude' => 10.5, 'longitude' => 77.5, 'handling_fee' => 5]);
        $s2 = $this->makeSeller('Two', self::ZONE_A, ['latitude' => 11.5, 'longitude' => 77.6]);
        $tee = $this->liveProduct($s1, $cat->id, 'Tee', 100, ['M' => 10])->variants->first();
        $mug = $this->liveProduct($s2, $cat->id, 'Mug', 50, ['One' => 10])->variants->first();

        $carts = app(\Modules\Ecommerce\Services\EcommerceCartService::class);
        $carts->addItem($user, $tee->id, 2, self::ZONE_A);
        $carts->addItem($user, $mug->id, 1, self::ZONE_A);
        $quote = app(\Modules\Ecommerce\Services\EcommerceCheckoutQuoteService::class)->build($user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
        $order = app(\Modules\Ecommerce\Services\EcommerceCheckoutService::class)->place($user, [
            'client_token' => 'race-online-1', 'quote_token' => $quote['quote_token'], 'payment_method' => 'online',
            'address' => 'x', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];

        $paymentId = (string) \Illuminate\Support\Str::uuid();
        DB::table('payments')->insert(['id' => $paymentId, 'user_id' => $user->id, 'amount' => 335, 'payment_for' => 'ecommerce', 'status' => 'S', 'ecommerce_order_id' => $order->id, 'is_paid' => 1]);

        return [$order->id, $paymentId, $user->id, [$tee->id, $mug->id]];
    }

    public function test_many_simultaneous_gateway_callbacks_release_the_order_once(): void
    {
        [$orderId, $paymentId] = $this->unpaidOrder();

        $results = $this->race(array_fill(0, 5, ['settle', $paymentId, 0]));

        $this->assertCount(5, collect($results)->where('outcome', 'ok'), json_encode($results));
        $this->assertEquals(['placed', 'placed'], DB::table('ecommerce_sub_orders')->where('ecommerce_order_id', $orderId)->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, (int) DB::table('ecommerce_orders')->where('id', $orderId)->value('is_paid'));
        $this->assertSame(2, DB::table('ecommerce_order_events')->where('type', 'placed')->where('actor', 'system')->count(), 'each share released exactly once');
        $this->assertSame(0, DB::table('ecommerce_refund_requests')->count());
    }

    /** The money and the stock must always add up, whatever order the racers finished in. */
    private function assertConsistent(string $orderId, array $variantIds): void
    {
        $subs = DB::table('ecommerce_sub_orders')->where('ecommerce_order_id', $orderId)->orderBy('id')->get();
        $live = $subs->whereIn('status', ['placed', 'seller_confirmed']);
        $refunds = (float) DB::table('ecommerce_refund_requests')->where('ecommerce_order_id', $orderId)->sum('refund_amount');
        $paid = (int) DB::table('ecommerce_orders')->where('id', $orderId)->value('is_paid') === 1;

        if ($paid) {
            $this->assertEqualsWithDelta(335.0, (float) $live->sum('total') + $refunds, 0.01, 'paid money = live shares + queued refunds: '.json_encode([$subs->pluck('status'), $refunds]));
        } else {
            $this->assertEquals(0.0, $refunds, 'nothing paid, nothing refunded');
        }
        foreach ($subs as $i => $sub) {
            $reserved = (int) DB::table('ecommerce_product_variants')->where('id', $variantIds[$i])->value('reserved_qty');
            $holds = in_array($sub->status, ['pending_payment', 'placed', 'seller_confirmed'], true);
            $this->assertSame($holds ? ($i === 0 ? 2 : 1) : 0, $reserved, "stock for share {$i} ({$sub->status})");
        }
        $this->assertNotContains('pending_payment', $subs->pluck('status')->all(), 'nothing is left hanging');
    }

    public function test_the_gateway_racing_the_expiry_sweep_ends_consistent(): void
    {
        foreach (range(1, 3) as $round) {
            [$orderId, $paymentId, , $variants] = $this->unpaidOrder_again($round);
            DB::table('ecommerce_orders')->where('id', $orderId)->update(['payment_expires_at' => now()->subMinute()]);

            $this->race([['settle', $paymentId, 0], ['expire_unpaid', 0, 0], ['settle', $paymentId, 0], ['expire_unpaid', 0, 0]]);

            $this->assertConsistent($orderId, $variants);
        }
    }

    public function test_the_gateway_racing_a_customer_cancel_ends_consistent(): void
    {
        foreach (range(1, 3) as $round) {
            [$orderId, $paymentId, $userId, $variants] = $this->unpaidOrder_again($round);

            $this->race([['settle', $paymentId, 0], ['cancel_unpaid', $orderId, $userId], ['settle', $paymentId, 0], ['cancel_unpaid', $orderId, $userId]]);

            $this->assertConsistent($orderId, $variants);
        }
    }

    /** A fresh customer and order for each round (names/skus must not collide with earlier rounds). */
    private function unpaidOrder_again(int $round): array
    {
        if ($round === 1) {
            return $this->unpaidOrder();
        }
        $this->fakeShipping([]);
        $user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => "Cara {$round}"]));
        $s1 = \Modules\Ecommerce\Models\EcommerceStore::query()->where('name', 'One')->first();
        $s2 = \Modules\Ecommerce\Models\EcommerceStore::query()->where('name', 'Two')->first();
        $tee = \Modules\Ecommerce\Models\EcommerceProductVariant::query()->where('ecommerce_store_id', $s1->id)->first();
        $mug = \Modules\Ecommerce\Models\EcommerceProductVariant::query()->where('ecommerce_store_id', $s2->id)->first();
        DB::table('ecommerce_product_variants')->whereIn('id', [$tee->id, $mug->id])->update(['reserved_qty' => 0, 'stock_qty' => 10]);

        $carts = app(\Modules\Ecommerce\Services\EcommerceCartService::class);
        $carts->addItem($user, $tee->id, 2, self::ZONE_A);
        $carts->addItem($user, $mug->id, 1, self::ZONE_A);
        $quote = app(\Modules\Ecommerce\Services\EcommerceCheckoutQuoteService::class)->build($user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
        $order = app(\Modules\Ecommerce\Services\EcommerceCheckoutService::class)->place($user, [
            'client_token' => "race-online-{$round}", 'quote_token' => $quote['quote_token'], 'payment_method' => 'online',
            'address' => 'x', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];
        $paymentId = (string) \Illuminate\Support\Str::uuid();
        DB::table('payments')->insert(['id' => $paymentId, 'user_id' => $user->id, 'amount' => 335, 'payment_for' => 'ecommerce', 'status' => 'S', 'ecommerce_order_id' => $order->id, 'is_paid' => 1]);

        return [$order->id, $paymentId, $user->id, [$tee->id, $mug->id]];
    }
}
