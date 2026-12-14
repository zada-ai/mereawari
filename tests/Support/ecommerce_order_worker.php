<?php

/**
 * Child process for EcommerceConcurrentOrderTest: waits for a common start instant, then performs one
 * order action on a sub-order.
 *
 * Usage: php ecommerce_order_worker.php <action> <target> <actorId> <startAtEpochFloat>
 *   cancel|reject|confirm : target = subOrderId, actor = userId (cancel) / storeId (reject, confirm)
 *   expire / expire_unpaid: sweeps (target and actor ignored)
 *   settle                : target = payment id (the gateway callback)
 *   cancel_unpaid         : target = order uuid, actor = userId
 * Prints one JSON line: {"outcome":"ok"|"refused:<code>"|"error:<message>"}
 */

require __DIR__.'/../../vendor/autoload.php';

[, $action, $subId, $actorId, $startAt] = $argv;

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config([
    'database.connections.sqlite.transaction_mode' => 'IMMEDIATE',
    'database.connections.sqlite.busy_timeout' => 30000,
]);
Illuminate\Support\Facades\DB::purge('sqlite');

$orders = app(Modules\Ecommerce\Services\EcommerceOrderService::class);

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

try {
    match ($action) {
        'settle' => app(Modules\Ecommerce\Services\EcommercePaymentSettlementService::class)->settle(
            App\Models\Payment\PaymentRequest::query()->findOrFail($subId),
            Mockery::mock(Kreait\Firebase\Contract\Database::class)
        ),
        'expire_unpaid' => $orders->expireUnpaid(),
        'cancel_unpaid' => $orders->cancelUnpaidOrder($subId, App\Models\User::query()->findOrFail((int) $actorId)),
        'cancel' => $orders->cancelByCustomer((int) $subId, App\Models\User::query()->findOrFail((int) $actorId)),
        'reject' => $orders->reject((int) $subId, (int) $actorId, 'No stock'),
        'confirm' => $orders->confirm((int) $subId, (int) $actorId),
        'expire' => $orders->expireOverdue(),
    };
    echo json_encode(['outcome' => 'ok']), PHP_EOL;
} catch (Modules\Ecommerce\Exceptions\EcommerceOrderException $e) {
    echo json_encode(['outcome' => 'refused:'.$e->errorCode]), PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['outcome' => 'error:'.substr($e->getMessage(), 0, 120)]), PHP_EOL;
}
