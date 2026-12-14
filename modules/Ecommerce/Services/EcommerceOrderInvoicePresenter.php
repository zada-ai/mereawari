<?php

namespace Modules\Ecommerce\Services;

use App\Models\Admin\Setting;
use App\Models\ThirdPartySetting;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * Builds the marketplace invoices from the order and its seller shares, never recomputing money: every figure is the
 * one the checkout stored. The customer invoice has a section per delivered share; the seller copy is one share and also
 * shows the commission and the seller's net. Refunds are the shares' own refunded amount, so invoice total minus refunds
 * is what the customer finally paid.
 */
class EcommerceOrderInvoicePresenter
{
    public const CUSTOMER = 'customer';

    public const SELLER = 'seller';

    /** An invoice is for goods that were delivered; cancelled, rejected, unpaid and in-flight shares are not invoiced. */
    public function invoiceable(EcommerceSubOrder $share): bool
    {
        return $share->status === Status::Delivered;
    }

    /** @return array<string, mixed>|null null when nothing on the order has been delivered yet */
    public function build(EcommerceOrder $order, string $type, ?int $shareId = null): ?array
    {
        $order->loadMissing(['subOrders.store:id,name,address,city', 'subOrders.items', 'user:id,name,mobile,email']);

        $shares = $order->subOrders
            ->filter(fn (EcommerceSubOrder $s) => $this->invoiceable($s))
            ->when($type === self::SELLER, fn ($c) => $c->filter(fn (EcommerceSubOrder $s) => $s->id === $shareId))
            ->values();

        if ($shares->isEmpty()) {
            return null;
        }

        $sections = $shares->map(fn (EcommerceSubOrder $s) => $this->section($s, $type))->all();
        $sum = fn (string $key) => round(array_sum(array_column($sections, $key)), 2);

        return [
            'type' => $type,
            'currency_symbol' => get_settings('currency_symbol') ?: '₹',
            'order_no' => $order->order_no,
            'placed_at' => $order->placed_at?->format('d M Y, H:i'),
            'delivered_at' => $shares->max('delivered_at')?->format('d M Y, H:i'),
            'customer' => ['name' => $order->contact_name, 'mobile' => $order->contact_phone, 'email' => $order->user?->email, 'address' => $order->delivery_address],
            'payment_method' => (string) $order->payment_method,
            'is_paid' => (bool) $order->is_paid,
            'sections' => $sections,
            'totals' => [
                'items' => $sum('items_total'), 'tax' => $sum('tax_total'), 'shipping' => $sum('shipping_fee'), 'handling' => $sum('handling_fee'), 'platform_fee' => $sum('platform_fee'), 'discount' => $sum('discount_total'), 'promo_code' => $order->promo_code,
                'total' => $sum('total'), 'refunded' => $sum('refunded'), 'net' => round($sum('total') - $sum('refunded'), 2),
            ],
            // Only shares that are not on this invoice (still on their way, cancelled...) make the order total differ.
            'partial' => $shares->count() < $order->subOrders->count(),
        ];
    }

    /** @return array{0: mixed, 1: array<string, mixed>} */
    public function branding(): array
    {
        return [Setting::where('name', 'logo')->first(), ThirdPartySetting::where('module', 'mail_config')->pluck('value', 'name')->toArray()];
    }

    private function section(EcommerceSubOrder $s, string $type): array
    {
        $section = [
            'sub_order_no' => $s->sub_order_no,
            'seller' => ['name' => $s->store?->name, 'address' => trim(($s->store?->address ?? '').' '.($s->store?->city ?? ''))],
            'items' => $s->items->map(fn ($i) => [
                'name' => $i->product_name, 'variant' => $i->variant_label, 'sku' => $i->sku, 'quantity' => $i->quantity,
                'unit_price' => $i->unit_price, 'tax' => $i->tax_amount, 'line_total' => $i->line_total,
            ])->all(),
            'items_total' => $s->items_total, 'tax_total' => $s->tax_total, 'shipping_fee' => $s->shipping_fee, 'handling_fee' => $s->handling_fee, 'platform_fee' => $s->platform_fee, 'discount_total' => $s->discount_total,
            'total' => $s->total, 'refunded' => (float) $s->refunded_amount,
        ];

        if ($type === self::SELLER) {
            $section['commission'] = $s->commission_amount;
            $section['seller_net'] = $s->seller_net;
        }

        return $section;
    }
}
