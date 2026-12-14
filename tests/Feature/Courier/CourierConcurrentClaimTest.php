<?php

namespace Tests\Feature\Courier;

use Illuminate\Support\Facades\DB;
use Modules\Courier\Models\CourierClaimHistory;
use Modules\Courier\Models\CourierOrder;
use Symfony\Component\Process\Process;

/**
 * The claim guarantee ("exactly one driver wins") tested with REAL parallelism: several operating
 * system processes hit one shared database at the same instant. The sequential claim tests cannot
 * show this; they would pass even with a check-then-write race.
 *
 * Runs on a shared SQLite file, with workers queueing for the write lock so each loser genuinely
 * reaches the claim guard. What this does and does not prove: it shows the claim path is correct
 * across real processes (one winner, losers get `already_claimed`, the database agrees with the
 * winner, history has one row). SQLite's coarse locking would also protect a naive implementation,
 * so it cannot demonstrate MySQL's row-lock behaviour; the safety there comes from the claim being
 * ONE conditional UPDATE (status = pooled AND claimed_by IS NULL), which is atomic in InnoDB.
 */
class CourierConcurrentClaimTest extends CourierTestCase
{
    private string $dbFile;

    protected function useDatabase(): void
    {
        $this->dbFile = sys_get_temp_dir().'/courier_claim_'.uniqid().'.sqlite';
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

    /** @return list<array{driver: int, outcome: string}> */
    private function race(string $orderId, array $driverIds): array
    {
        $startAt = microtime(true) + 3.0; // everyone boots, then fires together
        $processes = [];

        foreach ($driverIds as $driverId) {
            $process = new Process(
                [PHP_BINARY, base_path('tests/Support/courier_claim_worker.php'), (string) $driverId, $orderId, (string) $startAt],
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

    public function test_exactly_one_of_many_simultaneous_claims_wins(): void
    {
        $this->seedPricing();
        $order = $this->createJob();
        $drivers = collect(range(1, 6))->map(fn () => $this->makeDriver())->pluck('id')->all();

        $results = $this->race($order->id, $drivers);

        $winners = collect($results)->where('outcome', 'won');
        $this->assertCount(1, $winners, 'exactly one claim may succeed: '.json_encode($results));

        // Workers queue for the lock, so every loser runs the real claim guard and is turned away by it.
        $losers = collect($results)->where('outcome', '!=', 'won');
        $this->assertCount(5, $losers);
        foreach ($losers as $loser) {
            $this->assertSame('already_claimed', $loser['outcome'], 'a loser must be told the job is gone: '.json_encode($results));
        }

        $fresh = CourierOrder::find($order->id);
        $this->assertSame('assigned', $fresh->status);
        $this->assertSame($winners->first()['driver'], (int) $fresh->claimed_by_driver_id, 'the database agrees with the winner');
        $this->assertSame(1, CourierClaimHistory::where('courier_order_id', $order->id)->where('action', 'claimed')->count());
    }

    public function test_a_driver_racing_for_two_jobs_cannot_exceed_their_cap(): void
    {
        $this->seedPricing();
        $this->setting('courier_max_active_jobs_per_driver', '1');
        $first = $this->createJob();
        $second = $this->createJob();
        $driver = $this->makeDriver()->id;

        // The same driver fires two claims at once for two different jobs.
        $startAt = microtime(true) + 3.0;
        $procs = collect([$first, $second])->map(function ($job) use ($driver, $startAt) {
            $p = new Process(
                [PHP_BINARY, base_path('tests/Support/courier_claim_worker.php'), (string) $driver, $job->id, (string) $startAt],
                base_path(),
                ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->dbFile, 'CACHE_STORE' => 'array',
                    'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'BROADCAST_CONNECTION' => 'null'],
            );
            $p->setTimeout(120);
            $p->start();

            return $p;
        });
        $procs->each->wait();

        $held = CourierOrder::query()->where('claimed_by_driver_id', $driver)->count();
        $this->assertLessThanOrEqual(1, $held, 'a driver capped at 1 job must never end up holding 2');
        $this->assertGreaterThanOrEqual(1, $held, 'one of the two claims should have succeeded');
    }
}
