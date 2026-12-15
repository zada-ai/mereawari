<?php

namespace Tests\Feature\Ecommerce;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceCartService;
use Symfony\Component\Process\Process;

/**
 * Checkout under real parallelism (separate OS processes, one shared SQLite file): a double-submitted
 * order must be created once, and the last units must go to exactly as many buyers as there is stock.
 * Same caveat as the reserve race: this proves exact outcomes across processes; InnoDB row-lock
 * behaviour itself is covered by lockForUpdate on the cart and variant rows.
 */
class EcommerceConcurrentCheckoutTest extends EcommerceTestCase
{
    private string $dbFile;

    protected function useDatabase(): void
    {
        $this->dbFile = sys_get_temp_dir().'/ecommerce_checkout_'.uniqid().'.sqlite';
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

    /** @param list<array{0: int, 1: string}> $buyers [userId, clientToken] */
    private function race(array $buyers): array
    {
        $startAt = microtime(true) + 4.0;
        $processes = [];
        foreach ($buyers as [$userId, $token]) {
            $p = new Process(
                [PHP_BINARY, base_path('tests/Support/ecommerce_checkout_worker.php'), (string) $userId, $token, self::ZONE_A, (string) $startAt],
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

    private function shopperWithCart(string $name, int $variantId, int $qty = 1): User
    {
        $user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => $name]));
        app(EcommerceCartService::class)->addItem($user, $variantId, $qty, self::ZONE_A);

        return $user;
    }

    private function stockedVariant(int $stock): EcommerceProductVariant
    {
        $seller = $this->makeSeller('Race', self::ZONE_A, ['latitude' => 10.5, 'longitude' => 77.5]);

        return $this->liveProduct($seller, $this->makeCategory()->id, 'Racer', 100, ['One' => $stock])->variants->first();
    }

    public function test_a_double_submitted_checkout_creates_one_order(): void
    {
        $variant = $this->stockedVariant(10);
        $user = $this->shopperWithCart('Cara', $variant->id, 2);

        $results = $this->race(array_fill(0, 5, [$user->id, 'same-token-123']));

        $this->assertCount(1, collect($results)->where('outcome', 'placed'), json_encode($results));
        $this->assertCount(4, collect($results)->where('outcome', 'replayed'), json_encode($results));
        $this->assertSame(1, EcommerceOrder::query()->count());
        $this->assertSame(2, $variant->fresh()->reserved_qty, 'stock reserved once, not five times');
        $this->assertCount(1, collect($results)->pluck('order_id')->unique());
    }

    public function test_the_last_units_go_to_exactly_as_many_shoppers_as_there_is_stock(): void
    {
        $variant = $this->stockedVariant(2);
        $buyers = [];
        foreach (range(1, 5) as $i) {
            $buyers[] = [$this->shopperWithCart("Shopper {$i}", $variant->id)->id, "token-shopper-{$i}"];
        }

        $results = $this->race($buyers);

        $this->assertCount(2, collect($results)->where('outcome', 'placed'), json_encode($results));
        $this->assertSame(2, EcommerceOrder::query()->count());
        $fresh = $variant->fresh();
        $this->assertSame(2, $fresh->reserved_qty);
        $this->assertSame(0, $fresh->available_qty);
        $this->assertCount(0, collect($results)->filter(fn ($r) => str_starts_with($r['outcome'], 'error')), 'no unexpected errors: '.json_encode($results));
    }
}
