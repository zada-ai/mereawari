<?php

namespace Modules\FoodDelivery\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Support\FoodGeo;

/**
 * @group Food-Service-Home-Feed
 *
 * The dish shelves on the customer's food Home: quick bites, deals, desserts, and the restaurants the customer ordered
 * from before. Every dish only ever shows when it can be ordered right now: available and active, from an approved,
 * active restaurant that is open and delivers to the customer. Nothing here changes how ordering works; it only reads.
 */
class FoodHomeFeedService
{
    /** Candidates read per shelf before the open-hours check and the per-restaurant cap thin them out. */
    private const CANDIDATES = 60;

    /** One restaurant's menu must not fill a whole shelf. */
    public const PER_STORE = 2;

    /** "Quick bites" are ready within this many minutes. */
    public const QUICK_MINS = 20;

    /** Order statuses that count as "the customer received it" for popularity and Order Again. */
    public const DELIVERED = ['delivered', 'rated'];

    /** A menu category whose name contains one of these is the sweet shelf (desserts, ice cream, cakes, bakery...). Plain "sweet" is left out: "Sweet Pongal" is a breakfast, not a dessert. */
    public const SWEET_WORDS = ['dessert', 'sweets', 'ice cream', 'icecream', 'cake', 'bakery', 'pastr', 'brownie'];

    /** Price after the dish's own discount, and the discount as a share of the base price. */
    private const FINAL_SQL = "case when food_menu_items.discount_type = 'percentage' then food_menu_items.base_price * (1 - food_menu_items.discount / 100.0) when food_menu_items.discount_type = 'fixed' then food_menu_items.base_price - food_menu_items.discount else food_menu_items.base_price end";

    private const PCT_SQL = "case when food_menu_items.base_price > 0 and food_menu_items.discount > 0 and food_menu_items.discount_type = 'percentage' then food_menu_items.discount / 100.0 when food_menu_items.base_price > 0 and food_menu_items.discount > 0 and food_menu_items.discount_type = 'fixed' then food_menu_items.discount * 1.0 / food_menu_items.base_price else 0 end";

    public function __construct(private readonly StoreDiscoveryService $discovery)
    {
    }

    /** Dishes ready fast: the quickest first, then the better sellers. */
    public function quickBites(array $location, int $limit = 8): Collection
    {
        $mins = 'coalesce(nullif(food_menu_items.preparation_time_mins, 0), food_stores.preparation_time_mins)';

        return $this->shelf(
            $this->nearby($location)->whereRaw("{$mins} > 0 and {$mins} <= ?", [self::QUICK_MINS])->orderByRaw("{$mins} asc")->orderByDesc('sold')->orderBy('food_menu_items.name'),
            $limit
        );
    }

    /** Dishes with a real discount: the biggest first, then the better sellers. */
    public function deals(array $location, int $limit = 8): Collection
    {
        return $this->shelf(
            $this->nearby($location)->whereRaw('('.self::PCT_SQL.') > 0')->orderByDesc('discount_pct')->orderByDesc('sold')->orderBy('food_menu_items.name'),
            $limit
        );
    }

    /** Dishes from dessert-like menu categories, best sellers first. */
    public function sweetTooth(array $location, int $limit = 8): Collection
    {
        return $this->shelf(
            $this->nearby($location)
                ->join('food_menu_categories', 'food_menu_categories.id', '=', 'food_menu_items.food_menu_category_id')
                ->where(function (Builder $q) {
                    foreach (self::SWEET_WORDS as $word) {
                        $q->orWhereRaw('lower(food_menu_categories.name) like ?', ['%'.$word.'%']);
                    }
                })
                ->orderByDesc('sold')->orderBy('food_menu_items.name'),
            $limit
        );
    }

    /**
     * Restaurants this customer ordered from before, most recent first, one row each, only those that can take an
     * order right now. Each row has the restaurant, how many days ago the last delivered order was, and its dishes.
     *
     * @return Collection<int, array{store: FoodStore, days_ago: int, items: list<string>}>
     */
    public function orderAgain(array $location, int $userId, int $limit = 6): Collection
    {
        $last = DB::table('food_orders as o')
            ->where('o.user_id', $userId)
            ->whereIn('o.status', self::DELIVERED)
            ->groupBy('o.food_store_id')
            ->selectRaw('o.food_store_id as store_id, max(o.created_at) as last_at')
            ->orderByDesc('last_at')
            ->limit(20)
            ->get();
        if ($last->isEmpty()) {
            return collect();
        }

        $stores = $this->servingStores($location)->whereIn('food_stores.id', $last->pluck('store_id')->all())->get()->filter(fn (FoodStore $s) => $this->discovery->isOpenNow($s))->keyBy('id');
        $rows = $last->filter(fn ($r) => $stores->has($r->store_id))->take($limit)->values();
        if ($rows->isEmpty()) {
            return collect();
        }

        // The dish names of each restaurant's latest delivered order.
        $names = [];
        foreach ($rows as $r) {
            $orderId = DB::table('food_orders')->where('user_id', $userId)->where('food_store_id', $r->store_id)->whereIn('status', self::DELIVERED)->orderByDesc('created_at')->value('id');
            $names[$r->store_id] = $orderId === null ? [] : DB::table('food_order_items as i')
                ->join('food_menu_items as m', 'm.id', '=', 'i.food_menu_item_id')
                ->where('i.food_order_id', $orderId)->orderBy('i.id')->limit(3)->pluck('m.name')->all();
        }

        return $rows->map(fn ($r) => [
            'store' => $stores[$r->store_id],
            'days_ago' => (int) floor(abs(\Carbon\Carbon::parse($r->last_at)->startOfDay()->diffInDays(now()->startOfDay()))),
            'items' => $names[$r->store_id] ?? [],
        ]);
    }

    /** JSON shape of one dish for the customer app. */
    public function present(MenuItem $item): array
    {
        $base = (float) $item->base_price;
        $final = (float) ($item->getAttribute('final_price') ?? $base);
        $final = round(max($final, 0), 2);

        return [
            'id' => (int) $item->id,
            'name' => (string) $item->name,
            'image_url' => $item->image_url,
            'food_type' => $item->food_type,
            'has_variants' => (bool) $item->has_variants,
            'base_price' => $base,
            'price' => $final,
            'save' => round(max($base - $final, 0), 2),
            'discount_pct' => (int) round(((float) $item->getAttribute('discount_pct')) * 100),
            'prep_mins' => (int) ($item->preparation_time_mins ?: ($item->store?->preparation_time_mins ?? 0)),
            'store' => $item->store ? ['id' => (int) $item->store->id, 'name' => (string) $item->store->name, 'logo_url' => $item->store->logo_url] : null,
        ];
    }

    /** JSON shape of one Order Again row. */
    public function presentOrderAgain(array $row): array
    {
        $s = $row['store'];

        return [
            'store' => ['id' => (int) $s->id, 'name' => (string) $s->name, 'logo_url' => $s->logo_url, 'banner_url' => $s->banner_url, 'rating' => $s->rating !== null ? round((float) $s->rating, 1) : null],
            'days_ago' => $row['days_ago'],
            'items' => $row['items'],
        ];
    }

    /** Available dishes from restaurants that deliver here, with units sold, final price and discount share as columns. */
    private function nearby(array $location): Builder
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $radius = (float) (get_settings('food_default_delivery_radius_km') ?: 5);
        $haversine = FoodGeo::haversineSql('food_stores.latitude', 'food_stores.longitude');
        $delivered = implode(',', array_fill(0, count(self::DELIVERED), '?'));

        return MenuItem::query()
            ->select('food_menu_items.*')
            ->selectRaw("(select coalesce(sum(oi.quantity), 0) from food_order_items oi join food_orders o on o.id = oi.food_order_id where oi.food_menu_item_id = food_menu_items.id and o.status in ({$delivered})) as sold", self::DELIVERED)
            ->selectRaw('('.self::FINAL_SQL.') as final_price')
            ->selectRaw('('.self::PCT_SQL.') as discount_pct')
            ->join('food_stores', 'food_stores.id', '=', 'food_menu_items.food_store_id')
            ->whereNull('food_stores.deleted_at')
            ->where('food_menu_items.active', true)
            ->where('food_menu_items.is_available', true)
            ->where('food_stores.approve', true)
            ->where('food_stores.active', true)
            ->where('food_stores.is_open', true)
            ->whereNotNull('food_stores.latitude')
            ->whereNotNull('food_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(food_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $radius])
            ->with(['store:id,name,slug,logo,rating,preparation_time_mins,is_open,service_location_id', 'store.serviceLocation:id,timezone']);
    }

    /** Restaurants that are approved, active, open and in range (the open-hours check is applied by the caller). */
    private function servingStores(array $location): Builder
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $radius = (float) (get_settings('food_default_delivery_radius_km') ?: 5);
        $haversine = FoodGeo::haversineSql('food_stores.latitude', 'food_stores.longitude');

        return FoodStore::query()
            ->select('food_stores.*')
            ->where('food_stores.approve', true)
            ->where('food_stores.active', true)
            ->where('food_stores.is_open', true)
            ->whereNotNull('food_stores.latitude')
            ->whereNotNull('food_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(food_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $radius])
            ->with(['timings', 'serviceLocation:id,timezone']);
    }

    /** Run a shelf query: read candidates, keep restaurants open right now, cap per restaurant, take the limit. */
    private function shelf(Builder $query, int $limit): Collection
    {
        $perStore = [];

        return $query->limit(self::CANDIDATES)->get()
            ->filter(fn (MenuItem $m) => $m->store && $this->discovery->isOpenNow($m->store))
            ->filter(function (MenuItem $m) use (&$perStore) {
                $perStore[$m->food_store_id] = ($perStore[$m->food_store_id] ?? 0) + 1;

                return $perStore[$m->food_store_id] <= self::PER_STORE;
            })
            ->take($limit)
            ->values();
    }
}
