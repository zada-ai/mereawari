<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceOrderService;
use Modules\Ecommerce\Services\EcommerceReturnService;
use Tests\Feature\Ecommerce\Concerns\RecordsFirebase;

/**
 * Shared set-up for return tests: a delivered, wallet- or cash-paid share of 2 x Tee (100) and 3 x Odd (33.33) at
 * 10% tax, delivered through a real Courier job.
 */
abstract class EcommerceReturnTestCase extends EcommerceCourierTestCase
{
    use RecordsFirebase;

    protected int $teeItem;

    protected int $oddItem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->recordFirebase();
        Setting::query()->updateOrCreate(['name' => 'service_tax_for_ecommerce'], ['value' => '10']);
        $this->liveProduct($this->seller, EcommerceProductVariant::query()->firstOrFail()->product->ecommerce_category_id ?? 1, 'Odd', 33.33, ['X' => 30]);
    }

    protected function returns(): EcommerceReturnService
    {
        return app(EcommerceReturnService::class);
    }

    /** A wallet-paid, delivered share: 2 x Tee (100) and 3 x Odd (33.33). Items: [teeItemId, oddItemId]. */
    protected function delivered(string $method = 'wallet'): EcommerceSubOrder
    {
        if ($method === 'wallet' && ! DB::table('user_wallet')->where('user_id', $this->user->id)->exists()) {
            DB::table('user_wallet')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->user->id, 'amount_balance' => 5000, 'amount_added' => 5000, 'amount_spent' => 0]);
        }
        $cart = app(EcommerceCartService::class);
        $cart->addItem($this->user, EcommerceProductVariant::query()->where('sku', 'like', 'TEE%')->value('id'), 2, self::ZONE_A);
        $cart->addItem($this->user, EcommerceProductVariant::query()->where('sku', 'like', 'ODD%')->value('id'), 3, self::ZONE_A);
        $quote = app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
        $order = app(EcommerceCheckoutService::class)->place($this->user, [
            'client_token' => 'tok-'.bin2hex(random_bytes(6)), 'quote_token' => $quote['quote_token'], 'payment_method' => $method,
            'address' => '12 MG Road', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];
        $sub = $order->subOrders[0];
        $orders = app(EcommerceOrderService::class);
        $orders->confirm($sub->id, $this->seller->id);
        $orders->pack($sub->id, $this->seller->id);

        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub->fresh(), $driver);
        $drop = $this->arriveAtDropoff($sub, $driver);
        app(\Modules\Courier\Services\CourierStopService::class)->complete($driver, $drop->id, [['type' => 'otp', 'value' => $sub->fresh()->delivery_code]]);

        $sub = $sub->fresh(['items']);
        $this->teeItem = $sub->items->firstWhere('product_name', 'Tee')->id;
        $this->oddItem = $sub->items->firstWhere('product_name', 'Odd')->id;

        return $sub;
    }

    /** Lines for a specific share (items differ per share). */
    protected function linesFor(EcommerceSubOrder $sub, int $tee = 0, int $odd = 0): array
    {
        $sub->loadMissing('items');

        return array_values(array_filter([
            $tee ? ['item_id' => $sub->items->firstWhere('product_name', 'Tee')->id, 'quantity' => $tee] : null,
            $odd ? ['item_id' => $sub->items->firstWhere('product_name', 'Odd')->id, 'quantity' => $odd] : null,
        ]));
    }

    protected function lines(int $tee = 0, int $odd = 0): array
    {
        return array_values(array_filter([
            $tee ? ['item_id' => $this->teeItem, 'quantity' => $tee] : null,
            $odd ? ['item_id' => $this->oddItem, 'quantity' => $odd] : null,
        ]));
    }

    protected function refundCode(callable $fn): ?string
    {
        try {
            $fn();
        } catch (EcommerceOrderException $e) {
            return $e->errorCode;
        }

        return null;
    }

    protected function wallet(): float
    {
        return (float) DB::table('user_wallet')->where('user_id', $this->user->id)->value('amount_balance');
    }

    protected function stock(string $like): int
    {
        return (int) EcommerceProductVariant::query()->where('sku', 'like', $like)->value('stock_qty');
    }

    /** Request, then drive the return to "received" the way the courier sync will. */
    protected function received(EcommerceSubOrder $sub, array $lines, string $reason = 'defective'): EcommerceReturnRequest
    {
        $r = $this->returns()->request($this->user, $sub->id, $lines, $reason, null, ['p.jpg'])['return'];
        if ($r->status->value === 'requested') {
            $this->returns()->sellerApprove($r->id, $this->seller->id);
        }
        $this->returns()->markPickedUp($r->id);

        return $this->returns()->markReceived($r->id);
    }
}
