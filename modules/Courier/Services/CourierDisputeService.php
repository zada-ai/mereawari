<?php

namespace Modules\Courier\Services;

use App\Models\Admin\Driver;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use App\Models\User;
use App\Base\Constants\Masters\WalletRemarks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierDispute;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Support\CourierNotificationCopy as Copy;

/**
 * @group Courier-Service-Dispute
 *
 * A customer reports a problem with a delivered job (within a window after delivery); the admin approves a refund
 * to the customer's wallet, or declines. The platform bears an approved refund; the admin may instead charge the
 * driver for it when the setting allows.
 */
class CourierDisputeService
{
    /** What the app offers; it translates them. `damaged` needs photos. */
    public const REASONS = ['damaged', 'not_received', 'wrong_charge', 'driver_conduct', 'other'];

    public const PHOTO_REQUIRED = ['damaged'];

    public const MAX_PHOTOS = 4;

    public function __construct(
        private readonly CourierSettingsService $settings,
        private readonly CourierCustomerNotificationService $notifications,
    ) {
    }

    public function enabled(): bool
    {
        return $this->settings->bool('courier_dispute_enabled', true);
    }

    public function windowDays(): int
    {
        return max(1, $this->settings->int('courier_dispute_window_days', 7));
    }

    public function driverChargeAllowed(): bool
    {
        return $this->settings->bool('courier_dispute_charge_driver', false);
    }

    /** The most a refund can be: what the job cost, less anything already credited back for undelivered parcels. */
    public function maxRefund(CourierOrder $order): float
    {
        $paidBack = $order->partial_refund_status === 'paid' ? (float) $order->partial_refund_amount : 0.0;

        return max(0.0, round((float) $order->total_price - $paidBack, 2));
    }

    public function windowEndsAt(CourierOrder $order): ?\Illuminate\Support\Carbon
    {
        // Delivered when its last stop was closed; the job's own updated_at moves with later tips and ratings.
        $last = $order->stops()->max('completed_at');
        $done = $last ? \Illuminate\Support\Carbon::parse($last) : $order->updated_at;

        return $done?->copy()->addDays($this->windowDays());
    }

    public function find(CourierOrder $order): ?CourierDispute
    {
        return CourierDispute::query()->where('courier_order_id', $order->id)->first();
    }

    public function canReport(CourierOrder $order, ?User $user = null): bool
    {
        return $this->enabled()
            && $order->user_id !== null
            && ($user === null || (int) $order->user_id === (int) $user->id)
            && $order->status === CourierOrderStatus::Completed->value
            && ! $order->isReturnJob()
            && $this->maxRefund($order) > 0
            && $this->windowEndsAt($order)?->isFuture() === true
            && $this->find($order) === null;
    }

    /**
     * @param  list<UploadedFile>  $photos
     *
     * @throws CourierException
     */
    public function report(CourierOrder $order, User $user, string $reason, ?string $note, array $photos = []): CourierDispute
    {
        if (! in_array($reason, self::REASONS, true)) {
            throw new CourierException('invalid_dispute_reason', 'Choose what went wrong.');
        }
        $note = $note !== null ? trim($note) : null;
        $note = ($note !== null && $note !== '') ? mb_substr($note, 0, 1000) : null;

        if ($reason === 'other' && $note === null) {
            throw new CourierException('dispute_note_required', 'Tell us what happened.');
        }
        if (in_array($reason, self::PHOTO_REQUIRED, true) && count($photos) === 0) {
            throw new CourierException('dispute_photos_required', 'Add a photo of the damage.');
        }
        if (count($photos) > self::MAX_PHOTOS) {
            throw new CourierException('too_many_photos', 'You can add up to '.self::MAX_PHOTOS.' photos.');
        }
        if ($this->find($order) !== null) {
            throw new CourierException('dispute_exists', 'You have already reported a problem with this parcel.', 409);
        }
        if (! $this->canReport($order, $user)) {
            throw new CourierException('dispute_not_allowed', 'A problem can no longer be reported for this parcel.');
        }

        $paths = [];
        foreach ($photos as $photo) {
            $paths[] = $photo->store('uploads/courier/disputes', 'public');
        }

        try {
            return CourierDispute::query()->create([
                'courier_order_id' => $order->id,
                'user_id' => $user->id,
                'driver_id' => $order->claimed_by_driver_id,
                'reason_code' => $reason,
                'note' => $note,
                'photos' => $paths ?: null,
                'status' => CourierDispute::OPEN,
                'amount_requested_max' => $this->maxRefund($order),
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            throw new CourierException('dispute_exists', 'You have already reported a problem with this parcel.', 409);
        }
    }

    /**
     * Refund the customer's wallet (and optionally charge the driver).
     *
     * @throws CourierException
     */
    public function approve(CourierDispute $dispute, float $amount, bool $chargeDriver, ?string $adminNote, ?int $adminId): CourierDispute
    {
        $amount = round($amount, 2);
        $result = DB::transaction(function () use ($dispute, $amount, $chargeDriver, $adminNote, $adminId) {
            $locked = CourierDispute::query()->whereKey($dispute->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== CourierDispute::OPEN) {
                throw new CourierException('dispute_closed', 'This report has already been decided.', 409);
            }
            $order = CourierOrder::query()->findOrFail($locked->courier_order_id);
            if ($amount <= 0 || $amount > $this->maxRefund($order)) {
                throw new CourierException('invalid_refund_amount', 'The refund must be more than zero and no more than '.number_format($this->maxRefund($order), 2).'.');
            }
            if ($chargeDriver && ! $this->driverChargeAllowed()) {
                throw new CourierException('driver_charge_disabled', 'Charging drivers for refunds is switched off.');
            }
            if ($chargeDriver && ! $locked->driver_id) {
                throw new CourierException('no_driver_to_charge', 'This job had no driver to charge.');
            }

            $this->creditCustomer($locked, $amount);
            $charged = $chargeDriver ? $this->debitDriver($locked, $amount) : false;

            $locked->forceFill([
                'status' => CourierDispute::APPROVED,
                'resolution_amount' => $amount,
                'driver_charged' => $charged,
                'admin_note' => $adminNote !== null ? mb_substr(trim($adminNote), 0, 500) ?: null : null,
                'resolved_by' => $adminId,
                'resolved_at' => now(),
            ])->save();

            $this->notifications->notify($order, Copy::DISPUTE_APPROVED, null, ['{fee}' => $this->notifications->money($amount, $order->zone_id)]);

            return $locked;
        });

        return $result;
    }

    /** @throws CourierException */
    public function reject(CourierDispute $dispute, string $adminNote, ?int $adminId): CourierDispute
    {
        $adminNote = trim($adminNote);
        if ($adminNote === '') {
            throw new CourierException('admin_note_required', 'Say why the report is declined; the customer sees it.');
        }

        return DB::transaction(function () use ($dispute, $adminNote, $adminId) {
            $locked = CourierDispute::query()->whereKey($dispute->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== CourierDispute::OPEN) {
                throw new CourierException('dispute_closed', 'This report has already been decided.', 409);
            }
            $locked->forceFill([
                'status' => CourierDispute::REJECTED,
                'admin_note' => mb_substr($adminNote, 0, 500),
                'resolved_by' => $adminId,
                'resolved_at' => now(),
            ])->save();

            $order = CourierOrder::query()->findOrFail($locked->courier_order_id);
            $this->notifications->notify($order, Copy::DISPUTE_REJECTED);

            return $locked;
        });
    }

    private function creditCustomer(CourierDispute $dispute, float $amount): void
    {
        $exists = UserWalletHistory::query()
            ->where('user_id', $dispute->user_id)
            ->where('transaction_id', $dispute->courier_order_id)
            ->where('remarks', WalletRemarks::COURIER_DISPUTE_REFUND)
            ->exists();
        if ($exists) {
            return;
        }

        $wallet = UserWallet::query()->firstOrCreate(['user_id' => $dispute->user_id]);
        $wallet->amount_balance = round((float) $wallet->amount_balance + $amount, 2);
        $wallet->amount_added = round((float) $wallet->amount_added + $amount, 2);
        $wallet->save();

        UserWalletHistory::query()->create([
            'user_id' => $dispute->user_id,
            'amount' => $amount,
            'transaction_id' => $dispute->courier_order_id,
            'remarks' => WalletRemarks::COURIER_DISPUTE_REFUND,
            'is_credit' => true,
        ]);
    }

    /** @return bool whether the driver was charged */
    private function debitDriver(CourierDispute $dispute, float $amount): bool
    {
        $driver = Driver::query()->find($dispute->driver_id);
        if (! $driver) {
            return false;
        }
        $wallet = $driver->driverWallet ?: $driver->driverWallet()->create(['amount_added' => 0, 'amount_balance' => 0, 'amount_spent' => 0]);

        $wallet->amount_balance = round((float) $wallet->amount_balance - $amount, 2);
        $wallet->amount_spent = round((float) $wallet->amount_spent + $amount, 2);
        $wallet->save();

        $driver->driverWalletHistory()->create([
            'amount' => $amount,
            'transaction_id' => $dispute->courier_order_id,
            'remarks' => WalletRemarks::COURIER_DISPUTE_DEBIT,
            'request_id' => null,
            'is_credit' => false,
        ]);

        return true;
    }
}
