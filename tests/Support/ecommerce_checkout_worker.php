<?php

/**
 * Child process for EcommerceConcurrentCheckoutTest: quotes the customer's cart, waits for a common
 * start instant, then places the order.
 *
 * Usage: php ecommerce_checkout_worker.php <userId> <clientToken> <zoneId> <startAtEpochFloat>
 * Prints one JSON line: {"outcome":"placed"|"replayed"|"refused:<code>"|"error:<message>","order_id":...}
 */

require __DIR__.'/../../vendor/autoload.php';

[, $userId, $token, $zoneId, $startAt] = $argv;

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config([
    'database.connections.sqlite.transaction_mode' => 'IMMEDIATE',
    'database.connections.sqlite.busy_timeout' => 30000,
]);
Illuminate\Support\Facades\DB::purge('sqlite');

// Flat-rate stand-in for the Courier rate card.
$app->instance(Modules\Ecommerce\Services\EcommerceShippingQuoter::class, new class extends Modules\Ecommerce\Services\EcommerceShippingQuoter
{
    public function quote(array $pickup, array $dropoff, array $parcel, ?string $zoneId): array
    {
        return ['fee' => 40.0, 'size_tier_id' => null, 'distance_km' => 1.0];
    }
});

$user = App\Models\User::query()->findOrFail((int) $userId);
$delivery = ['lat' => 12.97, 'lng' => 77.59];

try {
    $quote = app(Modules\Ecommerce\Services\EcommerceCheckoutQuoteService::class)->build($user, $delivery, $zoneId);
} catch (Throwable $e) {
    echo json_encode(['outcome' => 'error:quote '.substr($e->getMessage(), 0, 80)]), PHP_EOL;
    exit;
}

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

try {
    $result = app(Modules\Ecommerce\Services\EcommerceCheckoutService::class)->place($user, [
        'client_token' => $token,
        'quote_token' => $quote['quote_token'],
        'payment_method' => 'cod',
        'address' => 'Race Street',
        'lat' => 12.97,
        'lng' => 77.59,
    ], $zoneId);
    echo json_encode(['outcome' => $result['replayed'] ? 'replayed' : 'placed', 'order_id' => $result['order']->id]), PHP_EOL;
} catch (Modules\Ecommerce\Exceptions\EcommerceCheckoutException $e) {
    echo json_encode(['outcome' => 'refused:'.$e->errorCode]), PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['outcome' => 'error:'.substr($e->getMessage(), 0, 120)]), PHP_EOL;
}
