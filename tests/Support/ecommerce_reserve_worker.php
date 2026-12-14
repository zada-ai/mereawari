<?php

/**
 * Child process for EcommerceConcurrentReserveTest: boots the app against a shared SQLite file,
 * waits for a common start instant, then tries to reserve units of one variant.
 *
 * Usage: php ecommerce_reserve_worker.php <variantId> <qty> <startAtEpochFloat>
 * Prints one JSON line: {"outcome":"reserved"|"insufficient"|"error:<message>"}
 */

require __DIR__.'/../../vendor/autoload.php';

[, $variantId, $qty, $startAt] = $argv;

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Make colliding workers QUEUE for the write lock so each really runs the stock check.
config([
    'database.connections.sqlite.transaction_mode' => 'IMMEDIATE',
    'database.connections.sqlite.busy_timeout' => 30000,
]);
Illuminate\Support\Facades\DB::purge('sqlite');

$inventory = app(Modules\Ecommerce\Services\EcommerceInventoryService::class);

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

try {
    $inventory->reserve([(int) $variantId => (int) $qty]);
    $outcome = 'reserved';
} catch (Modules\Ecommerce\Exceptions\InsufficientStockException $e) {
    $outcome = 'insufficient';
} catch (Throwable $e) {
    $outcome = 'error:'.substr($e->getMessage(), 0, 80);
}

echo json_encode(['outcome' => $outcome]), PHP_EOL;
