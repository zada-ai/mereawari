<?php

namespace Modules\Pharmacy\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Support\PharmacyGeo;

/**
 * @group Pharmacy-Service-Home-Feed
 *
 * The product shelves on the customer's pharmacy Home: what is popular nearby, what to look at next, the last
 * delivered order ready to reorder, and the product categories stocked nearby. Every shelf only ever contains
 * medicines that can be bought right now: from an approved, active, open store that delivers to the customer, and in
 * stock. Nothing here changes how ordering works; it only reads.
 */
class PharmacyHomeFeedService
{
    /** Candidates read per shelf before the open-hours check and the per-store cap thin them out. */
    private const CANDIDATES = 60;

    /** One store's catalogue must not fill a whole shelf. */
    public const PER_STORE = 2;

    /** Order statuses that count as "the customer received it" for popularity, recommendations and reorder. */
    public const DELIVERED = ['delivered', 'rated'];

    public function __construct(private readonly StoreDiscoveryService $discovery)
    {
    }

    /**
     * Best sellers nearby: units delivered, then the bigger discount.
     *
     * @param  array{lat: float, lng: float}  $location
     * @return Collection<int, PharmacyProduct>
     */
    public function popular(array $location, int $limit = 6): Collection
    {
        return $this->shelf($this->nearby($location)->orderByDesc('sold')->orderByDesc('discount_pct')->orderBy('pharmacy_products.name'), $limit);
    }

    /**
     * "Recommended for you": products from the categories the customer already buys, not bought in the last 30 days.
     * Without a history (or signed out) it is the next best sellers after the popular shelf, so the two never repeat.
     *
     * @param  array{lat: float, lng: float}  $location
     * @return Collection<int, PharmacyProduct>
     */
    public function recommended(array $location, ?int $userId, int $limit = 6): Collection
    {
        $popularIds = $this->popular($location, $limit)->pluck('id')->all();

        $categories = [];
        $recent = [];
        if ($userId !== null) {
            $rows = DB::table('pharmacy_order_items as i')
                ->join('pharmacy_orders as o', 'o.id', '=', 'i.pharmacy_order_id')
                ->join('pharmacy_products as p', 'p.id', '=', 'i.pharmacy_product_id')
                ->where('o.user_id', $userId)
                ->whereIn('o.status', self::DELIVERED)
                ->orderByDesc('o.id')
                ->limit(100)
                ->get(['p.id as product_id', 'p.pharmacy_category_id as category_id', 'o.created_at']);
            $categories = $rows->pluck('category_id')->filter()->unique()->values()->all();
            $cutoff = now()->subDays(30);
            $recent = $rows->filter(fn ($r) => $r->created_at !== null && $r->created_at >= $cutoff->toDateTimeString())->pluck('product_id')->all();
        }

        if ($categories !== []) {
            $own = $this->shelf(
                $this->nearby($location)->whereIn('pharmacy_products.pharmacy_category_id', $categories)->whereNotIn('pharmacy_products.id', $recent)->orderByDesc('sold')->orderBy('pharmacy_products.name'),
                $limit + count($popularIds)
            )->reject(fn ($p) => in_array($p->id, $popularIds, true))->take($limit)->values();
            if ($own->isNotEmpty()) {
                return $own;
            }
        }

        return $this->shelf($this->nearby($location)->orderByDesc('sold')->orderBy('pharmacy_products.name'), $limit + count($popularIds))
            ->reject(fn ($p) => in_array($p->id, $popularIds, true))
            ->take($limit)
            ->values();
    }

    /**
     * The customer's last delivered order, as long as something in it can still be bought from the same store now.
     *
     * @param  array{lat: float, lng: float}  $location
     * @return array<string, mixed>|null
     */
    public function reorder(array $location, int $userId): ?array
    {
        $order = PharmacyOrder::query()
            ->where('user_id', $userId)
            ->whereIn('status', self::DELIVERED)
            ->with(['items.product', 'store'])
            ->orderByDesc('id')
            ->first();
        $store = $order?->store;
        if (! $order || ! $store || ! $this->storeServes($store, $location)) {
            return null;
        }

        $items = $order->items
            ->filter(fn ($i) => $i->product && $i->product->active && $i->product->in_stock)
            ->map(fn ($i) => ['product_id' => (int) $i->pharmacy_product_id, 'name' => (string) $i->product->name, 'quantity' => max(1, (int) $i->quantity), 'requires_prescription' => (bool) $i->product->requires_prescription])
            ->values();
        if ($items->isEmpty()) {
            return null;
        }

        return [
            'order_id' => $order->id,
            'store' => ['id' => $store->id, 'name' => $store->name],
            'ordered_days_ago' => (int) floor(abs($order->created_at->copy()->startOfDay()->diffInDays(now()->startOfDay()))),
            'items' => $items->all(),
            'unavailable_count' => $order->items->count() - $items->count(),
            'requires_prescription' => $items->contains(fn ($i) => $i['requires_prescription']),
        ];
    }

    /**
     * What is stocked nearby, by product category name (the same name in several stores counts once).
     *
     * @param  array{lat: float, lng: float}  $location
     * @return list<array{name: string, count: int}>
     */
    public function healthNeeds(array $location, int $limit = 8): array
    {
        $rows = $this->nearby($location)
            ->join('pharmacy_categories as c', 'c.id', '=', 'pharmacy_products.pharmacy_category_id')
            ->whereNull('c.deleted_at')
            ->where('c.active', true)
            ->reorder()
            ->selectRaw('lower(c.name) as key_name, min(c.name) as name, count(*) as total')
            ->groupBy(DB::raw('lower(c.name)'))
            ->orderByDesc('total')
            ->orderBy('key_name')
            ->limit($limit)
            ->get();

        return $rows->map(fn ($r) => ['name' => (string) $r->name, 'count' => (int) $r->total])->values()->all();
    }

    /**
     * Available products from stores that deliver here, with units sold and the discount percent as sort columns.
     *
     * @param  array{lat: float, lng: float}  $location
     */
    private function nearby(array $location): Builder
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $radius = (float) (get_settings('pharmacy_default_delivery_radius_km') ?: 10);
        $haversine = PharmacyGeo::haversineSql('pharmacy_stores.latitude', 'pharmacy_stores.longitude');
        $placeholders = implode(',', array_fill(0, count(self::DELIVERED), '?'));

        return PharmacyProduct::query()
            ->select('pharmacy_products.*')
            ->selectRaw("(select coalesce(sum(oi.quantity), 0) from pharmacy_order_items oi join pharmacy_orders o on o.id = oi.pharmacy_order_id where oi.pharmacy_product_id = pharmacy_products.id and o.status in ({$placeholders})) as sold", self::DELIVERED)
            ->selectRaw('case when pharmacy_products.discount_price is not null and pharmacy_products.price > 0 and pharmacy_products.discount_price < pharmacy_products.price then (pharmacy_products.price - pharmacy_products.discount_price) * 1.0 / pharmacy_products.price else 0 end as discount_pct')
            ->join('pharmacy_stores', 'pharmacy_stores.id', '=', 'pharmacy_products.pharmacy_store_id')
            ->whereNull('pharmacy_stores.deleted_at')
            ->where('pharmacy_products.active', true)
            ->where('pharmacy_products.is_available', true)
            ->where('pharmacy_products.stock_qty', '>', 0)
            ->where('pharmacy_stores.approve', true)
            ->where('pharmacy_stores.active', true)
            ->where('pharmacy_stores.is_open', true)
            ->whereNotNull('pharmacy_stores.latitude')
            ->whereNotNull('pharmacy_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(pharmacy_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $radius])
            ->with(['store:id,name,slug,logo,rating,preparation_time_mins,is_open,service_location_id', 'store.serviceLocation:id,timezone']);
    }

    /** Run a shelf query: read candidates, keep stores that are open right now, cap per store, take the limit. */
    private function shelf(Builder $query, int $limit): Collection
    {
        $perStore = [];

        return $query->limit(self::CANDIDATES)->get()
            ->filter(fn (PharmacyProduct $p) => $p->store && $this->discovery->isOpenNow($p->store))
            ->filter(function (PharmacyProduct $p) use (&$perStore) {
                $perStore[$p->pharmacy_store_id] = ($perStore[$p->pharmacy_store_id] ?? 0) + 1;

                return $perStore[$p->pharmacy_store_id] <= self::PER_STORE;
            })
            ->take($limit)
            ->values();
    }

    private function storeServes($store, array $location): bool
    {
        if (! $store->approve || ! $store->active || ! $store->is_open || $store->latitude === null || $store->longitude === null) {
            return false;
        }
        $radius = (float) ($store->delivery_radius_km ?: (get_settings('pharmacy_default_delivery_radius_km') ?: 10));

        return PharmacyGeo::distanceKm((float) $location['lat'], (float) $location['lng'], (float) $store->latitude, (float) $store->longitude) <= $radius
            && $this->discovery->isOpenNow($store);
    }
}
