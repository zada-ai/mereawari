<?php

/**
 * Child process for CourierConcurrentClaimTest: boots the app against a shared SQLite file, waits
 * for a common start instant so every worker fires together, then tries to claim one job.
 *
 * Usage: php courier_claim_worker.php <driverId> <orderId> <startAtEpochFloat>
 * Prints one JSON line: {"driver":1,"outcome":"won"|"<error_code>"|"error:<message>"}
 */

require __DIR__.'/../../vendor/autoload.php';

[, $driverId, $orderId, $startAt] = $argv;

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Make colliding workers QUEUE for the write lock instead of failing with "database is locked":
// then every loser really runs the claim guard and has to be turned away by it, which is the
// behaviour under test. (Default SQLite behaviour would reject them before they got that far.)
config([
    'database.connections.sqlite.transaction_mode' => 'IMMEDIATE',
    'database.connections.sqlite.busy_timeout' => 30000,
]);
Illuminate\Support\Facades\DB::purge('sqlite');

$driver = App\Models\Admin\Driver::query()->findOrFail((int) $driverId);
$pool = app(Modules\Courier\Services\CourierPoolService::class);

// Busy-wait to the shared start instant (sleep granularity is too coarse to create real contention).
while (microtime(true) < (float) $startAt) {
    usleep(200);
}

try {
    $pool->claim($driver, $orderId);
    $outcome = 'won';
} catch (Modules\Courier\Exceptions\CourierException $e) {
    $outcome = $e->errorCode;
} catch (Throwable $e) {
    $outcome = 'error:'.substr($e->getMessage(), 0, 80);
}

echo json_encode(['driver' => (int) $driverId, 'outcome' => $outcome]), PHP_EOL;
