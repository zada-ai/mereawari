<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Masters\UserType;
use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Admin\Driver;
use App\Models\Request\Request as TripRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Contract\Database;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodCancellationFeeBreakdown;
use Modules\FoodDelivery\Models\FoodCancellationFeeRule;
use Modules\FoodDelivery\Models\FoodCancellationPolicy;
use Modules\FoodDelivery\Models\FoodCancellationReason;
use Modules\FoodDelivery\Models\FoodCompensation;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodOrderCancellation;
use Throwable;

/**
 * @group Food-Service-Cancellation
 *
 * Policy quotes, customer/store/driver/admin cancels, failed delivery, and linked trip teardown.
 */
class FoodCancellationService
{
    private const STAGE_MULTIPLIERS = [
        'pending_payment' => 0.0,
        'placed' => 0.0,
        'store_accepted' => 0.5,
        'preparing' => 1.5,
        'ready_for_pickup' => 2.0,
        'driver_assigned' => 2.5,
        'driver_arrived_restaurant' => 3.0,
        'picked_up' => 4.0,
    ];

    private const WARNING_MESSAGES = [
        'free_cancel' => 'You can cancel this order free of charge.',
        'accepted_warning' => 'The restaurant has accepted your order. A small cancellation fee may apply.',
        'preparing_warning' => 'Your food is being prepared. Cancelling now will incur a fee.',
        'ready_warning' => 'Your order is ready. A higher cancellation fee will apply.',
        'driver_assigned_warning' => 'A driver is on the way. A significant cancellation fee will apply.',
        'driver_arrived_warning' => 'The driver has arrived at the restaurant. Cancelling now incurs a high fee.',
        'picked_up_block' => 'This order cannot be cancelled after pickup.',
        'failed_delivery' => 'Delivery could not be completed.',
    ];

    /**
     * FoodCancellationService constructor.
     *
     * @param FoodOrderRefundService $refunds
     * @param FoodCancellationFeeDueService $feeDues
     */
    public function __construct(
        private readonly FoodOrderRefundService $refunds,
        private readonly FoodCancellationFeeDueService $feeDues,
    ) {}

    /**
     * Active default cancellation policy with fee rules (admin-configured).
     */
    public function resolvePolicy(): ?FoodCancellationPolicy
    {
        $withRules = fn ($q) => $q->where('is_active', true)->orderBy('sort_order');

        $policy = FoodCancellationPolicy::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->with(['feeRules' => $withRules])
            ->first();

        if ($policy) {
            return $policy;
        }

        return FoodCancellationPolicy::query()
            ->where('is_active', true)
            ->with(['feeRules' => $withRules])
            ->orderByDesc('is_default')
            ->first();
    }

    /**
     * Map order status (and driver-arrived) to a fee-rule stage key.
     */
    public function resolveStage(FoodOrder $order): string
    {
        $status = $order->status;

        if ($status === FoodOrderStatus::DriverAssigned) {
            $order->loadMissing('trip');
            if ($order->trip && (bool) $order->trip->is_driver_arrived) {
                return 'driver_arrived_restaurant';
            }
        }

        return $status?->value ?? FoodOrderStatus::Placed->value;
    }

    /**
     * Status values a customer may cancel under the active policy.
     *
     * @return list<string>
     */
    public function customerCancellableStatuses(?FoodCancellationPolicy $policy = null): array
    {
        $policy ??= $this->resolvePolicy();

        $statuses = [
            FoodOrderStatus::PendingPayment->value,
            FoodOrderStatus::Placed->value,
            FoodOrderStatus::StoreAccepted->value,
        ];

        if ($policy?->allow_until_picked_up) {
            $statuses = array_merge($statuses, [
                FoodOrderStatus::Preparing->value,
                FoodOrderStatus::ReadyForPickup->value,
                FoodOrderStatus::DriverAssigned->value,
            ]);
        }

        return $statuses;
    }

    /**
     * Whether the customer can cancel this order at its current stage.
     */
    public function canCustomerCancel(FoodOrder $order, ?FoodCancellationPolicy $policy = null): bool
    {
        if (! $order->status || $order->status->isCancelled() || $order->status->isTerminal()) {
            return false;
        }

        if (in_array($order->status, [FoodOrderStatus::PickedUp, FoodOrderStatus::Delivered, FoodOrderStatus::Rated], true)) {
            return false;
        }

        $allowed = $this->customerCancellableStatuses($policy);
        $stage = $this->resolveStage($order);

        if ($stage === 'driver_arrived_restaurant') {
            $policy ??= $this->resolvePolicy();

            return (bool) ($policy?->allow_until_picked_up);
        }

        return in_array($order->status->value, $allowed, true);
    }

    /**
     * Fee/refund quote and warnings for cancel UI (API / store / admin).
     *
     * @return array<string, mixed>
     */
    public function quote(
        FoodOrder $order,
        string $cancelledBy = FoodOrderRefundService::CANCELLED_BY_USER,
        ?string $reasonCode = null
    ): array {
        $policy = $this->resolvePolicy();
        $stage = $this->resolveStage($order);
        $canCancel = $cancelledBy === FoodOrderRefundService::CANCELLED_BY_USER
            ? $this->canCustomerCancel($order, $policy)
            : ! ($order->status?->isCancelled() || $order->status === FoodOrderStatus::PickedUp
                || $order->status === FoodOrderStatus::Delivered
                || $order->status === FoodOrderStatus::Rated);

        $calculation = $this->calculateQuote($order, $stage, $cancelledBy, $policy);

        $freeUntil = null;
        if ($policy && in_array($stage, ['pending_payment', 'placed'], true)) {
            $freeUntil = $order->created_at
                ? $order->created_at->copy()->addSeconds((int) $policy->free_cancel_seconds)->toIso8601String()
                : null;
        } elseif ($policy && $stage === FoodOrderStatus::StoreAccepted->value) {
            $freeUntil = $order->updated_at
                ? $order->updated_at->copy()->addSeconds((int) $policy->soft_after_accept_seconds)->toIso8601String()
                : null;
        }

        $warningKey = $calculation['warning_key'];
        $warningMessage = $warningKey
            ? (self::WARNING_MESSAGES[$warningKey] ?? null)
            : null;

        if (! $canCancel && $stage === FoodOrderStatus::PickedUp->value) {
            $warningKey = 'picked_up_block';
            $warningMessage = self::WARNING_MESSAGES['picked_up_block'];
        }

        $feeCollection = $cancelledBy === FoodOrderRefundService::CANCELLED_BY_USER
            ? $this->feeDues->previewCollectionMessage($order, (float) $calculation['fee'])
            : null;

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
            'refund_eta_message' => $this->refundEtaMessage($order, (float) $calculation['fee'], $feeCollection),
            'fee_collection' => $feeCollection,
            'is_paid' => (bool) $order->is_paid,
            'show_refund' => (bool) $order->is_paid,
            'driver_compensation' => $calculation['driver_compensation'],
            'store_compensation' => $calculation['store_compensation'],
            'policy_code' => $policy?->code,
        ];
    }

    /**
     * Active cancellation reason codes for the given actor (customer/store/driver).
     *
     * @return list<array{code: string, label: string, requires_note: bool, analytics_tag: string}>
     */
    public function listReasons(string $actor = 'customer'): array
    {
        return FoodCancellationReason::query()
            ->where('is_active', true)
            ->where('actor', $actor)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (FoodCancellationReason $reason) => [
                'code' => $reason->code,
                'label' => $reason->label,
                'requires_note' => (bool) $reason->requires_note,
                'analytics_tag' => $reason->analytics_tag,
            ])
            ->all();
    }

    /**
     * Compact policy snapshot for an order's cancel screen.
     *
     * @return array{can_cancel: bool, stage: string, policy: ?array, messages: array}
     */
    public function policyForOrder(FoodOrder $order): array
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

    /**
     * Execute cancel: persist cancellation, refund/fee, compensate, tear down trip.
     */
    public function executeCancel(
        FoodOrder $order,
        string $cancelledBy,
        FoodOrderStatus $statusEnum,
        ?string $reasonCode = null,
        ?string $reasonText = null,
        ?string $idempotencyKey = null
    ): FoodOrder {
        if ($order->status?->isCancelled()) {
            return $order->fresh(['store', 'items.menuItem', 'user']) ?? $order;
        }

        if ($idempotencyKey) {
            $existing = FoodOrderCancellation::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return FoodOrder::query()
                    ->with(['store', 'items.menuItem', 'user'])
                    ->findOrFail($existing->food_order_id);
            }
        }

        $quote = $this->quote($order, $cancelledBy, $reasonCode);

        if ($cancelledBy === FoodOrderRefundService::CANCELLED_BY_USER && ! $quote['can_cancel']) {
            throw ValidationException::withMessages([
                'order' => $quote['warning_message'] ?? 'This order can no longer be cancelled.',
            ]);
        }

        $policy = $this->resolvePolicy();
        $reason = $reasonCode
            ? FoodCancellationReason::query()->where('code', $reasonCode)->first()
            : null;

        if ($reason && $reason->requires_note && blank($reasonText)) {
            throw ValidationException::withMessages([
                'reason' => 'A note is required for this cancellation reason.',
            ]);
        }

        $order = DB::transaction(function () use (
            $order,
            $cancelledBy,
            $statusEnum,
            $reasonCode,
            $reasonText,
            $idempotencyKey,
            $quote,
            $policy,
            $reason
        ) {
            $notes = $order->notes;
            if ($reasonText) {
                $notes = trim(($notes ?? '')."\nCancelled: ".$reasonText);
            } elseif ($reasonCode) {
                $notes = trim(($notes ?? '')."\nCancelled: ".$reasonCode);
            }

            $cancellation = FoodOrderCancellation::query()->create([
                'food_order_id' => $order->id,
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
                'refund_channel' => null,
                'meta' => [
                    'delivery_refund' => $quote['delivery_refund'],
                    'warning_key' => $quote['warning_key'],
                ],
            ]);

            foreach ($quote['breakdown'] as $index => $line) {
                FoodCancellationFeeBreakdown::query()->create([
                    'food_order_cancellation_id' => $cancellation->id,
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

            $order = $order->fresh(['store', 'items.menuItem', 'user', 'trip']);

            $this->refunds->processRefund(
                $order,
                $cancelledBy,
                (float) $quote['fee'],
                (float) $quote['refund_amount']
            );

            if (
                $cancelledBy === FoodOrderRefundService::CANCELLED_BY_USER
                && (float) $quote['fee'] > 0
                && ! $order->is_paid
            ) {
                $collection = $this->feeDues->collectCustomerFee(
                    $order,
                    $cancellation,
                    (float) $quote['fee']
                );

                $meta = $cancellation->meta ?? [];
                $meta['fee_collection'] = $collection;
                $cancellation->update([
                    'refund_channel' => $collection['mode'] === 'wallet_debit'
                        ? 'wallet_debit'
                        : ($collection['mode'] === 'wallet_due' ? 'wallet_due' : $cancellation->refund_channel),
                    'meta' => $meta,
                ]);
            }

            $this->maybeCompensateDriver($order, $cancellation, $quote, $cancelledBy);

            if ($cancelledBy === FoodOrderRefundService::CANCELLED_BY_DRIVER) {
                $this->cancelLinkedTripAsDriver(
                    $order,
                    $reasonCode ?? $reason?->code,
                    $reasonText
                );
            } elseif ($cancelledBy === FoodOrderRefundService::CANCELLED_BY_USER) {
                $this->cancelLinkedTrip($order);
            } else {
                // Store / admin / auto must always tear down the linked trip.
                $this->cancelLinkedTripAsSystem(
                    $order,
                    $reasonCode ?? $reason?->code,
                    $reasonText
                );
            }

            return $order->fresh(['store', 'items.menuItem', 'user']);
        });

        app(FoodStoreNotificationService::class)->notifyCancelled($order);
        app(FoodCustomerNotificationService::class)->notifyCancelled($order);

        return $order;
    }

    /**
     * Mirror a linked taxi trip cancel into food order cancel / redispatch / failed delivery.
     */
    public function executeCancelFromTrip(FoodOrder $order, TripRequest $request): FoodOrder
    {
        if ($order->status?->isCancelled() || $order->status?->isTerminal()) {
            return $order->fresh(['store', 'items.menuItem', 'user']) ?? $order;
        }

        // Trip released for redispatch — order stays live.
        $custom = (string) ($request->custom_reason ?? '');
        if (str_starts_with($custom, 'food_redispatch:')) {
            return $order->fresh(['store', 'items.menuItem', 'user']) ?? $order;
        }

        $cancelMethod = (string) ($request->cancel_method ?? '');
        $reasonCode = $this->reasonCodeFromTrip($request);
        $reasonText = filled($request->custom_reason)
            ? (string) $request->custom_reason
            : null;

        // Automatic / no-driver (cancel_method 0): redispatch when possible; never treat as store cancel.
        if ($cancelMethod === '0' || $cancelMethod === '') {
            if (in_array($order->status, [
                FoodOrderStatus::ReadyForPickup,
                FoodOrderStatus::DriverAssigned,
                FoodOrderStatus::StoreAccepted,
                FoodOrderStatus::Preparing,
            ], true) && ! (bool) $request->is_trip_start) {
                try {
                    return app(FoodTripService::class)->redispatchAfterNoDriverFound(
                        $order,
                        'sys_no_driver',
                        $reasonText ?: 'No drivers found — redispatched'
                    );
                } catch (Throwable $e) {
                    Log::warning('Food no-driver redispatch failed; auto-cancelling order', [
                        'order_id' => $order->id,
                        'request_id' => $request->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return $this->executeCancel(
                $order,
                FoodOrderRefundService::CANCELLED_BY_AUTO,
                FoodOrderStatus::AutoCancelled,
                $reasonCode ?? 'sys_no_driver',
                $reasonText ?? 'No drivers available'
            );
        }

        if (in_array($cancelMethod, [UserType::DRIVER, '2'], true)) {
            // Post-pickup trip cancel → treat as failed delivery when food already picked up.
            if ($order->status === FoodOrderStatus::PickedUp || (bool) $request->is_trip_start) {
                return $this->executeFailedDelivery(
                    $order,
                    $reasonCode ?? 'drv_cust_unreachable',
                    $reasonText ?? 'Failed delivery from trip cancel',
                    null
                );
            }

            return $this->executeCancel(
                $order,
                FoodOrderRefundService::CANCELLED_BY_DRIVER,
                FoodOrderStatus::CancelledByDriver,
                $reasonCode ?? 'drv_other',
                $reasonText ?? 'Cancelled from trip by driver'
            );
        }

        if (in_array($cancelMethod, [UserType::USER, '1'], true)) {
            if ($order->status === FoodOrderStatus::CancelledByUser) {
                return $order;
            }

            return $this->executeCancel(
                $order,
                FoodOrderRefundService::CANCELLED_BY_USER,
                FoodOrderStatus::CancelledByUser,
                $reasonCode ?? 'cust_other',
                $reasonText ?? 'Cancelled from linked trip by user'
            );
        }

        return $this->executeCancel(
            $order,
            FoodOrderRefundService::CANCELLED_BY_AUTO,
            FoodOrderStatus::AutoCancelled,
            $reasonCode ?? 'sys_trip_cancel',
            $reasonText ?? 'Cancelled from linked trip (system)'
        );
    }

    /**
     * Post-pickup failed delivery: withhold delivery fee, credit driver delivery share.
     */
    public function executeFailedDelivery(
        FoodOrder $order,
        ?string $reasonCode = null,
        ?string $reasonText = null,
        ?string $idempotencyKey = null
    ): FoodOrder {
        if ($order->status === FoodOrderStatus::FailedDelivery || $order->status?->isCancelled()) {
            return $order->fresh(['store', 'items.menuItem', 'user']) ?? $order;
        }

        if ($order->status !== FoodOrderStatus::PickedUp) {
            throw ValidationException::withMessages([
                'order' => 'Failed delivery is only available after the food has been picked up.',
            ]);
        }

        if ($idempotencyKey) {
            $existing = FoodOrderCancellation::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return FoodOrder::query()
                    ->with(['store', 'items.menuItem', 'user'])
                    ->findOrFail($existing->food_order_id);
            }
        }

        $reasonCode = $reasonCode ?: 'drv_cust_unreachable';
        $deliveryFee = round((float) ($order->delivery_fee ?? 0), 2);
        $driverShare = $this->resolveDriverDeliveryShare($order);
        $paidAmount = round((float) $order->total_price, 2);
        $refundAmount = $order->is_paid
            ? max(0, round($paidAmount - $deliveryFee, 2))
            : 0.0;

        $order = DB::transaction(function () use (
            $order,
            $reasonCode,
            $reasonText,
            $idempotencyKey,
            $deliveryFee,
            $driverShare,
            $refundAmount,
            $paidAmount
        ) {
            $reason = FoodCancellationReason::query()->where('code', $reasonCode)->first();

            $notes = $order->notes;
            if ($reasonText) {
                $notes = trim(($notes ?? '')."\nFailed delivery: ".$reasonText);
            } elseif ($reasonCode) {
                $notes = trim(($notes ?? '')."\nFailed delivery: ".$reasonCode);
            }

            $cancellation = FoodOrderCancellation::query()->create([
                'food_order_id' => $order->id,
                'cancelled_by' => FoodOrderRefundService::CANCELLED_BY_DRIVER,
                'stage' => FoodOrderStatus::PickedUp->value,
                'reason_id' => $reason?->id,
                'reason_code' => $reasonCode,
                'reason_text' => $reasonText,
                'policy_id' => $this->resolvePolicy()?->id,
                'idempotency_key' => $idempotencyKey,
                'chargeable_base' => $deliveryFee,
                'customer_fee' => $deliveryFee,
                'refund_amount' => $refundAmount,
                'driver_compensation' => $driverShare,
                'store_compensation' => 0,
                'platform_amount' => round(max(0, $deliveryFee - $driverShare), 2),
                'refund_channel' => $order->is_paid ? 'partial' : 'wallet_due',
                'meta' => [
                    'outcome' => 'fail_delivery',
                    'warning_key' => 'failed_delivery',
                    'paid_total' => $paidAmount,
                ],
            ]);

            FoodCancellationFeeBreakdown::query()->create([
                'food_order_cancellation_id' => $cancellation->id,
                'label' => 'Delivery fee (not refunded)',
                'code' => 'customer_fee',
                'amount' => $deliveryFee,
                'party' => 'platform',
                'sort_order' => 0,
            ]);

            if ($order->is_paid) {
                FoodCancellationFeeBreakdown::query()->create([
                    'food_order_cancellation_id' => $cancellation->id,
                    'label' => 'Refund amount',
                    'code' => 'refund_amount',
                    'amount' => $refundAmount,
                    'party' => 'customer',
                    'sort_order' => 10,
                ]);
            }

            $order->update([
                'status' => FoodOrderStatus::FailedDelivery,
                'cancelled_at' => now(),
                'cancellation_stage' => FoodOrderStatus::PickedUp->value,
                'cancellation_reason_code' => $reasonCode,
                'notes' => $notes,
                'cancellation_fee' => $deliveryFee,
            ]);

            $order = $order->fresh(['store', 'items.menuItem', 'user', 'trip']);

            if ($order->is_paid) {
                $this->refunds->processRefund(
                    $order,
                    FoodOrderRefundService::CANCELLED_BY_DRIVER,
                    $deliveryFee,
                    $refundAmount
                );
            } elseif ($deliveryFee > 0) {
                $collection = $this->feeDues->collectCustomerFee($order, $cancellation, $deliveryFee);
                $meta = $cancellation->meta ?? [];
                $meta['fee_collection'] = $collection;
                $cancellation->update([
                    'refund_channel' => $collection['mode'] === 'wallet_debit' ? 'wallet_debit' : 'wallet_due',
                    'meta' => $meta,
                ]);
            }

            $this->creditDriverCompensation(
                $order,
                $cancellation,
                $driverShare,
                FoodOrderRefundService::CANCELLED_BY_DRIVER
            );

            $this->cancelLinkedTripAsDriver($order, $reasonCode, $reasonText);

            return $order->fresh(['store', 'items.menuItem', 'user']);
        });

        app(FoodStoreNotificationService::class)->notifyCancelled($order);
        app(FoodCustomerNotificationService::class)->notifyCancelled($order);

        return $order;
    }

    /**
     * Extract structured food reason code from trip custom_reason / reason fields.
     */
    private function reasonCodeFromTrip(TripRequest $request): ?string
    {
        $custom = (string) ($request->custom_reason ?? '');
        if (str_starts_with($custom, 'food_reason:')) {
            return substr($custom, strlen('food_reason:')) ?: null;
        }

        // Prefer structured reason when client passes code in cancellation reason relation.
        if (! empty($request->reason) && is_string($request->reason) && str_starts_with($request->reason, 'drv_')) {
            return $request->reason;
        }

        return null;
    }

    /** Driver delivery-fee share from order columns or platform percent setting. */
    private function resolveDriverDeliveryShare(FoodOrder $order): float
    {
        $share = (float) ($order->delivery_fee_driver_amount ?? 0);
        if ($share > 0) {
            return round($share, 2);
        }

        $deliveryFee = (float) ($order->delivery_fee ?? 0);

        return app(StoreEarningsService::class)
            ->computeDeliveryFeeSplit($deliveryFee)['driver'];
    }

    /** Thin wrapper to credit driver compensation from a failed-delivery amount. */
    private function creditDriverCompensation(
        FoodOrder $order,
        FoodOrderCancellation $cancellation,
        float $amount,
        string $cancelledBy
    ): void {
        $this->maybeCompensateDriver($order, $cancellation, [
            'driver_compensation' => $amount,
        ], $cancelledBy);
    }

    /**
     * Cancel the linked trip as the driver and clear Firebase request nodes.
     */
    public function cancelLinkedTripAsDriver(
        FoodOrder $order,
        ?string $reasonCode = null,
        ?string $reasonText = null
    ): void {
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
            'custom_reason' => $reasonText
                ?: ($reasonCode ? 'food_reason:'.$reasonCode : 'food_outcome:fail_or_cancel'),
        ]);

        $this->clearFirebaseTrip($trip, $order, 'driver');
    }

    /**
     * Cancel the linked trip as the customer and clear Firebase request nodes.
     */
    public function cancelLinkedTrip(FoodOrder $order): void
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
            'cancel_method' => UserType::USER,
            'cancelled_at' => now(),
        ]);

        $this->clearFirebaseTrip($trip, $order, 'user');
    }

    /**
     * System / store / admin cancel — tears down the linked trip without attributing to user/driver.
     */
    public function cancelLinkedTripAsSystem(
        FoodOrder $order,
        ?string $reasonCode = null,
        ?string $reasonText = null
    ): void {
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
            'custom_reason' => $reasonText
                ?: ($reasonCode ? 'food_system:'.$reasonCode : 'food_system:order_cancelled'),
        ]);

        $this->clearFirebaseTrip($trip, $order, 'system');
    }

    /**
     * Mark Firebase request cancelled and remove request/SOS/meta nodes.
     */
    private function clearFirebaseTrip(TripRequest $trip, FoodOrder $order, string $by): void
    {
        try {
            $firebase = app(Database::class);
            $payload = ['is_cancelled' => true];
            if ($by === 'user') {
                $payload['cancelled_by_user'] = true;
            } elseif ($by === 'driver') {
                $payload['cancelled_by_driver'] = true;
            } else {
                $payload['cancelled_by_system'] = true;
            }
            $firebase->getReference('requests/'.$trip->id)->update($payload);
            $firebase->getReference('requests/'.$trip->id)->remove();
            $firebase->getReference('SOS/'.$trip->id)->remove();
            $firebase->getReference('request-meta/'.$trip->id)->remove();
            $firebase->getReference('bid-meta/'.$trip->id)->remove();
        } catch (Throwable $e) {
            Log::warning('Food cancel: failed to clear firebase trip data', [
                'order_id' => $order->id,
                'request_id' => $trip->id,
                'by' => $by,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Internal fee/refund/compensation quote used by public quote() and executeCancel().
     *
     * @return array{
     *     fee: float,
     *     refund_amount: float,
     *     delivery_refund: float,
     *     chargeable_base: float,
     *     breakdown: list<array{label: string, code: string, amount: float, party?: string}>,
     *     warning_key: ?string,
     *     driver_compensation: float,
     *     store_compensation: float
     * }
     */
    private function calculateQuote(
        FoodOrder $order,
        string $stage,
        string $cancelledBy,
        ?FoodCancellationPolicy $policy
    ): array {
        $paidAmount = round((float) $order->total_price, 2);
        $deliveryFee = round((float) ($order->delivery_fee ?? 0), 2);
        $chargeableBase = $this->chargeableBase($order);

        $nonCustomer = in_array($cancelledBy, [
            FoodOrderRefundService::CANCELLED_BY_STORE,
            FoodOrderRefundService::CANCELLED_BY_DRIVER,
            FoodOrderRefundService::CANCELLED_BY_ADMIN,
            FoodOrderRefundService::CANCELLED_BY_AUTO,
        ], true);

        if ($nonCustomer) {
            $deliveryRefund = $order->is_paid ? $deliveryFee : 0.0;
            $fee = 0.0;
            $refundAmount = $order->is_paid ? $paidAmount : 0.0;
            $warningKey = null;

            $rule = $this->findFeeRule($policy, $stage, $cancelledBy);
            if ($rule && $order->is_paid) {
                $warningKey = $rule->warning_key;
                $deliveryRefund = round($deliveryFee * ((float) $rule->delivery_refund_pct / 100), 2);
                $nonRefundableDelivery = round($deliveryFee - $deliveryRefund, 2);
                $refundAmount = max(0, round($paidAmount - $nonRefundableDelivery, 2));
            } elseif ($rule) {
                $warningKey = $rule->warning_key;
            }

            return [
                'fee' => 0.0,
                'refund_amount' => $refundAmount,
                'delivery_refund' => $deliveryRefund,
                'chargeable_base' => $chargeableBase,
                'breakdown' => $this->buildBreakdown(
                    0.0,
                    $refundAmount,
                    $deliveryRefund,
                    $paidAmount,
                    (bool) $order->is_paid
                ),
                'warning_key' => $warningKey,
                'driver_compensation' => $this->driverCompensationAmount($order, $stage, $cancelledBy, $policy),
                'store_compensation' => $this->storeCompensationAmount($stage, $cancelledBy, $policy),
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
                'breakdown' => $this->buildBreakdown(
                    0.0,
                    $refundAmount,
                    $deliveryRefund,
                    $paidAmount,
                    (bool) $order->is_paid
                ),
                'warning_key' => 'free_cancel',
                'driver_compensation' => $this->driverCompensationAmount($order, $stage, $cancelledBy, $policy),
                'store_compensation' => 0.0,
            ];
        }

        $rule = $this->findFeeRule($policy, $stage, $cancelledBy);
        $fee = 0.0;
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

        $deliveryRefund = $order->is_paid
            ? round($deliveryFee * ($deliveryRefundPct / 100), 2)
            : 0.0;
        $nonRefundableDelivery = $order->is_paid
            ? round($deliveryFee - $deliveryRefund, 2)
            : 0.0;
        $refundAmount = $order->is_paid
            ? max(0, round($paidAmount - $fee - $nonRefundableDelivery, 2))
            : 0.0;

        return [
            'fee' => $fee,
            'refund_amount' => $refundAmount,
            'delivery_refund' => $deliveryRefund,
            'chargeable_base' => $chargeableBase,
            'breakdown' => $this->buildBreakdown(
                $fee,
                $refundAmount,
                $deliveryRefund,
                $paidAmount,
                (bool) $order->is_paid
            ),
            'warning_key' => $warningKey,
            'driver_compensation' => $this->driverCompensationAmount($order, $stage, $cancelledBy, $policy),
            'store_compensation' => 0.0,
        ];
    }

    /** Order base after promo/offer discounts — basis for percent cancellation fees. */
    private function chargeableBase(FoodOrder $order): float
    {
        $base = (float) ($order->base_price ?? 0);
        $promo = (float) ($order->promo_discount_amount ?? 0);
        $offer = (float) ($order->offer_discount_amount ?? 0);
        $discount = (float) ($order->discount ?? 0);

        if ($promo > 0 || $offer > 0) {
            return max(0, round($base - $promo - $offer, 2));
        }

        return max(0, round($base - $discount, 2));
    }

    /** True while still inside free-cancel or soft-after-accept windows. */
    private function isInFreeWindow(FoodOrder $order, string $stage, ?FoodCancellationPolicy $policy): bool
    {
        $freeSeconds = (int) ($policy?->free_cancel_seconds
            ?: (get_settings('food_cancel_free_seconds') ?: 90));
        $softSeconds = (int) ($policy?->soft_after_accept_seconds
            ?: (get_settings('food_cancel_soft_after_accept_seconds') ?: 120));

        if ($stage === 'pending_payment') {
            return true;
        }

        if ($stage === 'placed') {
            if (! $order->created_at) {
                return true;
            }

            return $order->created_at->diffInSeconds(now()) <= $freeSeconds;
        }

        if ($stage === FoodOrderStatus::StoreAccepted->value && $order->updated_at) {
            return $order->updated_at->diffInSeconds(now()) <= $softSeconds;
        }

        return false;
    }

    /** Match an active fee rule for stage + cancelled_by on the policy. */
    private function findFeeRule(
        ?FoodCancellationPolicy $policy,
        string $stage,
        string $cancelledBy
    ): ?FoodCancellationFeeRule {
        if (! $policy) {
            return null;
        }

        return $policy->feeRules
            ->first(fn (FoodCancellationFeeRule $rule) => $rule->stage === $stage
                && $rule->cancelled_by === $cancelledBy
                && $rule->is_active);
    }

    /** Fee amount from a rule (fixed, multiplier, or percent of chargeable base). */
    private function feeFromRule(FoodCancellationFeeRule $rule, float $chargeableBase): float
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

    /** Stage-multiplier fallback when no policy fee rule exists. */
    private function fallbackFee(float $chargeableBase, string $stage): float
    {
        $baseFee = $this->baseSettingFee($chargeableBase);
        $multiplier = self::STAGE_MULTIPLIERS[$stage] ?? 1.0;

        return max(0, round($baseFee * $multiplier, 2));
    }

    /** Platform food_cancellation_fee setting as fixed or percent of base. */
    private function baseSettingFee(float $chargeableBase): float
    {
        $setting = (float) (get_settings('food_cancellation_fee') ?: 0);
        $type = (int) (get_settings('food_cancellation_fee_type') ?: 0);

        if ($setting <= 0) {
            return 0.0;
        }

        return $type === 1
            ? round($chargeableBase * ($setting / 100), 2)
            : round($setting, 2);
    }

    /** Default warning_key when quoting without a matching fee rule. */
    private function fallbackWarningKey(string $stage): ?string
    {
        return match ($stage) {
            'store_accepted' => 'accepted_warning',
            'preparing' => 'preparing_warning',
            'ready_for_pickup' => 'ready_warning',
            'driver_assigned' => 'driver_assigned_warning',
            'driver_arrived_restaurant' => 'driver_arrived_warning',
            'picked_up' => 'picked_up_block',
            default => 'free_cancel',
        };
    }

    /** Driver compensation amount from policy/settings for assigned/arrived stages. */
    private function driverCompensationAmount(
        FoodOrder $order,
        string $stage,
        string $cancelledBy,
        ?FoodCancellationPolicy $policy
    ): float {
        if (! in_array($cancelledBy, [
            FoodOrderRefundService::CANCELLED_BY_USER,
            FoodOrderRefundService::CANCELLED_BY_STORE,
            FoodOrderRefundService::CANCELLED_BY_ADMIN,
        ], true)) {
            return 0.0;
        }

        $hasDriver = (bool) ($order->request_id || $order->status === FoodOrderStatus::DriverAssigned
            || $stage === 'driver_arrived_restaurant'
            || $stage === FoodOrderStatus::DriverAssigned->value);

        if (! $hasDriver && ! in_array($stage, ['driver_assigned', 'driver_arrived_restaurant'], true)) {
            return 0.0;
        }

        if ($stage === 'driver_arrived_restaurant') {
            return (float) ($policy?->driver_comp_arrived
                ?: (get_settings('food_cancel_driver_comp_arrived') ?: 40));
        }

        if ($stage === FoodOrderStatus::DriverAssigned->value || $order->status === FoodOrderStatus::DriverAssigned) {
            return (float) ($policy?->driver_comp_assigned
                ?: (get_settings('food_cancel_driver_comp_assigned') ?: 20));
        }

        return 0.0;
    }

    /** Store compensation placeholder (currently always zero). */
    private function storeCompensationAmount(
        string $stage,
        string $cancelledBy,
        ?FoodCancellationPolicy $policy
    ): float {
        return 0.0;
    }

    /**
     * Line items shown in cancel quote / cancellation fee breakdown UI.
     *
     * @return list<array{label: string, code: string, amount: float, party?: string}>
     */
    private function buildBreakdown(
        float $fee,
        float $refundAmount,
        float $deliveryRefund,
        float $paidAmount,
        bool $isPaid = true
    ): array {
        $rows = [
            [
                'label' => 'Cancellation fee',
                'code' => 'customer_fee',
                'amount' => $fee,
                'party' => 'platform',
            ],
        ];

        if (! $isPaid) {
            return $rows;
        }

        return [
            [
                'label' => 'Order total paid',
                'code' => 'paid_total',
                'amount' => $paidAmount,
                'party' => 'customer',
            ],
            ...$rows,
            [
                'label' => 'Delivery refund',
                'code' => 'delivery_refund',
                'amount' => $deliveryRefund,
                'party' => 'customer',
            ],
            [
                'label' => 'Refund amount',
                'code' => 'refund_amount',
                'amount' => $refundAmount,
                'party' => 'customer',
            ],
        ];
    }

    /** Customer-facing refund timing or unpaid fee-due message for quote UI. */
    private function refundEtaMessage(FoodOrder $order, float $fee = 0, ?array $feeCollection = null): string
    {
        if (! $order->is_paid) {
            if ($feeCollection['message'] ?? null) {
                return (string) $feeCollection['message'];
            }

            if ($fee > 0) {
                return sprintf(
                    'Cancellation fee of %s will be due on your wallet. Cash on delivery will be blocked until cleared.',
                    number_format($fee, 2, '.', '')
                );
            }

            return 'No payment was captured for this order.';
        }

        $opt = (int) ($order->payment_opt ?? 0);

        return match ($opt) {
            2 => 'Wallet refund is usually instant.',
            1 => 'Card refunds typically take 5–7 business days.',
            default => 'If any amount was paid, refund timing depends on the payment method.',
        };
    }

    /** Create compensation row and credit driver wallet when quote includes driver_compensation. */
    private function maybeCompensateDriver(
        FoodOrder $order,
        FoodOrderCancellation $cancellation,
        array $quote,
        string $cancelledBy
    ): void {
        $amount = (float) ($quote['driver_compensation'] ?? 0);
        if ($amount <= 0) {
            return;
        }

        $order->loadMissing('trip');
        $driverId = $order->trip?->driver_id;
        if (! $driverId) {
            return;
        }

        $compensation = FoodCompensation::query()->create([
            'food_order_id' => $order->id,
            'food_order_cancellation_id' => $cancellation->id,
            'party' => 'driver',
            'party_id' => (string) $driverId,
            'amount' => $amount,
            'status' => 'pending',
            'remarks' => WalletRemarks::FOOD_CANCEL_DRIVER_COMP,
            'meta' => ['cancelled_by' => $cancelledBy, 'stage' => $cancellation->stage],
        ]);

        try {
            $driver = Driver::query()->find($driverId);
            if (! $driver) {
                $compensation->update(['status' => 'failed', 'meta' => array_merge($compensation->meta ?? [], [
                    'error' => 'driver_not_found',
                ])]);

                return;
            }

            $wallet = $driver->driverWallet;
            if (! $wallet) {
                $wallet = $driver->driverWallet()->create([
                    'amount_added' => 0,
                    'amount_balance' => 0,
                    'amount_spent' => 0,
                ]);
            }

            $wallet->amount_added += $amount;
            $wallet->amount_balance += $amount;
            $wallet->save();

            $driver->driverWalletHistory()->create([
                'amount' => $amount,
                'transaction_id' => $order->id,
                'remarks' => WalletRemarks::FOOD_CANCEL_DRIVER_COMP,
                'request_id' => $order->request_id,
                'is_credit' => true,
            ]);

            $compensation->update([
                'status' => 'credited',
                'credited_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Food cancel: driver compensation credit failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            $compensation->update([
                'status' => 'failed',
                'meta' => array_merge($compensation->meta ?? [], ['error' => $e->getMessage()]),
            ]);
        }
    }

    /**
     * Auto-cancel orders whose no-driver hold window has elapsed (after search was exhausted).
     */
    public function cancelExhaustedNoDriverOrders(): int
    {
        $holdMinutes = max((int) (get_settings('food_no_driver_hold_minutes') ?: 30), 1);
        $cutoff = now()->subMinutes($holdMinutes);
        $cancelled = 0;

        $terminal = array_map(
            static fn (FoodOrderStatus $status) => $status->value,
            array_filter(FoodOrderStatus::cases(), static fn (FoodOrderStatus $status) => $status->isTerminal())
        );

        FoodOrder::query()
            ->whereNotNull('driver_search_exhausted_at')
            ->where('driver_search_exhausted_at', '<=', $cutoff)
            ->whereNotIn('status', $terminal)
            ->where('status', '!=', FoodOrderStatus::DriverAssigned->value)
            ->where(function ($query) {
                $query->whereNull('request_id')
                    ->orWhereDoesntHave('trip', function ($trip) {
                        $trip->whereNotNull('driver_id')
                            ->where(function ($active) {
                                $active->whereNull('is_cancelled')
                                    ->orWhere('is_cancelled', false)
                                    ->orWhere('is_cancelled', 0);
                            });
                    });
            })
            ->orderBy('id')
            ->chunkById(50, function ($chunk) use (&$cancelled) {
                foreach ($chunk as $order) {
                    try {
                        $this->executeCancel(
                            $order,
                            FoodOrderRefundService::CANCELLED_BY_AUTO,
                            FoodOrderStatus::AutoCancelled,
                            'sys_no_driver',
                            'No drivers available after hold timeout'
                        );
                        $cancelled++;
                    } catch (Throwable $e) {
                        Log::warning('Failed to auto-cancel exhausted no-driver food order', [
                            'order_id' => $order->id,
                            'message' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $cancelled;
    }
}
