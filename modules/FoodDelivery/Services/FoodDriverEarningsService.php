<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Base\Constants\Taxi\PaymentType;
use App\Models\Admin\Driver;
use Illuminate\Support\Facades\Log;
use Modules\FoodDelivery\Models\FoodOrder;

/**
 * Credits driver delivery-fee share to wallet on successful prepaid/online deliver.
 * COD earnings remain in physical cash by default (see food_cod_credit_earnings_to_wallet).
 */
class FoodDriverEarningsService
{
    /**
     * Credit the driver's delivery-fee share to wallet when a prepaid/online order completes.
     */
    public function creditDeliveryShareOnComplete(FoodOrder $order, ?int $driverId = null): void
    {
        $order->loadMissing('trip');
        $driverId = $driverId && $driverId > 0
            ? $driverId
            : (int) ($order->trip?->driver_id ?? 0);
        if ($driverId <= 0 && $order->request_id) {
            $driverId = (int) (\App\Models\Request\Request::query()
                ->where('id', $order->request_id)
                ->value('driver_id') ?? 0);
        }
        if ($driverId <= 0) {
            return;
        }

        $driver = Driver::query()->find($driverId);
        if (! $driver) {
            return;
        }

        // Net of food_admin_commission_from_driver (+ subscription waiver).
        $amount = app(FoodRequestBillBuilder::class)->netDriverShare($order, $driver);
        if ($amount <= 0) {
            return;
        }

        // COD: earnings kept in cash unless settings opt into wallet credit (handled in ledger).
        if ((int) $order->payment_opt === PaymentType::CASH) {
            return;
        }

        $idempotency = 'food_delivery_earn:'.$order->id;

        $already = $driver->driverWalletHistory()
            ->where('transaction_id', $order->id)
            ->where('remarks', WalletRemarks::FOOD_DELIVERY_EARNING)
            ->exists();

        if ($already) {
            return;
        }

        try {
            $wallet = $driver->driverWallet;
            if (! $wallet) {
                $wallet = $driver->driverWallet()->create([
                    'amount_added' => 0,
                    'amount_balance' => 0,
                    'amount_spent' => 0,
                ]);
            }

            $wallet->amount_added = round((float) $wallet->amount_added + $amount, 2);
            $wallet->amount_balance = round((float) $wallet->amount_balance + $amount, 2);
            $wallet->save();

            $driver->driverWalletHistory()->create([
                'amount' => $amount,
                'transaction_id' => $order->id,
                'remarks' => WalletRemarks::FOOD_DELIVERY_EARNING,
                'request_id' => $order->request_id,
                'is_credit' => true,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Food delivery earning credit failed', [
                'order_id' => $order->id,
                'driver_id' => $driverId,
                'error' => $e->getMessage(),
                'idempotency' => $idempotency,
            ]);
        }
    }
}
