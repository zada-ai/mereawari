<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Taxi\PaymentType;
use App\Models\Admin\Driver;
use Illuminate\Validation\ValidationException;
use App\Models\Driver\Cod\DriverCodBalance;
use Modules\FoodDelivery\Models\FoodOrder;

/**
 * @group Food-Service-Driver-Cod-Eligibility
 *
 * Checks whether a driver may accept COD food orders based on outstanding balance.
 */
class DriverCodEligibilityService
{
    /**
     * DriverCodEligibilityService constructor.
     *
     * @param  DriverCodLedgerService  $ledger
     */
    public function __construct(
        private readonly DriverCodLedgerService $ledger,
    ) {
    }

    /**
     * COD eligibility snapshot: status, outstanding, limit, blocked, and message.
     *
     * @return array{
     *   status: string,
     *   outstanding_amount: float,
     *   limit: float,
     *   blocked: bool,
     *   can_accept_cod: bool,
     *   message: string|null
     * }
     */
    public function status(int $driverId): array
    {
        if (! $this->ledger->isEnabled()) {
            return [
                'status' => 'allowed',
                'outstanding_amount' => 0.0,
                'limit' => $this->ledger->outstandingLimit(),
                'blocked' => false,
                'can_accept_cod' => true,
                'message' => null,
            ];
        }

        $balance = $this->ledger->getOrCreateBalance($driverId);
        $outstanding = round((float) $balance->outstanding_amount, 2);
        $limit = $this->ledger->outstandingLimit();
        $blocked = $this->ledger->shouldBlockOnLimit()
            && $limit > 0
            && ($balance->cod_blocked_at !== null || $outstanding >= $limit);

        $status = 'allowed';
        $message = null;
        if ($blocked) {
            $status = 'blocked';
            $message = sprintf(
                'COD blocked: outstanding %s exceeds limit %s. Settle cash with admin to continue.',
                number_format($outstanding, 2, '.', ''),
                number_format($limit, 2, '.', '')
            );
        } elseif ($limit > 0 && $outstanding >= ($limit * 0.7)) {
            $status = 'warning';
            $message = sprintf(
                'COD outstanding is high (%s / %s). Please settle soon.',
                number_format($outstanding, 2, '.', ''),
                number_format($limit, 2, '.', '')
            );
        }

        return [
            'status' => $status,
            'outstanding_amount' => $outstanding,
            'limit' => $limit,
            'blocked' => $blocked,
            'can_accept_cod' => ! $blocked,
            'message' => $message,
        ];
    }

    /**
     * Whether the driver can accept COD food orders.
     */
    public function canAcceptCod(int|Driver $driver): bool
    {
        $driverId = $driver instanceof Driver ? (int) $driver->id : (int) $driver;

        return $this->status($driverId)['can_accept_cod'];
    }

    /**
     * Throw when the driver is blocked from accepting COD.
     */
    public function assertCanAcceptCod(int|Driver $driver): void
    {
        $status = $this->status($driver instanceof Driver ? (int) $driver->id : (int) $driver);
        if ($status['can_accept_cod']) {
            return;
        }

        throw ValidationException::withMessages([
            'driver' => $status['message'] ?? 'Driver cannot accept COD food orders until outstanding cash is settled.',
        ]);
    }

    /**
     * Assert COD eligibility when the order is cash; no-op for other payment types.
     */
    public function assertCanAcceptOrder(FoodOrder $order, int|Driver $driver): void
    {
        if ((int) $order->payment_opt !== PaymentType::CASH) {
            return;
        }

        $this->assertCanAcceptCod($driver);
    }

    /**
     * Whether the driver currently has a COD block flag set.
     */
    public function isDriverCodBlocked(int $driverId): bool
    {
        return (bool) DriverCodBalance::query()
            ->where('driver_id', $driverId)
            ->whereNotNull('cod_blocked_at')
            ->exists();
    }
}
