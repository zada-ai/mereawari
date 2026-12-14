<?php

namespace Modules\Pharmacy\Services;

use App\Base\Constants\Masters\UserType;
use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Admin\Driver;
use App\Models\Request\Request as TripRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Contract\Database;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Models\PharmacyCancellationFeeBreakdown;
use Modules\Pharmacy\Models\PharmacyCancellationFeeRule;
use Modules\Pharmacy\Models\PharmacyCancellationPolicy;
use Modules\Pharmacy\Models\PharmacyCancellationReason;
use Modules\Pharmacy\Models\PharmacyCompensation;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyOrderCancellation;
use Throwable;

/**
 * @group Pharmacy-Service-Cancellation
 *
 * Policy quotes, customer/store/driver/admin cancels, failed delivery, and linked trip
 * teardown. Trimmed from FoodDelivery's FoodCancellationService: no unpaid-fee-due wallet
 * blocking subsystem (not built for Pharmacy v1) — an unpaid cancellation fee is simply
 * recorded on the cancellation row, not enforced against future cash orders.
 */
class PharmacyCancellationService
{
    private const STAGE_MULTIPLIERS = [
        'pending_payment' => 0.0,
        'placed' => 0.0,
        'awaiting_rx_verification' => 0.0,
        'store_accepted' => 0.5,
        'dispensing' => 1.0,
        'ready_for_pickup' => 2.0,
        'driver_assigned' => 2.5,
        'driver_arrived_store' => 3.0,
        'picked_up' => 4.0,
    ];

    private const WARNING_MESSAGES = [
        'free_cancel' => 'You can cancel this order free of charge.',
        'accepted_warning' => 'The store has accepted your order. A small cancellation fee may apply.',
        'dispensing_warning' => 'Your order is being dispensed. Cancelling now will incur a fee.',
        'ready_warning' => 'Your order is ready. A higher cancellation fee will apply.',
        'driver_assigned_warning' => 'A driver is on the way. A significant cancellation fee will apply.',
        'driver_arrived_warning' => 'The driver has arrived at the store. Cancelling now incurs a high fee.',
        'picked_up_block' => 'This order cannot be cancelled after pickup.',
        'failed_delivery' => 'Delivery could not be completed.',
    ];

    public function __construct(
        private readonly PharmacyOrderRefundService $refunds,
    ) {
    }

    public function resolvePolicy(): ?PharmacyCancellationPolicy
    {
        $withRules = fn ($q) => $q->where('is_active', true)->orderBy('sort_order');

        $policy = PharmacyCancellationPolicy::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->with(['feeRules' => $withRules])
            ->first();

        if ($policy) {
            return $policy;
        }

        return PharmacyCancellationPolicy::query()
            ->where('is_active', true)
            ->with(['feeRules' => $withRules])
            ->orderByDesc('is_default')
            ->first();
    }

    public function resolveStage(PharmacyOrder $order): string
    {
        $status = $order->status;

        if ($status === PharmacyOrderStatus::DriverAssigned) {
            $order->loadMissing('trip');
            if ($order->trip && (bool) $order->trip->is_driver_arrived) {
                return 'driver_arrived_store';
            }
        }

        return $status?->value ?? PharmacyOrderStatus::Placed->value;
    }

    /**
     * @return list<string>
     */
    public function customerCancellableStatuses(?PharmacyCancellationPolicy $policy = null): array
    {
        $policy ??= $this->resolvePolicy();

        $statuses = [
            PharmacyOrderStatus::PendingPayment->value,
            PharmacyOrderStatus::Placed->value,
            PharmacyOrderStatus::StoreAccepted->value,
        ];

        if ($policy?->allow_until_picked_up) {
            $statuses = array_merge($statuses, [
                PharmacyOrderStatus::Dispensing->value,
                PharmacyOrderStatus::ReadyForPickup->value,
                PharmacyOrderStatus::DriverAssigned->value,
            ]);
        }

        return $statuses;
    }

    public function canCustomerCancel(PharmacyOrder $order, ?PharmacyCancellationPolicy $policy = null): bool
    {
        if (! $order->status || $order->status->isCancelled() || $order->status->isTerminal()) {
            return false;
        }

        if (in_array($order->status, [PharmacyOrderStatus::PickedUp, PharmacyOrderStatus::Delivered, PharmacyOrderStatus::Rated], true)) {
            return false;
        }

        $allowed = $this->customerCancellableStatuses($policy);
        $stage = $this->resolveStage($order);

        if ($stage === 'driver_arrived_store') {
            $policy ??= $this->resolvePolicy();

            return (bool) ($policy?->allow_until_picked_up);
        }

        return in_array($order->status->value, $allowed, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function quote(
        PharmacyOrder $order,
        string $cancelledBy = PharmacyOrderRefundService::CANCELLED_BY_USER,
        ?string $reasonCode = null
    ): array {
        $policy = $this->resolvePolicy();
        $stage = $this->resolveStage($order);
        $canCancel = $cancelledBy === PharmacyOrderRefundService::CANCELLED_BY_USER
            ? $this->canCustomerCancel($order, $policy)
            : ! ($order->status?->isCancelled() || $order->status === PharmacyOrderStatus::PickedUp
                || $order->status === PharmacyOrderStatus::Delivered
                || $order->status === PharmacyOrderStatus::Rated);

        $calculation = $this->calculateQuote($order, $stage, $cancelledBy, $policy);

        $freeUntil = null;
        if ($policy && in_array($stage, ['pending_payment', 'placed'], true)) {
            $freeUntil = $order->created_at
                ? $order->created_at->copy()->addSeconds((int) $policy->free_cancel_seconds)->toIso8601String()
                : null;
        } elseif ($policy && $stage === PharmacyOrderStatus::StoreAccepted->value) {
            $freeUntil = $order->updated_at
                ? $order->updated_at->copy()->addSeconds((int) $policy->soft_after_accept_seconds)->toIso8601String()
                : null;
        }

        $warningKey = $calculation['warning_key'];
        $warningMessage = $warningKey ? (self::WARNING_MESSAGES[$warningKey] ?? null) : null;

        if (! $canCancel && $stage === PharmacyOrderStatus::PickedUp->value) {
            $warningKey = 'picked_up_block';
            $warningMessage = self::WARNING_MESSAGES['picked_up_block'];
        }

        return [
            'can_cancel' => $canCancel,
            'stage' => $stage,
            'cancelled_by' => $cancelledBy,
            'reason_code' => $reasonCode,
            'free_until' => $freeUntil,
            'warning_key' => $warningKey,
            'warning_message' => $warningMessage,
            'fee' => $calculation['fee'],
            'refund_amount' => $calculation['refund_amount'],
            'delivery_refund' => $calculation['delivery_refund'],
            'chargeable_base' => $calculation['chargeable_base'],
            'breakdown' => $calculation['breakdown'],
            'refund_eta_message' => $this->refundEtaMessage($order, (float) $calculation['fee']),
            'is_paid' => (bool) $order->is_paid,
            'show_refund' => (bool) $order->is_paid,
            'driver_compensation' => $calculation['driver_compensation'],
            'store_compensation' => $calculation['store_compensation'],
            'policy_code' => $policy?->code,
        ];
    }

    /**
     * @return list<array{code: string, label: string, requires_note: bool, analytics_tag: string}>
     */
    public function listReasons(string $actor = 'customer'): array
    {
        return PharmacyCancellationReason::query()
            ->where('is_active', true)
            ->where('actor', $actor)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PharmacyCancellationReason $reason) => [
                'code' => $reason->code,
                'label' => $reason->label,
                'requires_note' => (bool) $reason->requires_note,
                'analytics_tag' => $reason->analytics_tag,
            ])
            ->all();
    }

    /**
     * @return array{can_cancel: bool, stage: string, policy: ?array, messages: array}
     */
    public function policyForOrder(PharmacyOrder $order): array
    {
        $policy = $this->resolvePolicy();
        $stage = $this->resolveStage($order);
        $quote = $this->quote($order);

        return [
            'can_cancel' => $quote['can_cancel'],
            'stage' => $stage,
            'messages' => array_filter([
                'warning_key' => $quote['warning_key'],
                'warning_message' => $quote['warning_message'],
                'refund_eta_message' => $quote['refund_eta_message'],
            ]),
            'policy' => $policy ? [
                'code' => $policy->code,
                'name' => $policy->name,
                'free_cancel_seconds' => (int) $policy->free_cancel_seconds,
                'soft_after_accept_seconds' => (int) $policy->soft_after_accept_seconds,
                'allow_until_picked_up' => (bool) $policy->allow_until_picked_up,
            ] : null,
        ];
    }

    public function executeCancel(
        PharmacyOrder $order,
        string $cancelledBy,
        PharmacyOrderStatus $statusEnum,
        ?string $reasonCode = null,
        ?string $reasonText = null,
        ?string $idempotencyKey = null
    ): PharmacyOrder {
        if ($order->status?->isCancelled()) {
            return $order->fresh(['store', 'items.product', 'user']) ?? $order;
        }

        if ($idempotencyKey) {
            $existing = PharmacyOrderCancellation::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return PharmacyOrder::query()->with(['store', 'items.product', 'user'])->findOrFail($existing->pharmacy_order_id);
            }
        }

        $quote = $this->quote($order, $cancelledBy, $reasonCode);

        if ($cancelledBy === PharmacyOrderRefundService::CANCELLED_BY_USER && ! $quote['can_cancel']) {
            throw ValidationException::withMessages([
                'order' => $quote['warning_message'] ?? 'This order can no longer be cancelled.',
            ]);
        }

        $policy = $this->resolvePolicy();
        $reason = $reasonCode ? PharmacyCancellationReason::query()->where('code', $reasonCode)->first() : null;

        if ($reason && $reason->requires_note && blank($reasonText)) {
            throw ValidationException::withMessages(['reason' => 'A note is required for this cancellation reason.']);
        }

        $order = DB::transaction(function () use ($order, $cancelledBy, $statusEnum, $reasonCode, $reasonText, $idempotencyKey, $quote, $policy, $reason) {
            $notes = $order->notes;
            if ($reasonText) {
                $notes = trim(($notes ?? '')."\nCancelled: ".$reasonText);
            } elseif ($reasonCode) {
                $notes = trim(($notes ?? '')."\nCancelled: ".$reasonCode);
            }

            $cancellation = PharmacyOrderCancellation::query()->create([
                'pharmacy_order_id' => $order->id,
                'cancelled_by' => $cancelledBy,
                'stage' => $quote['stage'],
                'reason_id' => $reason?->id,
                'reason_code' => $reasonCode ?? $reason?->code,
                'reason_text' => $reasonText,
                'policy_id' => $policy?->id,
                'idempotency_key' => $idempotencyKey,
                'chargeable_base' => $quote['chargeable_base'],
                'customer_fee' => $quote['fee'],
                'refund_amount' => $quote['refund_amount'],
                'driver_compensation' => $quote['driver_compensation'],
                'store_compensation' => $quote['store_compensation'],
                'platform_amount' => round(max(0, (float) $quote['fee'] - (float) $quote['driver_compensation']), 2),
                'meta' => ['delivery_refund' => $quote['delivery_refund'], 'warning_key' => $quote['warning_key']],
            ]);

            foreach ($quote['breakdown'] as $index => $line) {
                PharmacyCancellationFeeBreakdown::query()->create([
                    'pharmacy_order_cancellation_id' => $cancellation->id,
                    'label' => $line['label'],
                    'code' => $line['code'],
                    'amount' => $line['amount'],
                    'party' => $line['party'] ?? null,
                    'sort_order' => $index * 10,
                ]);
            }

            $order->update([
                'status' => $statusEnum,
                'cancelled_at' => now(),
                'cancellation_stage' => $quote['stage'],
                'cancellation_reason_code' => $reasonCode ?? $reason?->code,
                'notes' => $notes,
                'cancellation_fee' => $quote['fee'],
            ]);

            $order = $order->fresh(['store', 'items.product', 'user', 'trip']);

            $this->refunds->processRefund($order, $cancelledBy, (float) $quote['fee'], (float) $quote['refund_amount']);
            $this->maybeCompensateDriver($order, $cancellation, $quote);

            if ($cancelledBy === PharmacyOrderRefundService::CANCELLED_BY_DRIVER) {
                $this->cancelLinkedTripAsDriver($order, $reasonCode ?? $reason?->code, $reasonText);
            } elseif ($cancelledBy === PharmacyOrderRefundService::CANCELLED_BY_USER) {
                $this->cancelLinkedTrip($order);
            } else {
                $this->cancelLinkedTripAsSystem($order, $reasonCode ?? $reason?->code, $reasonText);
            }

            return $order->fresh(['store', 'items.product', 'user']);
        });

        app(PharmacyStoreNotificationService::class)->notifyCancelled($order);

        return $order;
    }

    public function executeCancelFromTrip(PharmacyOrder $order, TripRequest $request): PharmacyOrder
    {
        if ($order->status?->isCancelled() || $order->status?->isTerminal()) {
            return $order->fresh(['store', 'items.product', 'user']) ?? $order;
        }

        $custom = (string) ($request->custom_reason ?? '');
        if (str_starts_with($custom, 'pharmacy_redispatch:')) {
            return $order->fresh(['store', 'items.product', 'user']) ?? $order;
        }

        $cancelMethod = (string) ($request->cancel_method ?? '');
        $reasonText = filled($request->custom_reason) ? (string) $request->custom_reason : null;

        if ($cancelMethod === '0' || $cancelMethod === '') {
            if (in_array($order->status, [
                PharmacyOrderStatus::ReadyForPickup,
                PharmacyOrderStatus::DriverAssigned,
                PharmacyOrderStatus::StoreAccepted,
                PharmacyOrderStatus::Dispensing,
            ], true) && ! (bool) $request->is_trip_start) {
                try {
                    return app(PharmacyTripService::class)->redispatchAfterNoDriverFound(
                        $order,
                        'sys_no_driver',
                        $reasonText ?: 'No drivers found — redispatched'
                    );
                } catch (Throwable $e) {
                    Log::warning('Pharmacy no-driver redispatch failed; auto-cancelling order', [
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return $this->executeCancel(
                $order,
                PharmacyOrderRefundService::CANCELLED_BY_AUTO,
                PharmacyOrderStatus::AutoCancelled,
                'sys_no_driver',
                $reasonText ?? 'No drivers available'
            );
        }

        if (in_array($cancelMethod, [UserType::DRIVER, '2'], true)) {
            if ($order->status === PharmacyOrderStatus::PickedUp || (bool) $request->is_trip_start) {
                return $this->executeFailedDelivery($order, 'drv_cust_unreachable', $reasonText ?? 'Failed delivery from trip cancel', null);
            }

            return $this->executeCancel(
                $order,
                PharmacyOrderRefundService::CANCELLED_BY_DRIVER,
                PharmacyOrderStatus::CancelledByDriver,
                'drv_other',
                $reasonText ?? 'Cancelled from trip by driver'
            );
        }

        if (in_array($cancelMethod, [UserType::USER, '1'], true)) {
            if ($order->status === PharmacyOrderStatus::CancelledByUser) {
                return $order;
            }

            return $this->executeCancel(
                $order,
                PharmacyOrderRefundService::CANCELLED_BY_USER,
                PharmacyOrderStatus::CancelledByUser,
                'cust_other',
                $reasonText ?? 'Cancelled from linked trip by user'
            );
        }

        return $this->executeCancel(
            $order,
            PharmacyOrderRefundService::CANCELLED_BY_AUTO,
            PharmacyOrderStatus::AutoCancelled,
            'sys_trip_cancel',
            $reasonText ?? 'Cancelled from linked trip (system)'
        );
    }

    public function executeFailedDelivery(
        PharmacyOrder $order,
        ?string $reasonCode = null,
        ?string $reasonText = null,
        ?string $idempotencyKey = null
    ): PharmacyOrder {
        if ($order->status === PharmacyOrderStatus::FailedDelivery || $order->status?->isCancelled()) {
            return $order->fresh(['store', 'items.product', 'user']) ?? $order;
        }

        if ($order->status !== PharmacyOrderStatus::PickedUp) {
            throw ValidationException::withMessages(['order' => 'Failed delivery is only available after pickup.']);
        }

        $reasonCode = $reasonCode ?: 'drv_cust_unreachable';
        $deliveryFee = round((float) ($order->delivery_fee ?? 0), 2);
        $driverShare = $this->resolveDriverDeliveryShare($order);
        $paidAmount = round((float) $order->total_price, 2);
        $refundAmount = $order->is_paid ? max(0, round($paidAmount - $deliveryFee, 2)) : 0.0;

        return DB::transaction(function () use ($order, $reasonCode, $reasonText, $deliveryFee, $driverShare, $refundAmount, $paidAmount) {
            $reason = PharmacyCancellationReason::query()->where('code', $reasonCode)->first();

            $notes = $order->notes;
            if ($reasonText) {
                $notes = trim(($notes ?? '')."\nFailed delivery: ".$reasonText);
            }

            $cancellation = PharmacyOrderCancellation::query()->create([
                'pharmacy_order_id' => $order->id,
                'cancelled_by' => PharmacyOrderRefundService::CANCELLED_BY_DRIVER,
                'stage' => PharmacyOrderStatus::PickedUp->value,
                'reason_id' => $reason?->id,
                'reason_code' => $reasonCode,
                'reason_text' => $reasonText,
                'policy_id' => $this->resolvePolicy()?->id,
                'chargeable_base' => $deliveryFee,
                'customer_fee' => $deliveryFee,
                'refund_amount' => $refundAmount,
                'driver_compensation' => $driverShare,
                'store_compensation' => 0,
                'platform_amount' => round(max(0, $deliveryFee - $driverShare), 2),
                'meta' => ['outcome' => 'fail_delivery', 'warning_key' => 'failed_delivery', 'paid_total' => $paidAmount],
            ]);

            $order->update([
                'status' => PharmacyOrderStatus::FailedDelivery,
                'cancelled_at' => now(),
                'cancellation_stage' => PharmacyOrderStatus::PickedUp->value,
                'cancellation_reason_code' => $reasonCode,
                'notes' => $notes,
                'cancellation_fee' => $deliveryFee,
            ]);

            $order = $order->fresh(['store', 'items.product', 'user', 'trip']);

            if ($order->is_paid) {
                $this->refunds->processRefund($order, PharmacyOrderRefundService::CANCELLED_BY_DRIVER, $deliveryFee, $refundAmount);
            }

            $this->maybeCompensateDriver($order, $cancellation, ['driver_compensation' => $driverShare]);
            $this->cancelLinkedTripAsDriver($order, $reasonCode, $reasonText);

            return $order->fresh(['store', 'items.product', 'user']);
        });
    }

    private function resolveDriverDeliveryShare(PharmacyOrder $order): float
    {
        $share = (float) ($order->delivery_fee_driver_amount ?? 0);
        if ($share > 0) {
            return round($share, 2);
        }

        return app(StoreEarningsService::class)->computeDeliveryFeeSplit((float) ($order->delivery_fee ?? 0))['driver'];
    }

    public function cancelLinkedTripAsDriver(PharmacyOrder $order, ?string $reasonCode = null, ?string $reasonText = null): void
    {
        if (! $order->request_id) {
            return;
        }

        $trip = $order->trip ?? TripRequest::query()->find($order->request_id);
        if (! $trip || $trip->is_cancelled) {
            return;
        }

        $trip->update([
            'is_cancelled' => true,
            'cancel_method' => UserType::DRIVER,
            'cancelled_at' => now(),
            'custom_reason' => $reasonText ?: ($reasonCode ? 'pharmacy_reason:'.$reasonCode : 'pharmacy_outcome:fail_or_cancel'),
        ]);

        $this->clearFirebaseTrip($trip, $order, 'driver');
    }

    public function cancelLinkedTrip(PharmacyOrder $order): void
    {
        if (! $order->request_id) {
            return;
        }

        $trip = $order->trip ?? TripRequest::query()->find($order->request_id);
        if (! $trip || $trip->is_cancelled) {
            return;
        }

        $trip->update(['is_cancelled' => true, 'cancel_method' => UserType::USER, 'cancelled_at' => now()]);
        $this->clearFirebaseTrip($trip, $order, 'user');
    }

    public function cancelLinkedTripAsSystem(PharmacyOrder $order, ?string $reasonCode = null, ?string $reasonText = null): void
    {
        if (! $order->request_id) {
            return;
        }

        $trip = $order->trip ?? TripRequest::query()->find($order->request_id);
        if (! $trip || $trip->is_cancelled) {
            return;
        }

        $trip->update([
            'is_cancelled' => true,
            'cancel_method' => 0,
            'cancelled_at' => now(),
            'custom_reason' => $reasonText ?: ($reasonCode ? 'pharmacy_system:'.$reasonCode : 'pharmacy_system:order_cancelled'),
        ]);

        $this->clearFirebaseTrip($trip, $order, 'system');
    }

    private function clearFirebaseTrip(TripRequest $trip, PharmacyOrder $order, string $by): void
    {
        try {
            $firebase = app(Database::class);
            $payload = ['is_cancelled' => true];
            $payload[$by === 'user' ? 'cancelled_by_user' : ($by === 'driver' ? 'cancelled_by_driver' : 'cancelled_by_system')] = true;
            $firebase->getReference('requests/'.$trip->id)->update($payload);
            $firebase->getReference('requests/'.$trip->id)->remove();
            $firebase->getReference('SOS/'.$trip->id)->remove();
            $firebase->getReference('request-meta/'.$trip->id)->remove();
            $firebase->getReference('bid-meta/'.$trip->id)->remove();
        } catch (Throwable $e) {
            Log::warning('Pharmacy cancel: failed to clear firebase trip data', [
                'order_id' => $order->id,
                'request_id' => $trip->id,
                'by' => $by,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{fee: float, refund_amount: float, delivery_refund: float, chargeable_base: float, breakdown: array, warning_key: ?string, driver_compensation: float, store_compensation: float}
     */
    private function calculateQuote(PharmacyOrder $order, string $stage, string $cancelledBy, ?PharmacyCancellationPolicy $policy): array
    {
        $paidAmount = round((float) $order->total_price, 2);
        $deliveryFee = round((float) ($order->delivery_fee ?? 0), 2);
        $chargeableBase = max(0, round((float) ($order->base_price ?? 0) - (float) ($order->discount ?? 0), 2));

        $nonCustomer = in_array($cancelledBy, [
            PharmacyOrderRefundService::CANCELLED_BY_STORE,
            PharmacyOrderRefundService::CANCELLED_BY_DRIVER,
            PharmacyOrderRefundService::CANCELLED_BY_ADMIN,
            PharmacyOrderRefundService::CANCELLED_BY_AUTO,
        ], true);

        if ($nonCustomer) {
            $deliveryRefund = $order->is_paid ? $deliveryFee : 0.0;
            $refundAmount = $order->is_paid ? $paidAmount : 0.0;
            $warningKey = null;

            $rule = $this->findFeeRule($policy, $stage, $cancelledBy);
            if ($rule && $order->is_paid) {
                $warningKey = $rule->warning_key;
                $deliveryRefund = round($deliveryFee * ((float) $rule->delivery_refund_pct / 100), 2);
                $refundAmount = max(0, round($paidAmount - ($deliveryFee - $deliveryRefund), 2));
            } elseif ($rule) {
                $warningKey = $rule->warning_key;
            }

            return [
                'fee' => 0.0,
                'refund_amount' => $refundAmount,
                'delivery_refund' => $deliveryRefund,
                'chargeable_base' => $chargeableBase,
                'breakdown' => $this->buildBreakdown(0.0, $refundAmount, $deliveryRefund, $paidAmount, (bool) $order->is_paid),
                'warning_key' => $warningKey,
                'driver_compensation' => $this->driverCompensationAmount($order, $stage, $cancelledBy, $policy),
                'store_compensation' => 0.0,
            ];
        }

        if ($this->isInFreeWindow($order, $stage, $policy)) {
            $refundAmount = $order->is_paid ? $paidAmount : 0.0;
            $deliveryRefund = $order->is_paid ? $deliveryFee : 0.0;

            return [
                'fee' => 0.0,
                'refund_amount' => $refundAmount,
                'delivery_refund' => $deliveryRefund,
                'chargeable_base' => $chargeableBase,
                'breakdown' => $this->buildBreakdown(0.0, $refundAmount, $deliveryRefund, $paidAmount, (bool) $order->is_paid),
                'warning_key' => 'free_cancel',
                'driver_compensation' => $this->driverCompensationAmount($order, $stage, $cancelledBy, $policy),
                'store_compensation' => 0.0,
            ];
        }

        $rule = $this->findFeeRule($policy, $stage, $cancelledBy);
        $deliveryRefundPct = 100.0;
        $warningKey = null;

        if ($rule) {
            $fee = $this->feeFromRule($rule, $chargeableBase);
            $deliveryRefundPct = (float) $rule->delivery_refund_pct;
            $warningKey = $rule->warning_key;
        } else {
            $fee = $this->fallbackFee($chargeableBase, $stage);
            $warningKey = $this->fallbackWarningKey($stage);
        }

        $deliveryRefund = $order->is_paid ? round($deliveryFee * ($deliveryRefundPct / 100), 2) : 0.0;
        $nonRefundableDelivery = $order->is_paid ? round($deliveryFee - $deliveryRefund, 2) : 0.0;
        $refundAmount = $order->is_paid ? max(0, round($paidAmount - $fee - $nonRefundableDelivery, 2)) : 0.0;

        return [
            'fee' => $fee,
            'refund_amount' => $refundAmount,
            'delivery_refund' => $deliveryRefund,
            'chargeable_base' => $chargeableBase,
            'breakdown' => $this->buildBreakdown($fee, $refundAmount, $deliveryRefund, $paidAmount, (bool) $order->is_paid),
            'warning_key' => $warningKey,
            'driver_compensation' => $this->driverCompensationAmount($order, $stage, $cancelledBy, $policy),
            'store_compensation' => 0.0,
        ];
    }

    private function isInFreeWindow(PharmacyOrder $order, string $stage, ?PharmacyCancellationPolicy $policy): bool
    {
        $freeSeconds = (int) ($policy?->free_cancel_seconds ?: (get_settings('pharmacy_cancel_free_seconds') ?: 90));
        $softSeconds = (int) ($policy?->soft_after_accept_seconds ?: (get_settings('pharmacy_cancel_soft_after_accept_seconds') ?: 120));

        if ($stage === 'pending_payment') {
            return true;
        }

        if ($stage === 'placed') {
            return ! $order->created_at || $order->created_at->diffInSeconds(now()) <= $freeSeconds;
        }

        if ($stage === PharmacyOrderStatus::StoreAccepted->value && $order->updated_at) {
            return $order->updated_at->diffInSeconds(now()) <= $softSeconds;
        }

        return false;
    }

    private function findFeeRule(?PharmacyCancellationPolicy $policy, string $stage, string $cancelledBy): ?PharmacyCancellationFeeRule
    {
        if (! $policy) {
            return null;
        }

        return $policy->feeRules->first(fn (PharmacyCancellationFeeRule $rule) => $rule->stage === $stage
            && $rule->cancelled_by === $cancelledBy && $rule->is_active);
    }

    private function feeFromRule(PharmacyCancellationFeeRule $rule, float $chargeableBase): float
    {
        $value = (float) $rule->fee_value;
        $fee = match ($rule->fee_type) {
            'fixed' => $value,
            'multiplier' => round($this->baseSettingFee($chargeableBase) * $value, 2),
            default => round($chargeableBase * ($value / 100), 2),
        };

        if ($rule->fee_cap !== null) {
            $fee = min($fee, (float) $rule->fee_cap);
        }

        return max(0, round($fee, 2));
    }

    private function fallbackFee(float $chargeableBase, string $stage): float
    {
        $baseFee = $this->baseSettingFee($chargeableBase);
        $multiplier = self::STAGE_MULTIPLIERS[$stage] ?? 1.0;

        return max(0, round($baseFee * $multiplier, 2));
    }

    private function baseSettingFee(float $chargeableBase): float
    {
        $setting = (float) (get_settings('pharmacy_cancellation_fee') ?: 0);
        $type = (int) (get_settings('pharmacy_cancellation_fee_type') ?: 0);

        if ($setting <= 0) {
            return 0.0;
        }

        return $type === 1 ? round($chargeableBase * ($setting / 100), 2) : round($setting, 2);
    }

    private function fallbackWarningKey(string $stage): ?string
    {
        return match ($stage) {
            'store_accepted' => 'accepted_warning',
            'dispensing' => 'dispensing_warning',
            'ready_for_pickup' => 'ready_warning',
            'driver_assigned' => 'driver_assigned_warning',
            'driver_arrived_store' => 'driver_arrived_warning',
            'picked_up' => 'picked_up_block',
            default => 'free_cancel',
        };
    }

    private function driverCompensationAmount(PharmacyOrder $order, string $stage, string $cancelledBy, ?PharmacyCancellationPolicy $policy): float
    {
        if (! in_array($cancelledBy, [
            PharmacyOrderRefundService::CANCELLED_BY_USER,
            PharmacyOrderRefundService::CANCELLED_BY_STORE,
            PharmacyOrderRefundService::CANCELLED_BY_ADMIN,
        ], true)) {
            return 0.0;
        }

        if ($stage === 'driver_arrived_store') {
            return (float) ($policy?->driver_comp_arrived ?: (get_settings('pharmacy_cancel_driver_comp_arrived') ?: 40));
        }

        if ($stage === PharmacyOrderStatus::DriverAssigned->value || $order->status === PharmacyOrderStatus::DriverAssigned) {
            return (float) ($policy?->driver_comp_assigned ?: (get_settings('pharmacy_cancel_driver_comp_assigned') ?: 20));
        }

        return 0.0;
    }

    /**
     * @return list<array{label: string, code: string, amount: float, party?: string}>
     */
    private function buildBreakdown(float $fee, float $refundAmount, float $deliveryRefund, float $paidAmount, bool $isPaid = true): array
    {
        $rows = [['label' => 'Cancellation fee', 'code' => 'customer_fee', 'amount' => $fee, 'party' => 'platform']];

        if (! $isPaid) {
            return $rows;
        }

        return [
            ['label' => 'Order total paid', 'code' => 'paid_total', 'amount' => $paidAmount, 'party' => 'customer'],
            ...$rows,
            ['label' => 'Delivery refund', 'code' => 'delivery_refund', 'amount' => $deliveryRefund, 'party' => 'customer'],
            ['label' => 'Refund amount', 'code' => 'refund_amount', 'amount' => $refundAmount, 'party' => 'customer'],
        ];
    }

    private function refundEtaMessage(PharmacyOrder $order, float $fee = 0): string
    {
        if (! $order->is_paid) {
            return $fee > 0
                ? sprintf('A cancellation fee of %s applies.', number_format($fee, 2, '.', ''))
                : 'No payment was captured for this order.';
        }

        return $order->payment_method?->value === 'wallet'
            ? 'Wallet refund is usually instant.'
            : 'If any amount was paid, refund timing depends on the payment method.';
    }

    private function maybeCompensateDriver(PharmacyOrder $order, PharmacyOrderCancellation $cancellation, array $quote): void
    {
        $amount = (float) ($quote['driver_compensation'] ?? 0);
        if ($amount <= 0) {
            return;
        }

        $order->loadMissing('trip');
        $driverId = $order->trip?->driver_id;
        if (! $driverId) {
            return;
        }

        $compensation = PharmacyCompensation::query()->create([
            'pharmacy_order_id' => $order->id,
            'pharmacy_order_cancellation_id' => $cancellation->id,
            'party' => 'driver',
            'party_id' => (string) $driverId,
            'amount' => $amount,
            'status' => 'pending',
            'remarks' => WalletRemarks::PHARMACY_CANCEL_DRIVER_COMP,
        ]);

        try {
            $driver = Driver::query()->find($driverId);
            if (! $driver) {
                $compensation->update(['status' => 'failed', 'meta' => ['error' => 'driver_not_found']]);

                return;
            }

            $wallet = $driver->driverWallet ?: $driver->driverWallet()->create(['amount_added' => 0, 'amount_balance' => 0, 'amount_spent' => 0]);
            $wallet->amount_added += $amount;
            $wallet->amount_balance += $amount;
            $wallet->save();

            $driver->driverWalletHistory()->create([
                'amount' => $amount,
                'transaction_id' => $order->id,
                'remarks' => WalletRemarks::PHARMACY_CANCEL_DRIVER_COMP,
                'request_id' => $order->request_id,
                'is_credit' => true,
            ]);

            $compensation->update(['status' => 'credited', 'credited_at' => now()]);
        } catch (Throwable $e) {
            Log::warning('Pharmacy cancel: driver compensation credit failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            $compensation->update(['status' => 'failed', 'meta' => ['error' => $e->getMessage()]]);
        }
    }

    public function cancelExhaustedNoDriverOrders(): int
    {
        $holdMinutes = max((int) (get_settings('pharmacy_no_driver_hold_minutes') ?: 30), 1);
        $cutoff = now()->subMinutes($holdMinutes);
        $cancelled = 0;

        $terminal = array_map(
            static fn (PharmacyOrderStatus $status) => $status->value,
            array_filter(PharmacyOrderStatus::cases(), static fn (PharmacyOrderStatus $status) => $status->isTerminal())
        );

        PharmacyOrder::query()
            ->whereNotNull('driver_search_exhausted_at')
            ->where('driver_search_exhausted_at', '<=', $cutoff)
            ->whereNotIn('status', $terminal)
            ->where('status', '!=', PharmacyOrderStatus::DriverAssigned->value)
            ->orderBy('id')
            ->chunkById(50, function ($chunk) use (&$cancelled) {
                foreach ($chunk as $order) {
                    try {
                        $this->executeCancel(
                            $order,
                            PharmacyOrderRefundService::CANCELLED_BY_AUTO,
                            PharmacyOrderStatus::AutoCancelled,
                            'sys_no_driver',
                            'No drivers available after hold timeout'
                        );
                        $cancelled++;
                    } catch (Throwable $e) {
                        Log::warning('Failed to auto-cancel exhausted no-driver pharmacy order', [
                            'order_id' => $order->id,
                            'message' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $cancelled;
    }
}
