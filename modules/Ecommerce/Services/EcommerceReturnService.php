<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Ecommerce\Enums\EcommerceReturnStatus as Status;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceOrderEvent;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceReturnItem;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Models\EcommerceSubOrderItem;

/**
 * @group Ecommerce-Service-Return
 *
 * Customer returns of delivered goods and the money that follows.
 *
 *   - Window: each line's snapshot `return_window_days` counted from `delivered_at`; 0 / non-returnable = no return.
 *   - Fault by reason: defective / damaged / wrong item / not as described = the seller's (needs photos, approved at
 *     once); changed mind = the customer's (seller has `ecommerce_return_decision_hours`, silence = approved).
 *   - Refund = returned lines + their tax, plus handling and (for seller/platform fault) forward shipping once the
 *     whole share is returned, minus the return courier charge when the customer is at fault. Always to the wallet.
 *   - Seller: debited the lines net of commission (+ handling), and for seller fault the return courier cost and the
 *     shipping refunded. The refund is released when the seller accepts the parcel, or automatically after
 *     `ecommerce_return_auto_release_days`; a problem report goes to an admin.
 *
 * Lock order is return row, then sub-order row, then order row. Every transition is a state-guarded update under
 * the return's row lock, so two taps, a seller and a sweep, or a seller and an admin can never both refund.
 */
class EcommerceReturnService
{
    public function __construct(
        private readonly EcommerceInventoryService $inventory,
        private readonly EcommerceRefundService $refunds,
        private readonly EcommerceSellerLedgerService $ledger,
        private readonly EcommerceCustomerRiskService $risk,
    ) {
    }

    // ------------------------------------------------------------------ settings

    public static function decisionHours(): int
    {
        return max((int) (get_settings('ecommerce_return_decision_hours') ?? 48), 1);
    }

    public static function autoReleaseDays(): int
    {
        return max((int) (get_settings('ecommerce_return_auto_release_days') ?? 3), 0);
    }

    public static function appealDays(): int
    {
        return max((int) (get_settings('ecommerce_return_appeal_days') ?? 3), 0);
    }

    public static function faultFor(string $reason): string
    {
        return match (true) {
            in_array($reason, EcommerceReturnRequest::SELLER_FAULT_REASONS, true) => 'seller',
            in_array($reason, EcommerceReturnRequest::CUSTOMER_FAULT_REASONS, true) => 'customer',
            default => throw new EcommerceOrderException('invalid_reason', 'Choose a reason for the return.', 422),
        };
    }

    // ------------------------------------------------------------------- delivery

    /**
     * A share has just been delivered (called inside the courier sync with the share locked): the return window
     * starts and the seller is credited (available after the payout hold). Idempotent.
     */
    public function onDelivered(EcommerceSubOrder $sub): void
    {
        if (! $sub->delivered_at) {
            return;
        }
        if (! $sub->return_deadline_at) {
            $days = (int) $sub->items()->where('is_returnable', true)->max('return_window_days');
            $sub->return_deadline_at = $sub->delivered_at->copy()->addDays($days);
            $sub->save();
        }
        $this->ledger->recordSale($sub);
        $this->markCashPaid($sub->ecommerce_order_id);
    }

    /** A cash order is paid once the driver has handed over the goods for every share that is still alive. */
    private function markCashPaid(string $orderId): void
    {
        $order = EcommerceOrder::query()->whereKey($orderId)->first();
        if (! $order || $order->payment_method !== 'cod' || $order->is_paid) {
            return;
        }
        $open = EcommerceSubOrder::query()->where('ecommerce_order_id', $orderId)
            ->whereNotIn('status', [EcommerceSubOrderStatus::Delivered->value, EcommerceSubOrderStatus::SellerRejected->value, EcommerceSubOrderStatus::Cancelled->value, EcommerceSubOrderStatus::Expired->value, EcommerceSubOrderStatus::DeliveryFailed->value, EcommerceSubOrderStatus::ReturningToSeller->value, EcommerceSubOrderStatus::ReturnedToSeller->value])->exists();
        if (! $open) {
            $order->update(['is_paid' => true, 'paid_at' => now()]);
        }
    }

    // ------------------------------------------------------------------- eligibility + quote

    /**
     * What can still be returned from a share: per line the quantity left and whether the window is open.
     *
     * @return array<int, array{item_id: int, returnable: bool, remaining: int, deadline: ?string, reason: ?string}>
     */
    public function eligibility(EcommerceSubOrder $sub): array
    {
        $claimed = $this->claimedQuantities($sub->id);
        $out = [];
        foreach ($sub->items()->get() as $item) {
            $remaining = max($item->quantity - ($claimed[$item->id] ?? 0), 0);
            $deadline = $sub->delivered_at && $item->is_returnable && $item->return_window_days > 0
                ? $sub->delivered_at->copy()->addDays($item->return_window_days) : null;
            $why = match (true) {
                $sub->status !== EcommerceSubOrderStatus::Delivered => 'not_delivered',
                ! $item->is_returnable || $item->return_window_days <= 0 => 'not_returnable',
                $deadline === null || now()->greaterThan($deadline) => 'window_closed',
                $remaining <= 0 => 'already_returned',
                default => null,
            };
            $out[] = ['item_id' => $item->id, 'returnable' => $why === null, 'remaining' => $remaining, 'deadline' => $deadline?->toIso8601String(), 'reason' => $why];
        }

        return $out;
    }

    /**
     * Validate a request and compute the refund breakdown without saving anything.
     *
     * @param  array<int, array{item_id: int, quantity: int}>  $lines
     * @return array<string, mixed>
     */
    public function quote(EcommerceSubOrder $sub, array $lines, string $reason): array
    {
        $fault = self::faultFor($reason);
        if ($sub->status !== EcommerceSubOrderStatus::Delivered) {
            throw new EcommerceOrderException('not_delivered', 'Only delivered orders can be returned.', 409);
        }
        if ($lines === []) {
            throw new EcommerceOrderException('no_items', 'Choose the items you want to return.', 422);
        }

        $items = $sub->items()->get()->keyBy('id');
        $claimed = $this->claimedQuantities($sub->id);
        $claimedTax = $this->claimedTotals($sub->id, 'tax_amount');
        $claimedCommission = $this->claimedTotals($sub->id, 'commission_reversed');
        $claimedDiscount = $this->claimedTotals($sub->id, 'discount_amount');

        $want = [];
        foreach ($lines as $line) {
            $id = (int) ($line['item_id'] ?? 0);
            $qty = (int) ($line['quantity'] ?? 0);
            if (! $items->has($id) || $qty < 1) {
                throw new EcommerceOrderException('invalid_item', 'One of the items is not part of this order.', 422);
            }
            $want[$id] = ($want[$id] ?? 0) + $qty;
        }

        $rows = [];
        $itemsRefund = $taxRefund = $commission = 0.0;
        foreach ($want as $id => $qty) {
            /** @var EcommerceSubOrderItem $item */
            $item = $items[$id];
            $name = $item->product_name.($item->variant_label ? ' ('.$item->variant_label.')' : '');
            if (! $item->is_returnable || $item->return_window_days <= 0) {
                throw new EcommerceOrderException('not_returnable', "{$name} cannot be returned.", 422);
            }
            if (! $sub->delivered_at || now()->greaterThan($sub->delivered_at->copy()->addDays($item->return_window_days))) {
                throw new EcommerceOrderException('window_closed', "The return period for {$name} has ended.", 422);
            }
            $left = $item->quantity - ($claimed[$id] ?? 0);
            if ($qty > $left) {
                throw new EcommerceOrderException('too_many', $left > 0 ? "Only {$left} of {$name} can still be returned." : "{$name} has already been returned.", 422);
            }

            // The last unit takes whatever rounding is left, so the parts always add up to the whole.
            $full = ($claimed[$id] ?? 0) + $qty === $item->quantity;
            $lineCommissionTotal = round($item->unit_price * $item->quantity * $item->commission_percent / 100, 2);
            $amount = round($item->unit_price * $qty, 2);
            $tax = $full ? round($item->tax_amount - ($claimedTax[$id] ?? 0), 2) : round($item->tax_amount * $qty / $item->quantity, 2);
            $comm = $full ? round($lineCommissionTotal - ($claimedCommission[$id] ?? 0), 2) : round($lineCommissionTotal * $qty / $item->quantity, 2);

            // A promo discount was spread over the line when it was bought; the customer gets back what they paid for the units.
            $disc = $full ? round((float) $item->discount_amount - ($claimedDiscount[$id] ?? 0), 2) : round((float) $item->discount_amount * $qty / $item->quantity, 2);
            $disc = min(max($disc, 0.0), $amount);

            $rows[] = ['item_id' => $id, 'quantity' => $qty, 'line_amount' => $amount, 'discount_amount' => $disc, 'tax_amount' => max($tax, 0), 'commission_reversed' => max($comm, 0)];
            $itemsRefund += round($amount - $disc, 2);
            $taxRefund += max($tax, 0);
            $commission += max($comm, 0);
        }

        $whole = $items->every(fn (EcommerceSubOrderItem $i) => ($claimed[$i->id] ?? 0) + ($want[$i->id] ?? 0) >= $i->quantity);
        $handling = $whole ? round((float) $sub->handling_fee, 2) : 0.0;
        $shipping = $whole && $fault !== 'customer' ? round((float) $sub->shipping_fee, 2) : 0.0;
        $cost = round((float) ($sub->courier_total_price ?? 0), 2);
        $charge = $fault === 'customer' ? round(min($cost, $itemsRefund + $taxRefund + $handling), 2) : 0.0;
        $refund = round($itemsRefund + $taxRefund + $handling + $shipping - $charge, 2);

        return [
            'fault' => $fault,
            'lines' => $rows,
            'items_refund' => round($itemsRefund, 2),
            'tax_refund' => round($taxRefund, 2),
            'handling_refund' => $handling,
            'shipping_refund' => $shipping,
            'return_shipping_charge' => $charge,
            'refund_amount' => $refund,
            'commission_reversed' => round($commission, 2),
            'seller_debit' => round($itemsRefund + $handling - $commission, 2),
            'seller_shipping_debit' => $fault === 'seller' ? round($cost + $shipping, 2) : 0.0,
            'return_shipping_cost' => $cost,
            'whole_share' => $whole,
            // A change of mind from a customer who returns a lot goes to support, not to the seller.
            'support_review' => $fault === 'customer' && $this->risk->returnRisk((int) $sub->order()->value('user_id'))['flagged'],
        ];
    }

    // ------------------------------------------------------------------- customer actions

    /**
     * @param  array<int, array{item_id: int, quantity: int}>  $lines
     * @param  array<int, string>  $photos  stored file names / URLs
     * @return array{return: EcommerceReturnRequest, replayed: bool}
     */
    public function request(User $user, int $subOrderId, array $lines, string $reason, ?string $note, array $photos, ?string $clientToken = null): array
    {
        self::faultFor($reason);

        $result = DB::transaction(function () use ($user, $subOrderId, $lines, $reason, $note, $photos, $clientToken) {
            $sub = EcommerceSubOrder::query()->whereKey($subOrderId)->lockForUpdate()->first();
            $order = $sub ? EcommerceOrder::query()->find($sub->ecommerce_order_id) : null;
            if (! $sub || ! $order || $order->user_id !== $user->id) {
                throw new EcommerceOrderException('not_found', 'Order not found.', 404);
            }

            if ($clientToken && ($existing = EcommerceReturnRequest::query()->where('user_id', $user->id)->where('client_token', $clientToken)->first())) {
                return ['return' => $existing, 'replayed' => true];
            }
            if (EcommerceReturnRequest::query()->where('ecommerce_sub_order_id', $sub->id)->get()->contains(fn ($r) => $r->status->isOpen())) {
                throw new EcommerceOrderException('return_open', 'There is already a return in progress for this order.', 409);
            }

            if ($this->risk->openReturns($user->id) >= (int) EcommerceCustomerRiskService::setting('ecommerce_max_open_returns', 5)) {
                throw new EcommerceOrderException('too_many_open_returns', 'You have several returns in progress. Please wait for them to finish before starting another.', 409);
            }
            $plan = $this->quote($sub, $lines, $reason);
            $photos = array_values(array_filter(array_map('strval', $photos)));
            if ($plan['fault'] === 'seller' && $photos === []) {
                throw new EcommerceOrderException('photos_required', 'Add a photo that shows the problem.', 422);
            }

            $auto = $plan['fault'] === 'seller';
            $review = (bool) $plan['support_review'];
            $return = EcommerceReturnRequest::query()->create([
                'return_no' => 'RT'.now()->format('ymd').strtoupper(Str::random(6)),
                'ecommerce_order_id' => $order->id,
                'ecommerce_sub_order_id' => $sub->id,
                'ecommerce_store_id' => $sub->ecommerce_store_id,
                'user_id' => $user->id,
                'client_token' => $clientToken,
                'status' => $review ? Status::Disputed : ($auto ? Status::Approved : Status::Requested),
                'reason_code' => $reason,
                'reason_note' => $note ? mb_substr($note, 0, 1000) : null,
                'photos' => $photos ?: null,
                'fault' => $plan['fault'],
                'decide_by' => ($auto || $review) ? null : now()->addHours(self::decisionHours()),
                'dispute_by' => $review ? 'system' : null,
                'dispute_note' => $review ? 'This customer returns often: support reviews change-of-mind returns before the seller is asked.' : null,
                'approved_at' => $auto ? now() : null,
                'approved_by' => $auto ? 'auto' : null,
                'pickup_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
                'receive_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            ] + $this->moneyColumns($plan));
            foreach ($plan['lines'] as $l) {
                EcommerceReturnItem::query()->create([
                    'ecommerce_return_request_id' => $return->id,
                    'ecommerce_sub_order_item_id' => $l['item_id'],
                    'quantity' => $l['quantity'],
                    'line_amount' => $l['line_amount'],
                    'discount_amount' => $l['discount_amount'] ?? 0,
                    'tax_amount' => $l['tax_amount'],
                    'commission_reversed' => $l['commission_reversed'],
                ]);
            }
            $this->event($return, 'return_requested', 'customer', $reason);
            if ($auto) {
                $this->event($return, 'return_approved', 'system', 'Approved automatically');
            }
            if ($review) {
                $this->event($return, 'return_disputed', 'system', 'Held for support review (return rate)');
            }

            $id = $return->id;
            DB::afterCommit(function () use ($id, $auto, $review) {
                $this->announce($id, $review ? 'disputed' : ($auto ? 'approved' : 'requested'));
                if ($auto) {
                    $this->startPickup($id);
                }
            });

            return ['return' => $return->fresh('items'), 'replayed' => false];
        });

        return $result;
    }

    /** The customer withdraws before the parcel leaves them. */
    public function cancel(User $user, int $returnId): EcommerceReturnRequest
    {
        $done = $this->transition($returnId, function (EcommerceReturnRequest $r) use ($user) {
            if ($r->user_id !== $user->id) {
                throw new EcommerceOrderException('not_found', 'Return not found.', 404);
            }
            $this->requireStatus($r, [Status::Requested, Status::Approved, Status::PickupScheduled], 'This return can no longer be cancelled.');
            $r->update(['status' => Status::Cancelled, 'closed_at' => now()]);
            $this->event($r, 'return_cancelled', 'customer');

            return 'cancelled';
        });
        $this->withdrawPickup($done);

        return $done;
    }

    /** The customer asks an admin to look again at a rejection, inside the appeal window. */
    public function appeal(User $user, int $returnId, ?string $note): EcommerceReturnRequest
    {
        return $this->transition($returnId, function (EcommerceReturnRequest $r) use ($user, $note) {
            if ($r->user_id !== $user->id) {
                throw new EcommerceOrderException('not_found', 'Return not found.', 404);
            }
            $this->requireStatus($r, [Status::Rejected], 'Only a rejected return can be appealed.');
            if (! $r->rejected_at || now()->greaterThan($r->rejected_at->copy()->addDays(self::appealDays()))) {
                throw new EcommerceOrderException('appeal_closed', 'The time to appeal has passed.', 409);
            }
            $this->requireNoOtherOpen($r);
            $r->update(['status' => Status::Disputed, 'dispute_by' => 'customer', 'dispute_note' => $note ? mb_substr($note, 0, 1000) : null]);
            $this->event($r, 'return_disputed', 'customer', $note);

            return 'disputed';
        });
    }

    // ------------------------------------------------------------------- seller actions

    public function sellerApprove(int $returnId, int $storeId): EcommerceReturnRequest
    {
        $done = $this->transition($returnId, function (EcommerceReturnRequest $r) use ($storeId) {
            $this->requireStore($r, $storeId);
            $this->requireStatus($r, [Status::Requested], 'This return was already answered.');
            $r->update(['status' => Status::Approved, 'approved_at' => now(), 'approved_by' => 'seller', 'decide_by' => null]);
            $this->event($r, 'return_approved', 'seller');

            return 'approved';
        });
        $this->startPickup($done->id);

        return $done;
    }

    public function sellerReject(int $returnId, int $storeId, string $reason): EcommerceReturnRequest
    {
        return $this->transition($returnId, function (EcommerceReturnRequest $r) use ($storeId, $reason) {
            $this->requireStore($r, $storeId);
            $this->requireStatus($r, [Status::Requested], 'This return was already answered.');
            if ($r->fault === 'seller') {
                // A defect claim with photos is not the seller's to refuse: they can dispute the parcel once it arrives.
                throw new EcommerceOrderException('cannot_reject', 'This return was approved automatically; inspect the parcel when it arrives.', 409);
            }
            $r->update(['status' => Status::Rejected, 'rejected_at' => now(), 'reject_reason' => mb_substr($reason, 0, 255), 'decide_by' => null, 'closed_at' => now()]);
            $this->event($r, 'return_rejected', 'seller', $reason);

            return 'rejected';
        });
    }

    /** The parcel reached the seller and is as expected: pay the customer. */
    public function sellerAccept(int $returnId, int $storeId, bool $resellable): EcommerceReturnRequest
    {
        return $this->transition($returnId, function (EcommerceReturnRequest $r) use ($storeId, $resellable) {
            $this->requireStore($r, $storeId);
            $this->requireStatus($r, [Status::Received], 'The parcel has not been received yet.');
            $this->pay($r, $resellable, 'seller');

            return 'refunded';
        });
    }

    public function sellerReportProblem(int $returnId, int $storeId, string $note): EcommerceReturnRequest
    {
        return $this->transition($returnId, function (EcommerceReturnRequest $r) use ($storeId, $note) {
            $this->requireStore($r, $storeId);
            $this->requireStatus($r, [Status::Received], 'The parcel has not been received yet.');
            $r->update(['status' => Status::Disputed, 'dispute_by' => 'seller', 'dispute_note' => mb_substr($note, 0, 1000), 'auto_release_at' => null]);
            $this->event($r, 'return_disputed', 'seller', $note);

            return 'disputed';
        });
    }

    // ------------------------------------------------------------------- admin

    /**
     * @param  string  $decision  approve | reject | refund_without_return
     * @param  string|null  $fault  customer | seller | platform: who pays for the return (re-prices it)
     */
    public function adminDecide(int $returnId, int $adminId, string $decision, ?string $fault, ?string $note, ?bool $resellable = null): EcommerceReturnRequest
    {
        if (! in_array($decision, ['approve', 'reject', 'refund_without_return'], true) || ($fault !== null && ! in_array($fault, ['customer', 'seller', 'platform'], true))) {
            throw new EcommerceOrderException('invalid_decision', 'Choose approve, reject or refund without return.', 422);
        }

        $startPickup = false;
        $done = $this->transition($returnId, function (EcommerceReturnRequest $r) use ($adminId, $decision, $fault, $note, $resellable, &$startPickup) {
            $this->requireStatus($r, [Status::Requested, Status::Rejected, Status::Disputed], 'This return is not waiting for a decision.');
            $r->admin_note = $note ? mb_substr($note, 0, 1000) : null;
            $r->decided_by_admin = $adminId;
            if ($fault !== null && $fault !== $r->fault) {
                $this->reprice($r, $fault);
            }

            if ($decision !== 'reject' && $r->status === Status::Rejected) {
                $this->requireNoOtherOpen($r);
            }
            if ($decision === 'reject') {
                $r->update(['status' => Status::AdminRejected, 'closed_at' => now(), 'auto_release_at' => null]);
                $this->event($r, 'return_admin_rejected', 'admin', $note);

                return 'admin_rejected';
            }
            if ($decision === 'refund_without_return' || $r->received_at) {
                $this->pay($r, $decision === 'refund_without_return' ? false : $resellable, 'admin');

                return 'refunded';
            }
            $r->update(['status' => Status::Approved, 'approved_at' => now(), 'approved_by' => 'admin', 'decide_by' => null, 'dispute_by' => null, 'rejected_at' => null, 'closed_at' => null]);
            $this->event($r, 'return_approved', 'admin', $note);
            $startPickup = true;

            return 'approved';
        });
        if ($startPickup) {
            $this->startPickup($done->id);
        }

        return $done;
    }

    // ------------------------------------------------------------------- courier mirror (called by the sync)

    public function markPickupScheduled(int $returnId, ?string $driverName): ?EcommerceReturnRequest
    {
        return $this->softTransition($returnId, [Status::Approved, Status::PickupScheduled], function (EcommerceReturnRequest $r) use ($driverName) {
            $changed = $r->status !== Status::PickupScheduled || ($driverName && $r->driver_name !== $driverName);
            $r->fill(['status' => Status::PickupScheduled, 'driver_name' => $driverName ?: $r->driver_name, 'pickup_unavailable_at' => null]);
            if ($changed) {
                $this->event($r, 'return_pickup_scheduled', 'system', $driverName);
            }

            return $changed ? 'pickup_scheduled' : null;
        });
    }

    /** Nobody took the pickup job: the customer may wait, withdraw, or an admin offers it again. */
    public function markPickupUnavailable(int $returnId): ?EcommerceReturnRequest
    {
        return $this->softTransition($returnId, [Status::Approved, Status::PickupScheduled], function (EcommerceReturnRequest $r) {
            if ($r->pickup_unavailable_at) {
                return null;
            }
            $r->fill(['status' => Status::Approved, 'pickup_unavailable_at' => now(), 'driver_name' => null]);
            $this->event($r, 'return_pickup_unavailable', 'system');

            return 'pickup_unavailable';
        });
    }

    /** The customer was not there for the pickup: the return ends without a refund (they may ask again). */
    public function markLapsed(int $returnId, ?string $code): ?EcommerceReturnRequest
    {
        return $this->softTransition($returnId, [Status::Approved, Status::PickupScheduled], function (EcommerceReturnRequest $r) use ($code) {
            $r->update(['status' => Status::Lapsed, 'closed_at' => now(), 'auto_release_at' => null]);
            $this->event($r, 'return_lapsed', 'courier', $code);

            return 'lapsed';
        });
    }

    /** The parcel left the customer but could not be handed to the seller: only an admin can settle it. */
    public function markCourierProblem(int $returnId, ?string $code): ?EcommerceReturnRequest
    {
        return $this->softTransition($returnId, [Status::PickupScheduled, Status::PickedUp], function (EcommerceReturnRequest $r) use ($code) {
            $r->update(['status' => Status::Disputed, 'dispute_by' => 'system', 'dispute_note' => 'The courier could not hand the parcel to the seller'.($code ? " ({$code})" : '').'.']);
            $this->event($r, 'return_disputed', 'courier', $code);

            return 'disputed';
        });
    }

    public function markPickedUp(int $returnId): ?EcommerceReturnRequest
    {
        return $this->softTransition($returnId, [Status::Approved, Status::PickupScheduled], function (EcommerceReturnRequest $r) {
            $r->update(['status' => Status::PickedUp, 'picked_up_at' => $r->picked_up_at ?? now(), 'pickup_unavailable_at' => null]);
            $this->event($r, 'return_picked_up', 'system');

            return 'picked_up';
        });
    }

    public function markReceived(int $returnId): ?EcommerceReturnRequest
    {
        return $this->softTransition($returnId, [Status::Approved, Status::PickupScheduled, Status::PickedUp], function (EcommerceReturnRequest $r) {
            $r->update([
                'status' => Status::Received,
                'picked_up_at' => $r->picked_up_at ?? now(),
                'received_at' => now(),
                'auto_release_at' => now()->addDays(self::autoReleaseDays()),
            ]);
            $this->event($r, 'return_received', 'system');

            return 'received';
        });
    }

    // ------------------------------------------------------------------- scheduled work

    /**
     * Silence is an answer: a change-of-mind request the seller never answered is approved, and a parcel the seller
     * never inspected is paid for. Returns how many returns moved.
     */
    public function processDue(): int
    {
        $moved = 0;
        EcommerceReturnRequest::query()->where('status', Status::Requested->value)->whereNotNull('decide_by')->where('decide_by', '<=', now())
            ->orderBy('id')->limit(200)->pluck('id')->each(function ($id) use (&$moved) {
                $done = $this->softTransition((int) $id, [Status::Requested], function (EcommerceReturnRequest $r) {
                    if (! $r->decide_by || $r->decide_by->isFuture()) {
                        return null;
                    }
                    $r->update(['status' => Status::Approved, 'approved_at' => now(), 'approved_by' => 'auto', 'decide_by' => null]);
                    $this->event($r, 'return_approved', 'system', 'The seller did not answer in time');

                    return 'approved';
                });
                if ($done?->status === Status::Approved) {
                    $this->startPickup((int) $id);
                    $moved++;
                }
            });

        EcommerceReturnRequest::query()->where('status', Status::Received->value)->whereNotNull('auto_release_at')->where('auto_release_at', '<=', now())
            ->orderBy('id')->limit(200)->pluck('id')->each(function ($id) use (&$moved) {
                $done = $this->softTransition((int) $id, [Status::Received], function (EcommerceReturnRequest $r) {
                    if (! $r->auto_release_at || $r->auto_release_at->isFuture()) {
                        return null;
                    }
                    $this->pay($r, false, 'system');

                    return 'refunded';
                });
                if ($done?->status === Status::Refunded) {
                    $moved++;
                }
            });

        return $moved;
    }

    // ------------------------------------------------------------------- money

    /**
     * Pay the customer, debit the seller, put resellable stock back. Runs inside [transition] with the return
     * locked; the sub-order and order rows are locked here, in that order.
     */
    private function pay(EcommerceReturnRequest $r, ?bool $resellable, string $actor): void
    {
        $sub = EcommerceSubOrder::query()->whereKey($r->ecommerce_sub_order_id)->lockForUpdate()->firstOrFail();
        $order = EcommerceOrder::query()->whereKey($r->ecommerce_order_id)->lockForUpdate()->firstOrFail();

        $paid = $this->refunds->refundReturn($order, $sub, (float) $r->refund_amount);
        $this->ledger->recordReturn($r);

        if ($resellable) {
            $quantities = [];
            foreach ($r->items()->get() as $line) {
                $variantId = EcommerceSubOrderItem::query()->whereKey($line->ecommerce_sub_order_item_id)->value('ecommerce_product_variant_id');
                if ($variantId) {
                    $quantities[$variantId] = ($quantities[$variantId] ?? 0) + $line->quantity;
                }
            }
            $existing = EcommerceProductVariant::withTrashed()->whereIn('id', array_keys($quantities))->pluck('id')->all();
            $quantities = array_intersect_key($quantities, array_flip($existing));
            if ($quantities !== []) {
                $this->inventory->restock($quantities);
            }
        }

        $r->update(['status' => Status::Refunded, 'refunded_at' => now(), 'closed_at' => now(), 'resellable' => $resellable, 'auto_release_at' => null]);
        $this->event($r, 'return_refunded', $actor, null, ['refunded' => $paid, 'resellable' => $resellable]);
    }

    /** An admin changed who is at fault: the breakdown is worked out again for the same lines. */
    private function reprice(EcommerceReturnRequest $r, string $fault): void
    {
        $sub = EcommerceSubOrder::query()->findOrFail($r->ecommerce_sub_order_id);
        $whole = $this->wholeShareAfter($sub, $r);
        $handling = (float) $r->handling_refund;
        $shipping = $whole && $fault !== 'customer' ? round((float) $sub->shipping_fee, 2) : 0.0;
        $cost = (float) $r->return_shipping_cost;
        $gross = (float) $r->items_refund + (float) $r->tax_refund + $handling;
        $charge = $fault === 'customer' ? round(min($cost, $gross), 2) : 0.0;

        $r->fill([
            'fault' => $fault,
            'shipping_refund' => $shipping,
            'return_shipping_charge' => $charge,
            'refund_amount' => round($gross + $shipping - $charge, 2),
            'seller_shipping_debit' => $fault === 'seller' ? round($cost + $shipping, 2) : 0.0,
        ]);
    }

    private function wholeShareAfter(EcommerceSubOrder $sub, EcommerceReturnRequest $r): bool
    {
        $claimed = $this->claimedQuantities($sub->id);   // includes this return while it is open
        $own = $r->items()->pluck('quantity', 'ecommerce_sub_order_item_id');

        return $sub->items()->get()->every(fn ($i) => ($claimed[$i->id] ?? $own[$i->id] ?? 0) >= $i->quantity);
    }

    // ------------------------------------------------------------------- internals

    /** @param  array<string, mixed>  $plan */
    private function moneyColumns(array $plan): array
    {
        return array_intersect_key($plan, array_flip([
            'items_refund', 'tax_refund', 'handling_refund', 'shipping_refund', 'return_shipping_charge', 'refund_amount',
            'commission_reversed', 'seller_debit', 'seller_shipping_debit', 'return_shipping_cost',
        ]));
    }

    /** @return array<int, int> item id => units in returns that still count (open or refunded) */
    private function claimedQuantities(int $subOrderId): array
    {
        return $this->claimedTotals($subOrderId, 'quantity', true);
    }

    /** @return array<int, float|int> */
    private function claimedTotals(int $subOrderId, string $column, bool $int = false): array
    {
        $live = array_map(fn (Status $s) => $s->value, array_filter(Status::cases(), fn ($s) => $s->claimsQuantity()));
        $rows = EcommerceReturnItem::query()
            ->join('ecommerce_return_requests', 'ecommerce_return_requests.id', '=', 'ecommerce_return_items.ecommerce_return_request_id')
            ->where('ecommerce_return_requests.ecommerce_sub_order_id', $subOrderId)
            ->whereIn('ecommerce_return_requests.status', $live)
            ->selectRaw('ecommerce_return_items.ecommerce_sub_order_item_id as item_id, SUM(ecommerce_return_items.'.$column.') as total')
            ->groupBy('ecommerce_return_items.ecommerce_sub_order_item_id')
            ->pluck('total', 'item_id');

        return $rows->map(fn ($v) => $int ? (int) $v : (float) $v)->all();
    }

    /** A rejected return's units were free to claim again: reopening it is only possible while nobody else took them. */
    private function requireNoOtherOpen(EcommerceReturnRequest $r): void
    {
        $others = EcommerceReturnRequest::query()->where('ecommerce_sub_order_id', $r->ecommerce_sub_order_id)->where('id', '!=', $r->id)->get();
        if ($others->contains(fn ($o) => $o->status->claimsQuantity())) {
            throw new EcommerceOrderException('return_open', 'Another return already covers these items.', 409);
        }
    }

    private function requireStore(EcommerceReturnRequest $r, int $storeId): void
    {
        if ($r->ecommerce_store_id !== $storeId) {
            throw new EcommerceOrderException('not_found', 'Return not found.', 404);
        }
    }

    /** @param  array<int, Status>  $allowed */
    private function requireStatus(EcommerceReturnRequest $r, array $allowed, string $message): void
    {
        if (! in_array($r->status, $allowed, true)) {
            throw new EcommerceOrderException('invalid_state', $message, 409);
        }
    }

    /**
     * Lock the return, run [$action] (which changes it and returns the notification kind), save, announce after
     * commit. Refusals are thrown as EcommerceOrderException.
     */
    private function transition(int $returnId, callable $action): EcommerceReturnRequest
    {
        $kind = null;
        $done = DB::transaction(function () use ($returnId, $action, &$kind) {
            $r = EcommerceReturnRequest::query()->whereKey($returnId)->lockForUpdate()->first();
            if (! $r) {
                throw new EcommerceOrderException('not_found', 'Return not found.', 404);
            }
            $kind = $action($r);
            if ($r->isDirty()) {
                $r->save();
            }
            $id = $r->id;
            if ($kind) {
                DB::afterCommit(fn () => $this->announce($id, $kind));
            }

            return $r->fresh(['items']);
        });

        return $done;
    }

    /** Like [transition] but a return that already moved on is simply skipped (sweeps and courier callbacks). */
    private function softTransition(int $returnId, array $from, callable $action): ?EcommerceReturnRequest
    {
        return DB::transaction(function () use ($returnId, $from, $action) {
            $r = EcommerceReturnRequest::query()->whereKey($returnId)->lockForUpdate()->first();
            if (! $r || ! in_array($r->status, $from, true)) {
                return $r;
            }
            $kind = $action($r);
            if ($r->isDirty()) {
                $r->save();
            }
            if ($kind) {
                $id = $r->id;
                DB::afterCommit(fn () => $this->announce($id, $kind));
            }

            return $r->fresh(['items']);
        });
    }

    private function event(EcommerceReturnRequest $r, string $type, string $actor, ?string $note = null, array $meta = []): void
    {
        EcommerceOrderEvent::query()->create([
            'ecommerce_order_id' => $r->ecommerce_order_id,
            'ecommerce_sub_order_id' => $r->ecommerce_sub_order_id,
            'type' => $type,
            'actor' => $actor,
            'note' => $note ? mb_substr($note, 0, 255) : null,
            'meta' => ($meta + ['return_id' => $r->id]) ?: null,
        ]);
    }

    /** Tell the people involved (push + feeds). Never fails the money path. */
    protected function announce(int $returnId, string $kind): void
    {
        try {
            $return = EcommerceReturnRequest::query()->find($returnId);
            if ($return) {
                app(EcommerceOrderNotifier::class)->handleReturn($return, $kind);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Ecommerce return notification failed', ['return_id' => $returnId, 'kind' => $kind, 'message' => $e->getMessage()]);
        }
    }

    /** Create the customer-pickup courier job (a no-op while Courier is switched off or already linked). */
    protected function startPickup(int $returnId): void
    {
        app(EcommerceReturnCourierService::class)->handoff($returnId);
    }

    /** Withdraw an unclaimed pickup job after the customer cancels. */
    protected function withdrawPickup(EcommerceReturnRequest $r): void
    {
        if ($r->courier_order_id) {
            app(EcommerceReturnCourierService::class)->cancelOpenJob($r);
        }
    }
}
