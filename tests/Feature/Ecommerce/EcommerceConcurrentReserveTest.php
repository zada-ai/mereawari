<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceProductService;
use Symfony\Component\Process\Process;

/**
 * "Never sell the last unit twice" tested with REAL parallelism: several OS processes try to
 * reserve the same variant at the same instant against one shared database.
 *
 * Caveat (same as the Courier claim race test): SQLite's coarse write lock would also protect a
 * naive read-then-write, so this proves the reservation path is correct across real processes
 * (exact winner count, no oversell, database agrees) but not InnoDB row-lock behaviour. On MySQL
 * the guarantee comes from `lockForUpdate()` on the variant row inside the transaction.
 */
class EcommerceConcurrentReserveTest extends EcommerceTestCase
{
    private string $dbFile;

    protected function useDatabase(): void
    {
        $this->dbFile = sys_get_temp_dir().'/ecommerce_reserve_'.uniqid().'.sqlite';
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

    /** @return list<array{outcome: string}> */
    private function race(int $variantId, int $workers, int $qty = 1): array
    {
        $startAt = microtime(true) + 3.0;
        $processes = [];

        for ($i = 0; $i < $workers; $i++) {
            $process = new Process(
                [PHP_BINARY, base_path('tests/Support/ecommerce_reserve_worker.php'), (string) $variantId, (string) $qty, (string) $startAt],
                base_path(),
                [
                    'APP_ENV' => 'testing',
                    'DB_CONNECTION' => 'sqlite',
                    'DB_DATABASE' => $this->dbFile,
                    'CACHE_STORE' => 'array',
                    'SESSION_DRIVER' => 'array',
                    'QUEUE_CONNECTION' => 'sync',
                    'BROADCAST_CONNECTION' => 'null',
                ],
            );
            $process->setTimeout(120);
            $process->start();
            $processes[] = $process;
        }

        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            $line = trim(collect(explode("\n", trim($process->getOutput())))->last() ?? '');
            $decoded = json_decode($line, true);
            $this->assertIsArray($decoded, "worker produced no result. stdout: {$process->getOutput()} stderr: {$process->getErrorOutput()}");
            $results[] = $decoded;
        }

        return $results;
    }

    private function variantWithStock(int $stock): EcommerceProductVariant
    {
        $category = $this->makeCategory();
        $store = $this->makeSeller();
        $service = app(EcommerceProductService::class);
        $payload = $this->simplePayload($category->id, 'RACE');
        $payload['variants'][0]['stock_qty'] = $stock;

        return $service->save($store, $service->validate($payload, $store))->variants->first();
    }

    public function test_the_last_unit_is_sold_exactly_once(): void
    {
        $variant = $this->variantWithStock(1);

        $results = $this->race($variant->id, 6);

        $this->assertCount(1, collect($results)->where('outcome', 'reserved'), 'exactly one buyer gets the last unit: '.json_encode($results));
        $this->assertCount(5, collect($results)->where('outcome', 'insufficient'), 'the rest are told it is gone: '.json_encode($results));
        $this->assertSame(1, (int) EcommerceProductVariant::query()->whereKey($variant->id)->value('reserved_qty'));
    }

    public function test_reservations_never_exceed_stock_under_contention(): void
    {
        $variant = $this->variantWithStock(3);

        $results = $this->race($variant->id, 8);

        $this->assertCount(3, collect($results)->where('outcome', 'reserved'), json_encode($results));
        $this->assertCount(5, collect($results)->where('outcome', 'insufficient'), json_encode($results));

        $fresh = EcommerceProductVariant::query()->findOrFail($variant->id);
        $this->assertSame(3, $fresh->reserved_qty);
        $this->assertSame(0, $fresh->available_qty);
    }
}
