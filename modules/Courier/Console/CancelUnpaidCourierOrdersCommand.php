<?php

namespace Modules\Courier\Console;

use Illuminate\Console\Command;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierSettingsService;

/**
 * @group Courier-Command-Cancel-Unpaid
 *
 * Cancels jobs whose customer chose to pay online and never did. Nothing was charged, so there is nothing to
 * refund; a promo code on the job is given back (see CourierOrderService::cancel).
 */
class CancelUnpaidCourierOrdersCommand extends Command
{
    protected $signature = 'courier:cancel-unpaid';

    protected $description = 'Cancel courier jobs that were not paid online in time';

    public function handle(CourierSettingsService $settings, CourierOrderService $orders): int
    {
        $minutes = max($settings->int('courier_unpaid_cancel_minutes', 15), 1);
        $cancelled = 0;

        CourierOrder::query()
            ->where('status', CourierOrderStatus::PendingPayment->value)
            ->where('created_at', '<=', now()->subMinutes($minutes))
            ->limit(200)
            ->get()
            ->each(function (CourierOrder $order) use ($orders, &$cancelled) {
                try {
                    $orders->cancel($order, 'payment_timeout', CourierOrderService::CANCELLED_BY_SYSTEM);
                    $cancelled++;
                } catch (\Throwable $e) {
                    report($e);
                }
            });

        $this->info("Cancelled {$cancelled} unpaid courier job(s).");

        return self::SUCCESS;
    }
}
