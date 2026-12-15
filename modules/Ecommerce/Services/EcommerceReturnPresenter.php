<?php

namespace Modules\Ecommerce\Services;

use Modules\Ecommerce\Enums\EcommerceReturnStatus as Status;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-ReturnPresenter
 *
 * JSON shapes of a return for the customer and for the seller. The customer sees their pickup code until the parcel
 * is collected; the seller sees the receive code only once it is on its way, and never the customer's contact data.
 */
class EcommerceReturnPresenter
{
    /** @return array<string, mixed> */
    public function customer(EcommerceReturnRequest $r): array
    {
        $r->loadMissing(['items.orderItem', 'subOrder']);

        return [
            'id' => $r->id,
            'return_no' => $r->return_no,
            'order_id' => $r->ecommerce_order_id,
            'sub_order_id' => $r->ecommerce_sub_order_id,
            'sub_order_no' => $r->subOrder?->sub_order_no,
            'status' => $r->status->value,
            'status_label' => $r->status->label(),
            'reason_code' => $r->reason_code,
            'reason_note' => $r->reason_note,
            'fault' => $r->fault,
            'photos' => $this->photoUrls($r),
            'items' => $this->lines($r),
            'refund' => $this->refund($r),
            'pickup_code' => in_array($r->status, [Status::Approved, Status::PickupScheduled], true) ? $r->pickup_code : null,
            'driver_name' => $r->driver_name,
            'waiting_since' => $r->pickup_unavailable_at?->toIso8601String(),
            'reject_reason' => $r->reject_reason,
            'answer_by' => $r->status === Status::Requested ? $r->decide_by?->toIso8601String() : null,
            'appeal_until' => $r->status === Status::Rejected && $r->rejected_at ? $r->rejected_at->copy()->addDays(EcommerceReturnService::appealDays())->toIso8601String() : null,
            'can_cancel' => $r->status->customerCanCancel(),
            'can_appeal' => $r->status === Status::Rejected && $r->rejected_at && now()->lessThanOrEqualTo($r->rejected_at->copy()->addDays(EcommerceReturnService::appealDays())),
            'created_at' => $r->created_at?->toIso8601String(),
            'picked_up_at' => $r->picked_up_at?->toIso8601String(),
            'received_at' => $r->received_at?->toIso8601String(),
            'refunded_at' => $r->refunded_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function seller(EcommerceReturnRequest $r): array
    {
        $r->loadMissing(['items.orderItem', 'subOrder', 'order']);

        return [
            'id' => $r->id,
            'return_no' => $r->return_no,
            'sub_order_id' => $r->ecommerce_sub_order_id,
            'sub_order_no' => $r->subOrder?->sub_order_no,
            'status' => $r->status->value,
            'status_label' => $r->status->label(),
            'reason_code' => $r->reason_code,
            'reason_note' => $r->reason_note,
            'fault' => $r->fault,
            'photos' => $this->photoUrls($r),
            'customer_name' => $r->order?->contact_name,
            'items' => $this->lines($r),
            'refund_amount' => $r->refund_amount,
            // What leaves the seller's earnings when this return is accepted.
            'seller_debit' => round((float) $r->seller_debit + (float) $r->seller_shipping_debit, 2),
            'answer_by' => $r->status === Status::Requested ? $r->decide_by?->toIso8601String() : null,
            'driver_name' => $r->driver_name,
            'receive_code' => in_array($r->status, [Status::Approved, Status::PickupScheduled, Status::PickedUp], true) ? $r->receive_code : null,
            'dispute_note' => $r->dispute_note,
            'auto_release_at' => $r->status === Status::Received ? $r->auto_release_at?->toIso8601String() : null,
            'created_at' => $r->created_at?->toIso8601String(),
            'received_at' => $r->received_at?->toIso8601String(),
            'can_approve' => $r->status === Status::Requested,
            'can_reject' => $r->status === Status::Requested && $r->fault === 'customer',
            'can_accept' => $r->status === Status::Received,
            'can_report_problem' => $r->status === Status::Received,
        ];
    }

    /**
     * What the customer may still return from a delivered share, with the window per line.
     *
     * @return array<string, mixed>
     */
    public function options(EcommerceSubOrder $sub, EcommerceReturnService $service): array
    {
        $eligibility = collect($service->eligibility($sub))->keyBy('item_id');

        return [
            'sub_order_id' => $sub->id,
            'sub_order_no' => $sub->sub_order_no,
            'items' => $sub->items->map(fn ($i) => [
                'id' => $i->id,
                'name' => $i->product_name,
                'label' => $i->variant_label,
                'image_url' => $i->image,
                'unit_price' => $i->unit_price,
                'quantity' => $i->quantity,
                'returnable' => $eligibility[$i->id]['returnable'],
                'remaining' => $eligibility[$i->id]['remaining'],
                'deadline' => $eligibility[$i->id]['deadline'],
                'not_returnable_reason' => $eligibility[$i->id]['reason'],
            ])->all(),
            'reasons' => [
                ['code' => 'defective', 'label' => 'Defective or not working', 'fault' => 'seller', 'needs_photo' => true],
                ['code' => 'damaged', 'label' => 'Arrived damaged', 'fault' => 'seller', 'needs_photo' => true],
                ['code' => 'wrong_item', 'label' => 'Wrong item sent', 'fault' => 'seller', 'needs_photo' => true],
                ['code' => 'not_as_described', 'label' => 'Not as described', 'fault' => 'seller', 'needs_photo' => true],
                ['code' => 'changed_mind', 'label' => 'Changed my mind', 'fault' => 'customer', 'needs_photo' => false],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function quote(array $plan): array
    {
        return [
            'fault' => $plan['fault'],
            'items_refund' => $plan['items_refund'],
            'tax_refund' => $plan['tax_refund'],
            'handling_refund' => $plan['handling_refund'],
            'shipping_refund' => $plan['shipping_refund'],
            'return_shipping_charge' => $plan['return_shipping_charge'],
            'refund_amount' => $plan['refund_amount'],
            'whole_share' => $plan['whole_share'],
            'needs_seller_approval' => $plan['fault'] === 'customer' && ! $plan['support_review'],
            'needs_support_review' => (bool) $plan['support_review'],
        ];
    }

    /** @return array<string, mixed> */
    private function refund(EcommerceReturnRequest $r): array
    {
        return [
            'items' => $r->items_refund,
            'tax' => $r->tax_refund,
            'handling' => $r->handling_refund,
            'shipping' => $r->shipping_refund,
            'return_shipping_charge' => $r->return_shipping_charge,
            'total' => $r->refund_amount,
            'paid' => $r->status === Status::Refunded,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function lines(EcommerceReturnRequest $r): array
    {
        return $r->items->map(fn ($l) => [
            'item_id' => $l->ecommerce_sub_order_item_id,
            'name' => $l->orderItem?->product_name,
            'label' => $l->orderItem?->variant_label,
            'image_url' => $l->orderItem?->image,
            'quantity' => $l->quantity,
            'line_amount' => $l->line_amount,
        ])->all();
    }

    /** @return array<int, string> */
    private function photoUrls(EcommerceReturnRequest $r): array
    {
        return array_map(fn ($p) => str_starts_with((string) $p, 'http') ? $p : asset('storage/uploads/ecommerce/returns/'.$p), $r->photos ?? []);
    }
}
