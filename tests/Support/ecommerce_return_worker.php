<?php

/**
 * Child process for EcommerceConcurrentReturnTest: waits for a common start instant, then performs one return or
 * payout action.
 *
 * Usage: php ecommerce_return_worker.php <action> <target> <actor> <startAtEpochFloat> [extra]
 *   request        : target = subOrderId, actor = userId, extra = "<itemId>:<qty>,..." (a fresh client token each)
 *   accept|problem : target = returnId, actor = storeId
 *   admin_approve  : target = returnId, actor = admin id
 *   cancel|appeal  : target = returnId, actor = userId
 *   process_due    : sweep (target and actor ignored)
 *   build_payout   : target = storeId
 *   mark_paid|cancel_payout : target = payout id, actor = admin id
 * Prints one JSON line: {"outcome":"ok"|"refused:<code>"|"error:<message>"}
 */

require __DIR__.'/../../vendor/autoload.php';

[, $action, $target, $actor, $startAt] = $argv;
$extra = $argv[5] ?? '';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config([
    'database.connections.sqlite.transaction_mode' => 'IMMEDIATE',
    'database.connections.sqlite.busy_timeout' => 30000,
]);
Illuminate\Support\Facades\DB::purge('sqlite');

// The Food payout-method tables are not part of these tests: a seller counts as having an account.
$app->bind(Modules\Ecommerce\Services\EcommerceStorePayoutMethodService::class, fn () => new class extends Modules\Ecommerce\Services\EcommerceStorePayoutMethodService {
    public function __construct()
    {
    }

    public function storeHasValidPayoutAccount(Modules\Ecommerce\Models\EcommerceStore $store): bool
    {
        return true;
    }

    public function buildSnapshot(Modules\Ecommerce\Models\EcommerceStore $store): ?array
    {
        return ['method_name' => 'Bank', 'fields' => []];
    }
});

$returns = app(Modules\Ecommerce\Services\EcommerceReturnService::class);
$payouts = app(Modules\Ecommerce\Services\EcommercePayoutService::class);

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

try {
    match ($action) {
        'request' => $returns->request(
            App\Models\User::query()->findOrFail((int) $actor),
            (int) $target,
            array_map(fn ($p) => ['item_id' => (int) explode(':', $p)[0], 'quantity' => (int) explode(':', $p)[1]], explode(',', $extra)),
            'changed_mind', null, [], 'tok-'.bin2hex(random_bytes(6))
        ),
        'accept' => $returns->sellerAccept((int) $target, (int) $actor, true),
        'problem' => $returns->sellerReportProblem((int) $target, (int) $actor, 'Not as returned'),
        'admin_approve' => $returns->adminDecide((int) $target, (int) $actor, 'approve', null, 'ok', false),
        'cancel' => $returns->cancel(App\Models\User::query()->findOrFail((int) $actor), (int) $target),
        'appeal' => $returns->appeal(App\Models\User::query()->findOrFail((int) $actor), (int) $target, null),
        'process_due' => $returns->processDue(),
        'build_payout' => $payouts->build((int) $target),
        'mark_paid' => $payouts->markPaid((int) $target, 'UTR-'.getmypid(), (int) $actor),
        'cancel_payout' => $payouts->cancel((int) $target, (int) $actor),
    };
    echo json_encode(['outcome' => 'ok']), PHP_EOL;
} catch (Modules\Ecommerce\Exceptions\EcommerceOrderException $e) {
    echo json_encode(['outcome' => 'refused:'.$e->errorCode]), PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['outcome' => 'error:'.substr($e->getMessage(), 0, 160)]), PHP_EOL;
}
