<?php

namespace Modules\Courier\Services;

use Illuminate\Database\Eloquent\Builder;
use App\Jobs\Notifications\SendPushNotification;
use App\Models\Admin\Driver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Enums\CourierStopStatus;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Failure-Review
 *
 * A human second look at jobs where the driver turned up (tapped "arrived") but the job failed or
 * was cancelled and the automatic rules paid no call-out fee: an "other" failure reason, an arrival
 * GPS could not confirm, the driver's daily cap, or a system cancellation.
 *
 * The admin either approves a fee (never above the driver's normal pay) or dismisses the job with
 * a note. Either way it leaves the queue and records who decided.
 */
class CourierFailureReviewService
{
    public const APPROVED = 'approved';
    public const DISMISSED = 'dismissed';

    public function __construct(private readonly CourierEarningsService $earnings)
    {
    }

    /** Jobs the driver reached but was not paid for. `$reviewed` false = awaiting a decision. */
    public function query(bool $reviewed = false): Builder
    {
        return CourierOrder::query()
            ->whereNotNull('claimed_by_driver_id')
            // Decided already (a fee of 0 is a decision); a system cancellation is never decided, so it is always here.
            ->where(fn ($q) => $q->whereNotNull('settled_at')
                ->orWhere(fn ($c) => $c->where('status', CourierOrderStatus::Cancelled->value)
                    ->whereNotIn('cancelled_by', CourierOrderService::COMPENSATED_CANCELLERS)))
            ->where(fn ($q) => $q
                ->where('status', CourierOrderStatus::Failed->value)
                ->orWhere('status', CourierOrderStatus::Cancelled->value))
            ->whereHas('stops', fn ($s) => $s->whereNotNull('arrived_at'))
            ->when($reviewed,
                fn ($q) => $q->whereNotNull('failure_review_status'),
                fn ($q) => $q->whereNull('failure_review_status')->where('callout_fee', '<=', 0));
    }

    /**
     * Why the automatic rules paid nothing, in the order they are checked.
     *
     * @return string|null reason_other | unverified_arrival | daily_cap | system_cancel | disabled; null if nothing explains it
     */
    public function whyNoFee(CourierOrder $order): ?string
    {
        $enabled = get_settings('courier_callout_fee_enabled');
        if ($enabled !== null && $enabled !== '' && (int) $enabled !== 1) {
            return 'disabled';
        }

        $cancelled = $order->status === CourierOrderStatus::Cancelled->value;
        if ($cancelled && ! in_array($order->cancelled_by, CourierOrderService::COMPENSATED_CANCELLERS, true)) {
            return 'system_cancel';
        }

        if (! $cancelled) {
            $failed = $order->stops()->where('status', CourierStopStatus::Failed->value)->whereNotNull('arrived_at')->get();
            if ($failed->isNotEmpty() && $failed->every(fn ($s) => ! in_array($s->failure_reason_code, CourierEarningsService::CALLOUT_REASONS, true))) {
                return 'reason_other';
            }
        }

        $verified = $cancelled
            ? $order->stops()->where('arrival_verified', true)->exists()
            : $order->stops()->where('status', CourierStopStatus::Failed->value)->where('arrival_verified', true)->exists();
        if (! $verified) {
            return 'unverified_arrival';
        }

        return $this->earnings->calloutCapReached($order) ? 'daily_cap' : null;
    }

    /** What the normal rule would pay, ignoring every gate: the amount the admin starts from. */
    public function suggestedFee(CourierOrder $order): float
    {
        $percent = min(max((float) (get_settings('courier_callout_fee_percent') ?? 50), 0), 100);

        return round((float) $order->driver_amount * $percent / 100, 2);
    }

    /** @throws CourierException */
    public function approve(CourierOrder $order, int $adminId, float $amount, string $note): CourierOrder
    {
        return DB::transaction(function () use ($order, $adminId, $amount, $note) {
            $locked = $this->lockPending($order);

            $paid = $this->earnings->payCalloutManually($locked, $amount);

            // Only once the payment has really committed, and never allowed to undo it.
            DB::afterCommit(fn () => $this->tellDriver($locked, $paid));

            return $this->record($locked, self::APPROVED, $adminId, $note);
        });
    }

    /** @throws CourierException */
    public function dismiss(CourierOrder $order, int $adminId, string $note): CourierOrder
    {
        return DB::transaction(fn () => $this->record($this->lockPending($order), self::DISMISSED, $adminId, $note));
    }

    private function lockPending(CourierOrder $order): CourierOrder
    {
        $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

        if ($locked->failure_review_status !== null) {
            throw new CourierException('already_reviewed', 'This job has already been reviewed.', 409);
        }
        if (! $this->query()->whereKey($locked->id)->exists()) {
            throw new CourierException('not_reviewable', 'This job is not waiting for a review.', 409);
        }

        return $locked;
    }

    private function record(CourierOrder $order, string $status, int $adminId, string $note): CourierOrder
    {
        $order->forceFill([
            'failure_review_status' => $status,
            'failure_reviewed_by' => $adminId,
            'failure_reviewed_at' => now(),
            'failure_review_note' => $note,
        ])->save();

        return $order->fresh();
    }

    /** A push so the driver knows money arrived and for which job. Best effort. */
    private function tellDriver(CourierOrder $order, float $amount): void
    {
        try {
            $driver = Driver::query()->with('user')->find($order->claimed_by_driver_id);
            $user = $driver?->user;
            if (! $user || empty($user->fcm_token)) {
                return;
            }

            dispatch(new SendPushNotification(
                $user,
                'Call-out fee paid',
                sprintf('%s%s was added to your wallet for job %s.', $this->currencySymbolFor($driver), number_format($amount, 2), $order->order_no),
                ['push_type' => 'courier_callout_fee', 'courier_order_id' => (string) $order->id, 'amount' => (string) $amount],
            ));
        } catch (\Throwable $e) {
            Log::warning('Courier call-out fee notification failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    /** The driver's own currency: their service location's, else the platform default. Never fails the push. */
    private function currencySymbolFor(Driver $driver): string
    {
        try {
            $symbol = $driver->serviceLocation?->currency_symbol;
        } catch (\Throwable) {
            $symbol = null;
        }

        return (string) ($symbol ?: get_settings('currency_symbol') ?: '');
    }
}
