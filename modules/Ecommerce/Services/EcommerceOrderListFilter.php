<?php

namespace Modules\Ecommerce\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;

/**
 * @group Ecommerce-Service-OrderListFilter
 *
 * Search and filters for "My orders": text (order number, package number, product name, seller name), status groups
 * (on the way / delivered / cancelled / returned, any of them) and time (last 30 days, one calendar year, or
 * everything before a year; any of them). An order is in a status group when ANY of its packages is, so an order with
 * one package delivered and one on its way shows under both.
 */
class EcommerceOrderListFilter
{
    public const STATUS_GROUPS = ['on_the_way', 'delivered', 'cancelled', 'returned'];

    /** Packages that have not arrived and are not over. */
    private const ON_THE_WAY = [
        Status::PendingPayment, Status::Placed, Status::SellerConfirmed, Status::Packed, Status::AwaitingCourier,
        Status::CourierAssigned, Status::OutForDelivery, Status::CourierUnavailable,
    ];

    private const CANCELLED = [Status::Cancelled, Status::SellerRejected, Status::Expired];

    private const RETURNED = [Status::DeliveryFailed, Status::ReturningToSeller, Status::ReturnedToSeller];

    /**
     * @param  array{q?: ?string, status?: array<int, string>, period?: array<int, string>}  $filters
     */
    public function apply(Builder $query, array $filters, ?CarbonImmutable $now = null): Builder
    {
        $now ??= CarbonImmutable::now();

        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $like = '%'.addcslashes(mb_substr($q, 0, 60), '\\%_').'%';
            $query->where(fn (Builder $w) => $w
                ->where('order_no', 'like', $like)
                ->orWhereHas('subOrders', fn (Builder $s) => $s
                    ->where('sub_order_no', 'like', $like)
                    ->orWhereHas('items', fn (Builder $i) => $i->where('product_name', 'like', $like))
                    ->orWhereHas('store', fn (Builder $st) => $st->where('name', 'like', $like))));
        }

        $groups = array_values(array_intersect($filters['status'] ?? [], self::STATUS_GROUPS));
        if ($groups !== []) {
            $query->where(function (Builder $w) use ($groups) {
                foreach ($groups as $group) {
                    $w->orWhere(fn (Builder $g) => $this->group($g, $group));
                }
            });
        }

        $ranges = array_filter(array_map(fn ($p) => $this->range((string) $p, $now), $filters['period'] ?? []));
        if ($ranges !== []) {
            $query->where(function (Builder $w) use ($ranges) {
                foreach ($ranges as [$from, $to]) {
                    $w->orWhere(function (Builder $r) use ($from, $to) {
                        if ($from) {
                            $r->where('placed_at', '>=', $from);
                        }
                        if ($to) {
                            $r->where('placed_at', '<=', $to);
                        }
                    });
                }
            });
        }

        return $query;
    }

    private function group(Builder $query, string $group): void
    {
        $values = fn (array $statuses) => array_map(fn (Status $s) => $s->value, $statuses);

        match ($group) {
            'on_the_way' => $query->whereHas('subOrders', fn (Builder $s) => $s->whereIn('status', $values(self::ON_THE_WAY))),
            'delivered' => $query->whereHas('subOrders', fn (Builder $s) => $s->where('status', Status::Delivered->value)),
            'cancelled' => $query->whereHas('subOrders', fn (Builder $s) => $s->whereIn('status', $values(self::CANCELLED))),
            // A return request on any package, or a package that came back undelivered.
            'returned' => $query->whereHas('subOrders', fn (Builder $s) => $s->whereIn('status', $values(self::RETURNED))->orWhereHas('returns')),
        };
    }

    /**
     * "last_30_days", "year:2025" (that calendar year), "older:2025" (before 1 January of that year).
     *
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}|null
     */
    private function range(string $period, CarbonImmutable $now): ?array
    {
        if ($period === 'last_30_days') {
            return [$now->subDays(30)->startOfDay(), null];
        }
        if (preg_match('/^year:(\d{4})$/', $period, $m)) {
            $start = CarbonImmutable::create((int) $m[1], 1, 1)->startOfDay();

            return [$start, $start->endOfYear()];
        }
        if (preg_match('/^older:(\d{4})$/', $period, $m)) {
            return [null, CarbonImmutable::create((int) $m[1], 1, 1)->startOfDay()->subSecond()];
        }

        return null;
    }
}
