<?php

namespace Modules\Courier\Services;

use App\Models\Admin\Setting;
use App\Models\ThirdPartySetting;
use Carbon\Carbon;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Invoice
 *
 * The printable customer invoice and driver statement for a delivered job (admin download), in the same shape the
 * Food and Grocery invoices use.
 */
class CourierInvoicePresenter
{
    public function canDownloadCustomerInvoice(CourierOrder $order): bool
    {
        return $order->status === CourierOrderStatus::Completed->value;
    }

    public function canDownloadDriverInvoice(CourierOrder $order): bool
    {
        return $this->canDownloadCustomerInvoice($order) && $order->claimed_by_driver_id !== null;
    }

    /** @return array<string, mixed> */
    public function build(CourierOrder $order): array
    {
        $order->loadMissing(['user', 'driver', 'stops', 'parcels.category.translations', 'returnOf:id,order_no']);

        $doneAt = $order->stops->whereNotNull('completed_at')->max('completed_at') ?? $order->updated_at;
        $pickup = $order->stops->firstWhere('type', 'pickup');
        $tip = $order->tip_status === 'paid' || $order->tip_status === 'held' ? (float) $order->tip_amount : 0.0;

        return [
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'is_return' => $order->isReturnJob(),
            'return_of_no' => $order->isReturnJob() ? $order->returnOf?->order_no : null,
            'service_level' => $order->service_level,
            'created_at' => $order->created_at?->toDateTimeString(),
            'formatted_completed_at' => $doneAt ? Carbon::parse($doneAt)->timezone(config('app.timezone'))->format('M j, Y - h:i A') : null,
            'customer_name' => $order->user?->name ?? ($pickup?->contact_name ?: 'Customer'),
            'customer_mobile' => $order->user?->mobile ?? ($pickup?->contact_mobile ?: ''),
            'customer_email' => $order->user?->email ?? '',
            'driver_name' => $order->driver?->name,
            'driver_mobile' => $order->driver?->mobile,
            'distance_km' => (float) $order->distance_km,
            'stops' => $order->stops->sortBy('sequence')->map(fn ($s) => [
                'type' => $s->type,
                'address' => $s->address,
                'contact' => $s->contact_name,
                'done' => $s->status === 'completed',
            ])->values()->all(),
            'parcels' => $order->parcels->map(fn ($p) => [
                'description' => $p->description ?: 'Parcel',
                'category' => $p->category?->translated('en')['name'] ?? null,
                'delivered' => $p->status === 'delivered',
            ])->values()->all(),
            'base_fare' => (float) $order->base_fare,
            'distance_fare' => (float) $order->distance_fare,
            'extra_stop_fare' => (float) $order->extra_stop_fare,
            'size_fare' => (float) $order->size_fare,
            'surcharge' => (float) $order->surcharge,
            'discount' => (float) $order->discount,
            'promo_code' => $order->promo_code,
            'service_tax' => (float) $order->service_tax,
            'total_price' => (float) $order->total_price,
            'tip' => $tip,
            'partial_refund' => $order->partial_refund_status === 'paid' ? (float) $order->partial_refund_amount : 0.0,
            'cod_amount' => (float) $order->cod_amount,
            'cod_collected' => (bool) $order->cod_collected,
            'payment_method' => (string) $order->payment_method,
            'payer' => $order->payer,
            'is_paid' => (bool) $order->is_paid,
            // Driver statement
            'driver_amount' => (float) $order->driver_amount,
            'platform_amount' => (float) $order->platform_amount,
            'driver_total_with_tip' => round((float) $order->driver_amount + $tip, 2),
            'currency_symbol' => $this->currencySymbol(),
        ];
    }

    /** @return array{0: \App\Models\Admin\Setting|null, 1: array<string, mixed>} logo and mail config for the template */
    public function branding(): array
    {
        try {
            $logo = Setting::where('name', 'logo')->first();
            $invoice = ThirdPartySetting::where('module', 'mail_config')->pluck('value', 'name')->toArray();
        } catch (\Throwable) {
            return [null, []];
        }

        return [$logo, $invoice];
    }

    private function currencySymbol(): string
    {
        try {
            return (string) (get_settings('currency_symbol') ?: '₹');
        } catch (\Throwable) {
            return '₹';
        }
    }
}
