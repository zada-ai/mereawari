<?php

namespace Modules\Pharmacy\Services;

use App\Models\Admin\Setting;
use App\Models\Request\Request as RideRequest;
use App\Models\ThirdPartySetting;
use Carbon\Carbon;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Enums\PharmacyOrderType;
use Modules\Pharmacy\Models\PharmacyOrder;

/**
 * Builds admin pharmacy-order invoice payloads. Delegates driver-earnings math to
 * PharmacyOrderAdminDetailPresenter::earningsSplit() rather than recomputing it.
 */
class PharmacyOrderInvoicePresenter
{
    public function __construct(
        private readonly PharmacyOrderAdminDetailPresenter $detail,
    ) {
    }

    /**
     * Whether the order is completed enough for customer invoices.
     */
    public function isCompleted(PharmacyOrder $order): bool
    {
        $status = $order->status instanceof PharmacyOrderStatus
            ? $order->status
            : PharmacyOrderStatus::tryFrom((string) $order->status);

        return in_array($status, [PharmacyOrderStatus::Delivered, PharmacyOrderStatus::Rated], true);
    }

    /**
     * Delivery orders (or any order with a linked trip) can issue a customer invoice when completed.
     */
    public function canDownloadCustomerInvoice(PharmacyOrder $order): bool
    {
        if (! $this->isCompleted($order)) {
            return false;
        }

        $type = $order->type instanceof PharmacyOrderType
            ? $order->type
            : PharmacyOrderType::tryFrom((string) $order->type);

        return $type === PharmacyOrderType::Delivery || filled($order->request_id);
    }

    /**
     * Driver invoice when customer invoice is allowed and a completed trip exists.
     */
    public function canDownloadDriverInvoice(PharmacyOrder $order, ?RideRequest $trip = null): bool
    {
        if (! $this->canDownloadCustomerInvoice($order) || blank($order->request_id)) {
            return false;
        }

        $trip ??= RideRequest::query()->find($order->request_id);

        return (bool) ($trip?->is_completed);
    }

    /**
     * Shared invoice view model for customer and driver Blade templates.
     *
     * @return array<string, mixed>
     */
    public function build(PharmacyOrder $order, ?RideRequest $trip = null): array
    {
        $order->loadMissing(['store', 'user', 'items.product']);

        if ($trip === null && $order->request_id) {
            $trip = RideRequest::query()
                ->with(['driverDetail', 'requestBill'])
                ->find($order->request_id);
        }

        $driver = $trip?->driverDetail;

        $completedAt = $order->settlement_finalized_at
            ?? $trip?->completed_at
            ?? $order->updated_at;

        $items = $order->items->map(function ($line) {
            $name = $line->product?->name ?? 'Item';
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

        // Pharmacy has no offer-discount concept (no store offers apply their own
        // discount separately from a promo) — the discount sum is intentionally
        // just order discount + promo discount, not a truncated copy of Food's.
        $discount = (float) ($order->discount ?? 0) + (float) ($order->promo_discount_amount ?? 0);

        $earnings = $this->detail->earningsSplit($order, $trip, $driver);
        $netDriverShare = (float) ($earnings['driver']['net_driver_earnings'] ?? 0);
        $grossDriver = (float) ($earnings['driver']['gross_driver_share'] ?? 0);
        $platformShare = (float) ($earnings['driver']['platform_delivery_share'] ?? 0);
        $adminFromDriver = (float) ($earnings['driver']['admin_commission_from_driver'] ?? 0);
        $tips = (float) ($earnings['driver']['driver_tips'] ?? 0);

        return [
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status?->value ?? (string) $order->status,
            'status_label' => $order->status?->label() ?? (string) $order->status,
            'order_type' => $order->type?->value ?? (string) $order->type,
            'order_channel' => $order->channel?->value ?? (string) $order->channel,
            'created_at' => $order->created_at?->toDateTimeString(),
            'formatted_completed_at' => $completedAt
                ? Carbon::parse($completedAt)->timezone(config('app.timezone'))->format('M j, Y - h:i A')
                : null,
            'customer_name' => $order->customer_name ?: ($order->user?->name ?? 'Customer'),
            'customer_mobile' => $order->customer_mobile ?: ($order->user?->mobile ?? ''),
            'customer_email' => $order->user?->email ?? '',
            'store_name' => $order->store?->name ?? 'Store',
            'store_address' => $order->store?->address ?? '',
            'store_phone' => $order->store?->user?->mobile ?? '',
            'delivery_address' => $order->delivery_address,
            'notes' => $order->notes,
            'items' => $items,
            'base_price' => (float) $order->base_price,
            'delivery_fee' => (float) $order->delivery_fee,
            'service_tax' => (float) $order->service_tax,
            'convenience_fee' => (float) $order->convenience_fee,
            'discount' => $discount,
            'total_price' => (float) $order->total_price,
            'store_net_amount' => (float) ($order->store_net_amount ?? $order->store_price ?? 0),
            'admin_commission_amount' => (float) ($order->admin_commission_amount ?? 0),
            'delivery_fee_driver_amount' => $netDriverShare,
            'delivery_fee_driver_gross' => $grossDriver,
            'delivery_fee_platform_amount' => $platformShare,
            'admin_commission_from_driver' => $adminFromDriver,
            'driver_tips' => $tips,
            'driver_total_with_tips' => round($netDriverShare + $tips, 2),
            'payment_method' => $order->payment_method?->value ?? (string) $order->payment_method,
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
     * Logo + mail config used by Blade invoices.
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
