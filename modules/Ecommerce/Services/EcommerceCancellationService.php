<?php

namespace Modules\Ecommerce\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Admin\Driver;
use Illuminate\Support\Facades\Log;
use Modules\Courier\Models\CourierOrder;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Models\EcommerceCancellationFeeRule;
use Modules\Ecommerce\Models\EcommerceCancellationPolicy;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Models\EcommerceSubOrderCancellation;
use Throwable;

/**
 * What it costs a customer to cancel a seller share, by how far the share has got (the same policy shape as the Food
 * and Grocery modules: a free window, then a fee by stage, a delivery-charge refund share per stage, and a payment to
 * the courier who is already on the way). The seller is not paid anything for a cancelled share: the goods go back on
 * the shelf. Cancelling by the seller, an admin or the system always refunds everything and does not come through here.
 *
 * Money: refund = paid - fee - the delivery charge that is not refundable. The fee is platform revenue, less what the
 * courier is paid out of it. A share the customer has not paid for yet (cash on delivery) charges nothing: the fee is
 * only shown, as the Food module does.
 */
class EcommerceCancellationService
{
    public const MESSAGES = [
        'free_cancel' => 'Free cancellation.',
        'confirmed_warning' => 'The seller has accepted your order, so a cancellation fee applies.',
        'packed_warning' => 'Your order is packed. A cancellation fee applies and part of the delivery charge is not refunded.',
        'awaiting_courier_warning' => 'Your order is packed and waiting for a courier. A cancellation fee applies.',
        'courier_assigned_warning' => 'A courier is on the way to the seller. A higher cancellation fee applies and the delivery charge is not refunded.',
        'picked_up_block' => 'The courier already has your parcel, so it can no longer be cancelled.',
    ];

    private ?EcommerceCancellationPolicy $policy = null;

    private bool $policyLoaded = false;

    public function policy(): ?EcommerceCancellationPolicy
    {
        if (! $this->policyLoaded) {
            $this->policyLoaded = true;
            $this->policy = EcommerceCancellationPolicy::query()->where('is_active', true)->with(['feeRules' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
                ->orderByDesc('is_default')->first();
        }

        return $this->policy;
    }

    public function stage(EcommerceSubOrder $sub): string
    {
        return $sub->status->value;
    }

    public function canCustomerCancel(EcommerceSubOrder $sub): bool
    {
        return match ($sub->status) {
            Status::PendingPayment, Status::Placed, Status::SellerConfirmed, Status::CourierUnavailable => true,
            Status::Packed, Status::AwaitingCourier, Status::CourierAssigned => (bool) $this->policy()?->allow_until_picked_up,
            default => false,
        };
    }

    /** @return array<string, mixed> */
    public function quote(EcommerceSubOrder $sub): array
    {
        $policy = $this->policy();
        $stage = $this->stage($sub);
        $can = $this->canCustomerCancel($sub);
        $paid = (bool) ($sub->order?->is_paid ?? $sub->order()->value('is_paid'));
        $total = round((float) $sub->total, 2);
        $shipping = round((float) $sub->shipping_fee, 2);
        $base = max(0.0, round((float) $sub->items_total - (float) $sub->discount_total, 2));

        $fee = 0.0;
        $deliveryPct = 100.0;
        $warning = 'free_cancel';
        if ($can && ! $this->free($sub, $stage, $policy)) {
            $rule = $policy?->feeRules->firstWhere('stage', $stage);
            if ($rule) {
                $fee = $this->feeFromRule($rule, $base);
                $deliveryPct = (float) $rule->delivery_refund_pct;
                $warning = $rule->warning_key;
            }
        }

        $deliveryRefund = $paid ? round($shipping * $deliveryPct / 100, 2) : 0.0;
        $keptShipping = $paid ? round($shipping - $deliveryRefund, 2) : 0.0;
        // The fee can never be more than what is left of what the customer paid.
        $fee = $paid ? min($fee, max(0.0, round($total - $keptShipping, 2))) : min($fee, $total);
        $refund = $paid ? max(0.0, round($total - $fee - $keptShipping, 2)) : 0.0;
        $comp = $stage === 'courier_assigned' && $fee > 0 ? min((float) ($policy?->driver_comp_assigned ?? 0), $fee) : 0.0;

        $freeUntil = null;
        if ($policy && $stage === 'placed') {
            $freeUntil = $sub->created_at?->copy()->addSeconds((int) $policy->free_cancel_seconds)->toIso8601String();
        } elseif ($policy && $stage === 'seller_confirmed' && $sub->confirmed_at) {
            $freeUntil = $sub->confirmed_at->copy()->addSeconds((int) $policy->soft_after_confirm_seconds)->toIso8601String();
        }

        if (! $can && $sub->status === Status::OutForDelivery) {
            $warning = 'picked_up_block';
        }

        return [
            'can_cancel' => $can,
            'stage' => $stage,
            'free_until' => $freeUntil,
            'fee' => $fee,
            'fee_is_charged' => $paid,
            'delivery_refund' => $deliveryRefund,
            'refund_amount' => $refund,
            'chargeable_base' => $base,
            'driver_compensation' => round($comp, 2),
            'warning_key' => $warning,
            'warning_message' => $warning ? (self::MESSAGES[$warning] ?? null) : null,
            'is_paid' => $paid,
            'policy_code' => $policy?->code,
        ];
    }

    /**
     * Book a customer cancellation that the caller is applying right now, under the share's lock: the audit row, the fee
     * on the share, and the courier's payment. The refund itself is the caller's (it knows the order's payment).
     *
     * @param  array<string, mixed>  $quote
     */
    public function record(EcommerceSubOrder $sub, array $quote, ?string $reason, ?int $driverId): EcommerceSubOrderCancellation
    {
        $charged = $quote['is_paid'] ? (float) $quote['fee'] : 0.0;
        $comp = (float) $quote['driver_compensation'];

        $row = EcommerceSubOrderCancellation::query()->updateOrCreate(['ecommerce_sub_order_id' => $sub->id], [
            'ecommerce_cancellation_policy_id' => $this->policy()?->id,
            'stage' => $quote['stage'],
            'reason' => $reason ? mb_substr($reason, 0, 255) : null,
            'chargeable_base' => $quote['chargeable_base'],
            'customer_fee' => $quote['fee'],
            'refund_amount' => $quote['refund_amount'],
            'delivery_refund' => $quote['delivery_refund'],
            'driver_compensation' => $comp,
            'platform_amount' => round($charged - $comp, 2),
            'was_paid' => $quote['is_paid'],
        ]);

        $sub->forceFill(['cancellation_fee' => $charged])->save();
        $this->payCourier($sub, $comp, $driverId);

        return $row;
    }

    private function free(EcommerceSubOrder $sub, string $stage, ?EcommerceCancellationPolicy $policy): bool
    {
        if (in_array($stage, ['pending_payment', 'courier_unavailable'], true) || ! $policy) {
            return true;
        }
        if ($stage === 'placed') {
            return ! $sub->created_at || $sub->created_at->diffInSeconds(now(), false) <= (int) $policy->free_cancel_seconds;
        }
        if ($stage === 'seller_confirmed') {
            return $sub->confirmed_at && $sub->confirmed_at->diffInSeconds(now(), false) <= (int) $policy->soft_after_confirm_seconds;
        }

        return false;
    }

    private function feeFromRule(EcommerceCancellationFeeRule $rule, float $base): float
    {
        $value = (float) $rule->fee_value;
        $fee = $rule->fee_type === 'fixed' ? $value : round($base * $value / 100, 2);
        if ($rule->fee_cap !== null) {
            $fee = min($fee, (float) $rule->fee_cap);
        }

        return max(0.0, round($fee, 2));
    }

    /** The courier who was already heading to the seller is paid for the trip, out of the fee. */
    private function payCourier(EcommerceSubOrder $sub, float $amount, ?int $driverId): void
    {
        if ($amount <= 0 || ! $driverId) {
            return;
        }
        try {
            $driver = Driver::query()->find($driverId);
            if (! $driver) {
                return;
            }
            $wallet = $driver->driverWallet ?: $driver->driverWallet()->create(['amount_added' => 0, 'amount_balance' => 0, 'amount_spent' => 0]);
            $wallet->amount_added += $amount;
            $wallet->amount_balance += $amount;
            $wallet->save();
            $driver->driverWalletHistory()->create([
                'amount' => $amount,
                'transaction_id' => (string) $sub->ecommerce_order_id,
                'remarks' => WalletRemarks::ECOMMERCE_CANCEL_DRIVER_COMP,
                'is_credit' => true,
            ]);
        } catch (Throwable $e) {
            Log::warning('Marketplace cancel: courier compensation failed', ['sub_order_id' => $sub->id, 'error' => $e->getMessage()]);
        }
    }

    /** The claimed driver of the share's courier job, read before the job is withdrawn. */
    public function claimedDriverId(EcommerceSubOrder $sub): ?int
    {
        if (! $sub->courier_order_id) {
            return null;
        }

        return CourierOrder::query()->whereKey($sub->courier_order_id)->value('claimed_by_driver_id');
    }
}
