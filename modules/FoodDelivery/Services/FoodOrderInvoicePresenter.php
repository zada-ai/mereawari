<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Admin\Setting;
use App\Models\Request\Request as RideRequest;
use App\Models\ThirdPartySetting;
use Carbon\Carbon;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Models\FoodOrder;

/**
 * Builds admin food-order invoice payloads and action/invoice capability flags.
 */
class FoodOrderInvoicePresenter
{
    /**
     * Whether the order is completed enough for customer invoices.
     */
    public function isCompleted(FoodOrder $order): bool
    {
        $status = $order->status instanceof FoodOrderStatus
            ? $order->status
            : FoodOrderStatus::tryFrom((string) $order->status);

        return in_array($status, [FoodOrderStatus::Delivered, FoodOrderStatus::Rated], true);
    }

    /**
     * Delivery orders (or any order with a linked trip) can issue a customer invoice when completed.
     */
    public function canDownloadCustomerInvoice(FoodOrder $order): bool
    {
        if (! $this->isCompleted($order)) {
            return false;
        }

        $type = $order->order_type instanceof FoodOrderType
            ? $order->order_type
            : FoodOrderType::tryFrom((string) $order->order_type);

        return $type === FoodOrderType::Delivery || filled($order->request_id);
    }

    /**
     * Driver invoice when customer invoice is allowed and a completed trip exists.
     */
    public function canDownloadDriverInvoice(FoodOrder $order, ?RideRequest $trip = null): bool
    {
        if (! $this->canDownloadCustomerInvoice($order) || blank($order->request_id)) {
            return false;
        }

        $trip ??= RideRequest::query()->find($order->request_id);

        return (bool) ($trip?->is_completed);
    }

    /**
     * Kitchen / driver action availability for the admin detail page.
     *
     * @return array<string, bool>
     */
    public function actionFlags(FoodOrder $order): array
    {
        $status = $order->status instanceof FoodOrderStatus
            ? $order->status
            : FoodOrderStatus::from((string) $order->status);

        $terminal = $status->isTerminal();
        $canAssign = ! $terminal && in_array($status, [
            FoodOrderStatus::ReadyForPickup,
            FoodOrderStatus::DriverAssigned,
        ], true);

        return [
            'can_accept' => $status === FoodOrderStatus::Placed,
            'can_mark_preparing' => $status === FoodOrderStatus::StoreAccepted,
            'can_mark_ready' => in_array($status, [
                FoodOrderStatus::StoreAccepted,
                FoodOrderStatus::Preparing,
            ], true),
            'can_assign_driver' => $canAssign,
            'can_unassign_driver' => $canAssign && filled($order->request_id),
            'can_redispatch' => $canAssign,
            'can_cancel' => ! $terminal,
        ];
    }

    /**
     * Shared invoice view model for customer and driver Blade templates.
     *
     * @return array<string, mixed>
     */
    public function build(FoodOrder $order, ?RideRequest $trip = null): array
    {
        $order->loadMissing(['store', 'user', 'items.menuItem']);

        if ($trip === null && $order->request_id) {
            $trip = RideRequest::query()
                ->with(['driverDetail', 'requestBill'])
                ->find($order->request_id);
        }

        $completedAt = $order->settlement_finalized_at
            ?? $trip?->completed_at
            ?? $order->updated_at;

        $items = $order->items->map(function ($line) {
            $name = $line->menuItem?->name ?? 'Item';
            $qty = (int) ($line->quantity ?? 1);
            $unitPrice = (float) ($line->base_price ?? 0);
            $lineTotal = (float) ($line->price ?? ($unitPrice * $qty));

            return [
                'name' => $name,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'notes' => null,
            ];
        })->values()->all();

        $driver = $trip?->driverDetail;
        $grossDriver = (float) ($order->delivery_fee_driver_amount ?? 0);
        $platformShare = (float) ($order->delivery_fee_platform_amount ?? 0);
        $netDriverShare = app(FoodRequestBillBuilder::class)->netDriverShare($order, $driver);
        $tips = (float) ($trip?->requestBill?->tips ?? $trip?->requestBill?->driver_total_tips ?? 0);

        return [
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status?->value ?? (string) $order->status,
            'status_label' => $order->status?->label() ?? (string) $order->status,
            'order_type' => $order->order_type?->value ?? (string) $order->order_type,
            'order_channel' => $order->order_channel?->value ?? (string) $order->order_channel,
            'created_at' => $order->created_at?->toDateTimeString(),
            'formatted_completed_at' => $completedAt
                ? Carbon::parse($completedAt)->timezone(config('app.timezone'))->format('M j, Y - h:i A')
                : null,
            'customer_name' => $order->customer_name ?: ($order->user?->name ?? 'Customer'),
            'customer_mobile' => $order->customer_mobile ?: ($order->user?->mobile ?? ''),
            'customer_email' => $order->user?->email ?? '',
            'store_name' => $order->store?->name ?? 'Store',
            'store_address' => $order->store?->address ?? '',
            'store_phone' => $order->store?->phone ?? '',
            'delivery_address' => $order->delivery_address,
            'notes' => $order->notes,
            'items' => $items,
            'base_price' => (float) $order->base_price,
            'delivery_fee' => (float) $order->delivery_fee,
            'service_tax' => (float) $order->service_tax,
            'convenience_fee' => (float) $order->convenience_fee,
            'discount' => (float) ($order->discount ?? 0) + (float) ($order->promo_discount_amount ?? 0) + (float) ($order->offer_discount_amount ?? 0),
            'total_price' => (float) $order->total_price,
            'store_net_amount' => (float) ($order->store_net_amount ?? $order->store_price ?? 0),
            'admin_commission_amount' => (float) ($order->admin_commission_amount ?? 0),
            'delivery_fee_driver_amount' => $netDriverShare,
            'delivery_fee_driver_gross' => $grossDriver,
            'delivery_fee_platform_amount' => $platformShare,
            'admin_commission_from_driver' => round(max(0, $grossDriver - $netDriverShare), 2),
            'driver_tips' => $tips,
            'driver_total_with_tips' => round($netDriverShare + $tips, 2),
            'payment_method' => $order->payment_method?->value ?? (string) $order->payment_method,
            'payment_opt' => $order->payment_opt,
            'is_paid' => (bool) $order->is_paid,
            'request_id' => $order->request_id,
            'request_number' => $trip?->request_number,
            'driver_name' => $trip?->driverDetail?->name,
            'driver_mobile' => $trip?->driverDetail?->mobile,
            'pick_address' => $trip?->pick_address,
            'drop_address' => $trip?->drop_address,
            'currency_symbol' => $trip?->requested_currency_symbol
                ?? get_settings('currency_symbol')
                ?? '₹',
        ];
    }

    /**
     * Logo + mail config used by Blade invoices (taxi parity).
     *
     * @return array{0: \App\Models\Admin\Setting|null, 1: array<string, mixed>}
     */
    public function branding(): array
    {
        $logo = Setting::where('name', 'logo')->first();
        $invoice = ThirdPartySetting::where('module', 'mail_config')->pluck('value', 'name')->toArray();

        return [$logo, $invoice];
    }
}
