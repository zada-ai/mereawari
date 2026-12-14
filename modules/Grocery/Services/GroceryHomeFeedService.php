<?php

namespace Modules\Grocery\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Support\GroceryGeo;

/**
 * @group Grocery-Service-Home-Feed
 *
 * The product shelves on the customer's grocery Home: today's deals, what was recently added, best sellers, and what
 * the customer bought before. Every shelf only ever contains
 * groceries that can be bought right now: from an approved, active, open store that delivers to the customer, and in
 * stock. Nothing here changes how ordering works; it only reads.
 */
class GroceryHomeFeedService
{
    /** Candidates read per shelf before the open-hours check and the per-store cap thin them out. */
    private const CANDIDATES = 60;

    /** One store's catalogue must not fill a whole shelf. */
    public const PER_STORE = 2;

    /** A real discount: a lower price than the shelf price. */
    private const DISCOUNTED_SQL = 'grocery_products.discount_price is not null and grocery_products.price > 0 and grocery_products.discount_price < grocery_products.price';

    /** Units delivered of the product (the delivered statuses are bound by the caller). */
    private static function soldSql(): string
    {
        $placeholders = implode(',', array_fill(0, count(self::DELIVERED), '?'));

        return "select coalesce(sum(oi.quantity), 0) from grocery_order_items oi join grocery_orders o on o.id = oi.grocery_order_id where oi.grocery_product_id = grocery_products.id and o.status in ({$placeholders})";
    }

    /** A product counts as recently added for this many days. */
    public const FRESH_DAYS = 14;

    /** Order statuses that count as "the customer received it" for popularity, recommendations and reorder. */
    public const DELIVERED = ['delivered', 'rated'];

    public function __construct(private readonly StoreDiscoveryService $discovery)
    {
    }

    /**
     * Today's deals: the biggest discounts first, then the better sellers. A deal needs a real discount.
     *
     * @param  array{lat: float, lng: float}  $location
     * @return Collection<int, GroceryProduct>
     */
    public function deals(array $location, int $limit = 6): Collection
    {
        return $this->shelf(
            $this->nearby($location)->whereRaw(self::DISCOUNTED_SQL)->orderByDesc('discount_pct')->orderByDesc('sold')->orderBy('grocery_products.name'),
            $limit
        );
    }

    /** When "today's deals" end: the end of the day in the server's time zone (what the countdown counts to). */
    public function dealsEndAt(): \Carbon\CarbonInterface
    {
        return now()->endOfDay();
    }

    /**
     * Recently added to the shelves of stores nearby, newest first.
     *
     * @param  array{lat: float, lng: float}  $location
     * @return Collection<int, GroceryProduct>
     */
    public function freshPicks(array $location, int $limit = 6): Collection
    {
        return $this->shelf(
            $this->nearby($location)->where('grocery_products.created_at', '>=', now()->subDays(self::FRESH_DAYS))->orderByDesc('grocery_products.created_at')->orderBy('grocery_products.name'),
            $limit
        );
    }

    /**
     * Best sellers nearby: only products that have actually been delivered to someone count as essentials.
     *
     * @param  array{lat: float, lng: float}  $location
     * @return Collection<int, GroceryProduct>
     */
    public function dailyEssentials(array $location, int $limit = 6): Collection
    {
        return $this->shelf(
            $this->nearby($location)->whereRaw('('.self::soldSql().') > 0', self::DELIVERED)->orderByDesc('sold')->orderBy('grocery_products.name'),
            $limit
        );
    }

    /**
     * What this customer bought before, newest purchase first, one row per product, only what can be bought again
     * right now. Each row carries the product and how many days ago it was last bought.
     *
     * @param  array{lat: float, lng: float}  $location
     * @return Collection<int, array{product: GroceryProduct, days_ago: int}>
     */
    public function buyAgain(array $location, int $userId, int $limit = 8): Collection
    {
        $last = DB::table('grocery_order_items as i')
            ->join('grocery_orders as o', 'o.id', '=', 'i.grocery_order_id')
            ->where('o.user_id', $userId)
            ->whereIn('o.status', self::DELIVERED)
            ->groupBy('i.grocery_product_id')
            ->selectRaw('i.grocery_product_id as product_id, max(o.created_at) as last_at')
            ->orderByDesc('last_at')
            ->limit(40)
            ->get();
        if ($last->isEmpty()) {
            return collect();
        }

        $lastAt = $last->pluck('last_at', 'product_id');
        $products = $this->shelf(
            $this->nearby($location)->whereIn('grocery_products.id', $last->pluck('product_id')->all()),
            100,
            capPerStore: false
        )->keyBy('id');

        return $last
            ->map(fn ($row) => $products->has($row->product_id) ? ['product' => $products[$row->product_id], 'days_ago' => (int) floor(abs(\Carbon\Carbon::parse($row->last_at)->startOfDay()->diffInDays(now()->startOfDay())))] : null)
            ->filter()
            ->take($limit)
            ->values();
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
        $radius = (float) (get_settings('grocery_default_delivery_radius_km') ?: 10);
        $haversine = GroceryGeo::haversineSql('grocery_stores.latitude', 'grocery_stores.longitude');
        return GroceryProduct::query()
            ->select('grocery_products.*')
            ->selectRaw('('.self::soldSql().') as sold', self::DELIVERED)
            ->selectRaw('case when '.self::DISCOUNTED_SQL.' then (grocery_products.price - grocery_products.discount_price) * 1.0 / grocery_products.price else 0 end as discount_pct')
            ->join('grocery_stores', 'grocery_stores.id', '=', 'grocery_products.grocery_store_id')
            ->whereNull('grocery_stores.deleted_at')
            ->where('grocery_products.active', true)
            ->where('grocery_products.is_available', true)
            ->where('grocery_products.stock_qty', '>', 0)
            ->where('grocery_stores.approve', true)
            ->where('grocery_stores.active', true)
            ->where('grocery_stores.is_open', true)
            ->whereNotNull('grocery_stores.latitude')
            ->whereNotNull('grocery_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(grocery_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $radius])
            ->with(['store:id,name,slug,logo,rating,preparation_time_mins,is_open,service_location_id', 'store.serviceLocation:id,timezone']);
    }

    /** Run a shelf query: read candidates, keep stores that are open right now, cap per store, take the limit. */
    private function shelf(Builder $query, int $limit, bool $capPerStore = true): Collection
    {
        $perStore = [];

        return $query->limit(self::CANDIDATES)->get()
            ->filter(fn (GroceryProduct $p) => $p->store && $this->discovery->isOpenNow($p->store))
            ->filter(function (GroceryProduct $p) use (&$perStore, $capPerStore) {
                if (! $capPerStore) {
                    return true;
                }
                $perStore[$p->grocery_store_id] = ($perStore[$p->grocery_store_id] ?? 0) + 1;

                return $perStore[$p->grocery_store_id] <= self::PER_STORE;
            })
            ->take($limit)
            ->values();
    }

    private function storeServes($store, array $location): bool
    {
        if (! $store->approve || ! $store->active || ! $store->is_open || $store->latitude === null || $store->longitude === null) {
            return false;
        }
        $radius = (float) ($store->delivery_radius_km ?: (get_settings('grocery_default_delivery_radius_km') ?: 10));

        return GroceryGeo::distanceKm((float) $location['lat'], (float) $location['lng'], (float) $store->latitude, (float) $store->longitude) <= $radius
            && $this->discovery->isOpenNow($store);
    }
}
