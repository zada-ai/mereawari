<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\EcommerceBanner;
use Modules\Ecommerce\Models\EcommerceBrand;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus;
use Modules\Ecommerce\Models\EcommerceStore;

/**
 * @group Ecommerce-Service-Discovery
 *
 * What a customer can see: products of sellers that are live, open and serve the customer's zone,
 * whose product, category and at least one variant are active. Every public read goes through
 * {@see visibleProducts()} so the visibility rules live in one place.
 *
 * With no zone (location unknown, or outside every service zone) nothing is visible.
 */
class EcommerceDiscoveryService
{
    public const MAX_PER_PAGE = 50;

    /** Home rails: how many products each shows. */
    private const HOME_RAIL_SIZE = 8;

    /** How long a zone's trending ranking is reused (ids only - price and stock are always read fresh). */
    private const TRENDING_TTL_SECONDS = 300;

    /** Sub-order statuses that count as a real sale when ranking what is trending. */
    private const SOLD_STATUSES = [
        EcommerceSubOrderStatus::Placed,
        EcommerceSubOrderStatus::SellerConfirmed,
        EcommerceSubOrderStatus::Packed,
        EcommerceSubOrderStatus::AwaitingCourier,
        EcommerceSubOrderStatus::CourierAssigned,
        EcommerceSubOrderStatus::OutForDelivery,
        EcommerceSubOrderStatus::Delivered,
    ];

    /** @var Collection<int, EcommerceCategory>|null */
    private ?Collection $categories = null;

    // ------------------------------------------------------------ visibility

    /** @return Builder<EcommerceProduct> */
    public function visibleProducts(?string $zoneId): Builder
    {
        $query = EcommerceProduct::query()->where('ecommerce_products.status', EcommerceProduct::STATUS_ACTIVE);

        if ($zoneId === null) {
            return $query->whereRaw('1 = 0');
        }

        $inactiveCategories = $this->inactiveCategoryIds();

        return $query
            ->whereHas('store', fn ($q) => $q
                ->where('approve', true)
                ->where('active', true)
                ->where('is_open', true)
                ->where('zone_id', $zoneId))
            ->whereHas('variants', fn ($q) => $q->where('is_active', true))
            ->whereHas('category', fn ($q) => $q->where('active', true))
            ->when($inactiveCategories !== [], fn ($q) => $q->whereNotIn('ecommerce_products.ecommerce_category_id', $inactiveCategories))
            ->where(function ($q) {
                $q->whereNull('ecommerce_products.ecommerce_brand_id')
                    ->orWhereHas('brand', fn ($b) => $b->where('active', true));
            });
    }

    // ------------------------------------------------------------ listing & search

    /**
     * @param  array{q?: string, category_id?: int|string, brand_id?: int|string, store_id?: int|string,
     *   min_price?: numeric, max_price?: numeric, in_stock?: mixed, sort?: string, page?: int, per_page?: int}  $params
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(?string $zoneId, array $params): LengthAwarePaginator
    {
        $perPage = min(max((int) ($params['per_page'] ?? 20), 1), self::MAX_PER_PAGE);
        $q = trim((string) ($params['q'] ?? ''));
        $sort = (string) ($params['sort'] ?? ($q !== '' ? 'relevance' : 'newest'));

        $query = $this->visibleProducts($zoneId)
            ->select('ecommerce_products.*')
            ->selectSub($this->variantAggregate('min(price)'), 'price_min')
            ->selectSub($this->variantAggregate('max(price)'), 'price_max')
            ->when($sort === 'discount', fn ($qb) => $qb->selectSub($this->variantAggregate($this->discountExpression()), 'discount_max'))
            ->with([
                'brand:id,name',
                'category:id,name',
                'store:id,name',
                'variants' => fn ($v) => $v->where('is_active', true),
            ]);

        $this->applySearch($query, $q);
        $this->applyFilters($query, $params);
        $this->applySort($query, $sort, $q);

        return $query->paginate($perPage, ['*'], 'page', max((int) ($params['page'] ?? 1), 1))
            ->through(fn (EcommerceProduct $p) => $this->presentRow($p));
    }

    /** Short suggestions for a search box: product names, brands and categories. */
    public function suggest(string $q, ?string $zoneId, int $limit = 8): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return ['products' => [], 'brands' => [], 'categories' => []];
        }
        $like = '%'.$this->escapeLike($q).'%';

        $products = $this->visibleProducts($zoneId)
            ->whereRaw("ecommerce_products.name LIKE ? ESCAPE '!'", [$like])
            ->orderByRaw("CASE WHEN ecommerce_products.name LIKE ? ESCAPE '!' THEN 0 ELSE 1 END", [$this->escapeLike($q).'%'])
            ->orderBy('ecommerce_products.name')
            ->limit($limit)
            ->get(['ecommerce_products.id', 'ecommerce_products.name'])
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])
            ->values()
            ->all();

        $visibleBrandIds = $this->visibleProducts($zoneId)->whereNotNull('ecommerce_products.ecommerce_brand_id')->distinct()->pluck('ecommerce_products.ecommerce_brand_id');
        $brands = EcommerceBrand::query()->where('active', true)->whereIn('id', $visibleBrandIds)->whereRaw("name LIKE ? ESCAPE '!'", [$like])->orderBy('name')->limit(4)->get(['id', 'name'])->all();

        $counts = $this->categoryCounts($zoneId);
        $cats = $this->allCategories()->filter(fn ($c) => ($counts[$c->id] ?? 0) > 0 && stripos($c->name, $q) !== false)->take(4)
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all();

        return ['products' => $products, 'brands' => array_map(fn ($b) => ['id' => $b->id, 'name' => $b->name], $brands), 'categories' => $cats];
    }

    // ------------------------------------------------------------ product page

    /**
     * Full product page, or null when the product is not visible to this customer.
     *
     * @return array<string, mixed>|null
     */
    public function product(int $id, ?string $zoneId): ?array
    {
        $product = $this->visibleProducts($zoneId)
            ->with([
                'brand:id,name',
                'category',
                'store',
                'options.values',
                'variants' => fn ($v) => $v->where('is_active', true)->with('optionValues'),
                'images',
                'productAttributes',
            ])
            ->find($id);

        if (! $product) {
            return null;
        }

        $variants = $product->variants->map(function (EcommerceProductVariant $v) {
            $available = $v->available_qty;

            return [
                'id' => $v->id,
                'sku' => $v->sku,
                'price' => $v->price,
                'compare_at_price' => $v->compare_at_price !== null && $v->compare_at_price > $v->price ? $v->compare_at_price : null,
                'options' => $v->optionValues->sortBy('ecommerce_product_option_id')->pluck('value')->values()->all(),
                'label' => $v->optionLabel(),
                'available_qty' => $available,
                'in_stock' => $available > 0,
            ];
        })->values();

        $store = $product->store;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'description' => $product->description,
            'image_url' => $product->image_url,
            'images' => $product->images->map(fn ($i) => ['id' => $i->id, 'url' => $i->url, 'variant_id' => $i->ecommerce_product_variant_id, 'color' => $i->color_value])->values()->all(),
            'brand' => $product->brand ? ['id' => $product->brand->id, 'name' => $product->brand->name] : null,
            'category' => ['id' => $product->category->id, 'name' => $product->category->name, 'path' => $this->categoryPath($product->category->id)],
            'options' => $product->options->map(fn ($o) => ['name' => $o->name, 'values' => $o->values->pluck('value')->all()])->values()->all(),
            'variants' => $variants->all(),
            'rating' => (float) $product->rating_avg,
            'rating_count' => (int) $product->rating_count,
            'price_min' => $variants->min('price'),
            'price_max' => $variants->max('price'),
            'in_stock' => $variants->contains('in_stock', true),
            'specs' => $product->productAttributes->map(fn ($a) => ['name' => $a->attribute_name, 'value' => $a->attribute_value])->values()->all(),
            'weight_grams' => $product->weight_grams,
            'return_policy' => [
                'returnable' => $product->effectiveIsReturnable(),
                'window_days' => $product->effectiveIsReturnable() ? $product->category->effectiveReturnWindowDays() : 0,
            ],
            'seller' => [
                'id' => $store->id,
                'name' => $store->name,
                'logo_url' => $store->logo_url,
                'city' => $store->city,
                'rating' => (float) $store->rating,
                'rating_count' => (int) $store->rating_count,
                'handling_fee' => (float) $store->handling_fee,
                'free_shipping_threshold' => $store->free_shipping_threshold !== null ? (float) $store->free_shipping_threshold : null,
                'packing_time_mins' => (int) $store->preparation_time_mins,
                'offer' => $this->offerOf($store->id),
            ],
        ];
    }

    /**
     * A seller's public page. Visible when the seller is approved, active and serves the customer's zone
     * (a closed seller still has a page, flagged `is_open: false`, but lists no products until it reopens).
     *
     * @return array<string, mixed>|null
     */
    public function seller(int $id, ?string $zoneId): ?array
    {
        if ($zoneId === null) {
            return null;
        }

        $store = EcommerceStore::query()
            ->where('approve', true)
            ->where('active', true)
            ->where('zone_id', $zoneId)
            ->find($id);

        if (! $store) {
            return null;
        }

        $productCount = $this->visibleProducts($zoneId)->where('ecommerce_products.ecommerce_store_id', $store->id)->count();

        return [
            'id' => $store->id,
            'name' => $store->name,
            'logo_url' => $store->logo_url,
            'banner_url' => $store->banner_url,
            'city' => $store->city,
            'is_open' => (bool) $store->is_open,
            'rating' => (float) $store->rating,
            'rating_count' => (int) $store->rating_count,
            'handling_fee' => (float) $store->handling_fee,
            'free_shipping_threshold' => $store->free_shipping_threshold !== null ? (float) $store->free_shipping_threshold : null,
            'packing_time_mins' => (int) $store->preparation_time_mins,
            'product_count' => $productCount,
            'offer' => $this->offerOf($store->id),
            'return_policy' => [
                'default_window_days' => (int) (get_settings('ecommerce_default_return_window_days') ?: 7),
            ],
        ];
    }

    /** The seller's own running offer (a promo code they chose to advertise), for the "Offers" badge; null when none. */
    private function offerOf(int $storeId): ?array
    {
        return app(EcommercePromoService::class)->offersFor([$storeId])[$storeId] ?? null;
    }

    // ------------------------------------------------------------ product extras

    /** A visible product with what the delivery estimate needs (its seller and active variants), or null. */
    public function productForDelivery(int $id, ?string $zoneId): ?EcommerceProduct
    {
        return $this->visibleProducts($zoneId)
            ->with(['store', 'variants' => fn ($v) => $v->where('is_active', true)])
            ->find($id);
    }

    /**
     * "You may also like": other visible products from the same category, then the same brand, then the same seller
     * until $limit are found - best-rated first within each group - as ordinary product rows. Empty when the product
     * is not visible in the zone.
     *
     * @return list<array<string, mixed>>
     */
    public function related(int $id, ?string $zoneId, int $limit = 8): array
    {
        $product = $this->visibleProducts($zoneId)->reorder()->select('ecommerce_products.*')->find($id);
        if ($product === null) {
            return [];
        }

        $ids = [];
        foreach ([
            'ecommerce_category_id' => $product->ecommerce_category_id,
            'ecommerce_brand_id' => $product->ecommerce_brand_id,
            'ecommerce_store_id' => $product->ecommerce_store_id,
        ] as $column => $value) {
            if ($value === null || count($ids) >= $limit) {
                continue;
            }
            $more = $this->visibleProducts($zoneId)->reorder()
                ->where("ecommerce_products.$column", $value)
                ->whereNotIn('ecommerce_products.id', array_merge([$id], $ids))
                ->orderByRaw('(rating_avg * rating_count) desc')
                ->orderByDesc('ecommerce_products.id')
                ->limit($limit - count($ids))
                ->pluck('ecommerce_products.id')->map(fn ($v) => (int) $v)->all();
            $ids = array_merge($ids, $more);
        }

        return $this->rowsByIds($zoneId, $ids);
    }

    /**
     * "Related to your cart": best-rated in-stock products from the categories (then brands) of what is in the cart,
     * leaving out what is already there. Empty for an empty cart.
     *
     * @return list<array<string, mixed>>
     */
    public function relatedToCart(int $userId, ?string $zoneId, int $limit = 8): array
    {
        $cart = \Modules\Ecommerce\Models\EcommerceCart::query()->where('user_id', $userId)->first();
        $products = $cart
            ? $cart->items()->with('variant.product:id,ecommerce_category_id,ecommerce_brand_id')->get()->map(fn ($l) => $l->variant?->product)->filter()->unique('id')
            : collect();
        if ($products->isEmpty()) {
            return [];
        }

        $inCart = $products->pluck('id')->map(fn ($v) => (int) $v)->all();
        $ids = [];
        foreach ([
            'ecommerce_category_id' => $products->pluck('ecommerce_category_id')->filter()->unique()->values()->all(),
            'ecommerce_brand_id' => $products->pluck('ecommerce_brand_id')->filter()->unique()->values()->all(),
        ] as $column => $values) {
            if ($values === [] || count($ids) >= $limit) {
                continue;
            }
            $more = $this->visibleProducts($zoneId)->reorder()
                ->whereIn("ecommerce_products.$column", $values)
                ->whereNotIn('ecommerce_products.id', array_merge($inCart, $ids))
                ->orderByRaw('(rating_avg * rating_count) desc')
                ->orderByDesc('ecommerce_products.id')
                ->limit($limit - count($ids))
                ->pluck('ecommerce_products.id')->map(fn ($v) => (int) $v)->all();
            $ids = array_merge($ids, $more);
        }

        return array_values(array_filter($this->rowsByIds($zoneId, $ids), fn ($row) => $row['in_stock'] ?? false));
    }

    // ------------------------------------------------------------ home & filters

    /** @return array<string, mixed> */
    public function home(?string $zoneId, ?int $userId = null): array
    {
        $counts = $this->categoryCounts($zoneId);

        $categories = $this->allCategories()
            ->filter(fn ($c) => $c->parent_id === null && $c->active && ($counts[$c->id] ?? 0) > 0)
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'image_url' => $c->image_url, 'product_count' => $counts[$c->id]])
            ->values()->all();

        $newArrivals = $this->visibleProducts($zoneId)
            ->select('ecommerce_products.*')
            ->selectSub($this->variantAggregate('min(price)'), 'price_min')
            ->selectSub($this->variantAggregate('max(price)'), 'price_max')
            ->with(['brand:id,name', 'category:id,name', 'store:id,name', 'variants' => fn ($v) => $v->where('is_active', true)])
            ->orderByDesc('ecommerce_products.id')
            ->limit(12)->get()
            ->map(fn ($p) => $this->presentRow($p))->all();

        $deals = $this->visibleProducts($zoneId)
            ->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price'))
            ->select('ecommerce_products.*')
            ->selectSub($this->variantAggregate('min(price)'), 'price_min')
            ->selectSub($this->variantAggregate('max(price)'), 'price_max')
            ->with(['brand:id,name', 'category:id,name', 'store:id,name', 'variants' => fn ($v) => $v->where('is_active', true)])
            ->orderByDesc('ecommerce_products.id')
            ->limit(40)->get()
            ->map(fn ($p) => $this->presentRow($p))
            ->sortByDesc('discount_percent')->take(12)->values()->all();

        $trendingIds = $this->trendingIds($zoneId, self::HOME_RAIL_SIZE);
        $trending = $this->rowsByIds($zoneId, $trendingIds);
        [$picked, $personalised] = $this->pickedForYou($zoneId, $userId, $trendingIds, self::HOME_RAIL_SIZE);

        return [
            'banners' => EcommerceBanner::query()->active()->orderBy('sort_order')->orderByDesc('id')->limit(10)->get()
                ->map(fn ($b) => [
                    'id' => $b->id,
                    'title' => $b->title,
                    'image_url' => $b->image_url,
                    'link_type' => $b->link_type,
                    'link_target' => $b->link_target,
                    'placement' => $b->placement ?: EcommerceBanner::PLACEMENT_HERO,
                ])->all(),
            'categories' => $categories,
            'brands' => $this->brandFacets($zoneId, 12, withOffers: true),
            'new_arrivals' => $newArrivals,
            'deals' => $deals,
            'trending' => $trending,
            'picked_for_you' => $picked,
            'picked_personalised' => $personalised,
        ];
    }

    /**
     * Ids of what sold most in the zone over the last 30 days, best first. Backfilled with the best-rated, then the
     * newest, products when fewer than $limit have sales, so a young marketplace still has a Trending rail.
     *
     * @return list<int>
     */
    private function trendingIds(?string $zoneId, int $limit): array
    {
        if ($zoneId === null) {
            return [];
        }

        return Cache::remember("ecommerce:trending:{$zoneId}:{$limit}", self::TRENDING_TTL_SECONDS, function () use ($zoneId, $limit) {
            $visible = $this->visibleProducts($zoneId)->reorder()->select('ecommerce_products.id');

            $ids = DB::table('ecommerce_sub_order_items as i')
                ->join('ecommerce_sub_orders as s', 's.id', '=', 'i.ecommerce_sub_order_id')
                ->whereIn('s.status', array_map(fn ($status) => $status->value, self::SOLD_STATUSES))
                ->where('s.created_at', '>=', now()->subDays(30))
                ->whereIn('i.ecommerce_product_id', $visible)
                ->groupBy('i.ecommerce_product_id')
                ->selectRaw('i.ecommerce_product_id as pid, sum(i.quantity) as sold')
                ->orderByDesc('sold')->orderByDesc('pid')
                ->limit($limit)->pluck('pid')->map(fn ($id) => (int) $id)->all();

            if (count($ids) < $limit) {
                $fill = $this->visibleProducts($zoneId)->reorder()
                    ->when($ids !== [], fn ($q) => $q->whereNotIn('ecommerce_products.id', $ids))
                    ->orderByRaw('(rating_avg * rating_count) desc')
                    ->orderByDesc('ecommerce_products.id')
                    ->limit($limit - count($ids))->pluck('ecommerce_products.id')->map(fn ($id) => (int) $id)->all();
                $ids = array_merge($ids, $fill);
            }

            return $ids;
        });
    }

    /**
     * Rows for the given product ids, in that order. Ids that stopped being visible since the ranking was cached
     * (sold out of variants, seller closed) are simply dropped.
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    /**
     * Browse rows for these product ids, in that order (what is no longer visible here is left out).
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    public function rowsFor(?string $zoneId, array $ids): array
    {
        return $this->rowsByIds($zoneId, $ids);
    }

    private function rowsByIds(?string $zoneId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->visibleProducts($zoneId)
            ->whereIn('ecommerce_products.id', $ids)
            ->select('ecommerce_products.*')
            ->selectSub($this->variantAggregate('min(price)'), 'price_min')
            ->selectSub($this->variantAggregate('max(price)'), 'price_max')
            ->with(['brand:id,name', 'category:id,name', 'store:id,name', 'variants' => fn ($v) => $v->where('is_active', true)])
            ->get()->keyBy('id');

        $out = [];
        foreach ($ids as $id) {
            if ($rows->has($id)) {
                $out[] = $this->presentRow($rows[$id]);
            }
        }

        return $out;
    }

    /**
     * "Picked for you": for a signed-in customer with history, products from the categories they ordered from or
     * have in their cart (never what they already own; overlap with Trending is fine, it is their taste). Anyone
     * else - guests, new customers, or when that leaves too little - gets the best-rated products that Trending is
     * not already showing.
     *
     * @param  list<int>  $excludeIds
     * @return array{0: list<array<string, mixed>>, 1: bool} rows and whether they are personalised
     */
    private function pickedForYou(?string $zoneId, ?int $userId, array $excludeIds, int $limit): array
    {
        if ($zoneId === null) {
            return [[], false];
        }

        if ($userId !== null) {
            $bought = DB::table('ecommerce_sub_order_items as i')
                ->join('ecommerce_sub_orders as s', 's.id', '=', 'i.ecommerce_sub_order_id')
                ->join('ecommerce_orders as o', 'o.id', '=', 's.ecommerce_order_id')
                ->where('o.user_id', $userId)
                ->whereNotNull('i.ecommerce_product_id')
                ->orderByDesc('i.id')->limit(20)
                ->get(['i.ecommerce_product_id as pid', 'i.ecommerce_category_id as cid']);
            $carted = DB::table('ecommerce_cart_items as ci')
                ->join('ecommerce_carts as c', 'c.id', '=', 'ci.ecommerce_cart_id')
                ->join('ecommerce_product_variants as v', 'v.id', '=', 'ci.ecommerce_product_variant_id')
                ->join('ecommerce_products as p', 'p.id', '=', 'v.ecommerce_product_id')
                ->where('c.user_id', $userId)
                ->get(['p.id as pid', 'p.ecommerce_category_id as cid']);

            $categoryIds = $bought->pluck('cid')->merge($carted->pluck('cid'))->filter()->unique()->values()->all();
            $ownedIds = $bought->pluck('pid')->merge($carted->pluck('pid'))->unique()->values()->all();

            if ($categoryIds !== []) {
                $ids = $this->visibleProducts($zoneId)->reorder()
                    ->whereIn('ecommerce_products.ecommerce_category_id', $categoryIds)
                    ->when($ownedIds !== [], fn ($q) => $q->whereNotIn('ecommerce_products.id', $ownedIds))
                    ->orderByDesc('rating_avg')->orderByDesc('rating_count')->orderByDesc('ecommerce_products.id')
                    ->limit($limit)->pluck('ecommerce_products.id')->map(fn ($id) => (int) $id)->all();

                if (count($ids) >= 2) {
                    return [$this->rowsByIds($zoneId, $ids), true];
                }
            }
        }

        $ids = $this->visibleProducts($zoneId)->reorder()
            ->where('ecommerce_products.rating_count', '>', 0)
            ->where('ecommerce_products.rating_avg', '>=', 4)
            ->when($excludeIds !== [], fn ($q) => $q->whereNotIn('ecommerce_products.id', $excludeIds))
            ->orderByDesc('rating_avg')->orderByDesc('rating_count')->orderByDesc('ecommerce_products.id')
            ->limit($limit)->pluck('ecommerce_products.id')->map(fn ($id) => (int) $id)->all();

        return [$this->rowsByIds($zoneId, $ids), false];
    }

    /** SQL for a variant's discount percentage (null when it has no compare-at price above its price). */
    private function discountExpression(): string
    {
        return 'max(case when compare_at_price is not null and compare_at_price > price then (compare_at_price - price) * 100.0 / compare_at_price end)';
    }

    /**
     * Facets for the listing screen: category tree and brands with counts, and the price range.
     *
     * @return array<string, mixed>
     */
    public function filters(?string $zoneId): array
    {
        $counts = $this->categoryCounts($zoneId);
        $price = DB::table('ecommerce_product_variants')
            ->whereIn('ecommerce_product_id', $this->visibleProducts($zoneId)->select('ecommerce_products.id'))
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->selectRaw('min(price) as lo, max(price) as hi')
            ->first();

        return [
            'categories' => $this->categoryTree($counts),
            'brands' => $this->brandFacets($zoneId, 200),
            'price_min' => $price?->lo !== null ? (float) $price->lo : null,
            'price_max' => $price?->hi !== null ? (float) $price->hi : null,
            'sorts' => ['relevance', 'newest', 'price_asc', 'price_desc'],
        ];
    }

    // ------------------------------------------------------------ internals

    /** @param  array<string, mixed>  $params */
    private function applyFilters(Builder $query, array $params): void
    {
        if (! empty($params['category_id'])) {
            $ids = $this->descendantIds((int) $params['category_id']);
            $query->whereIn('ecommerce_products.ecommerce_category_id', $ids);
        }
        if (! empty($params['brand_id'])) {
            $query->where('ecommerce_products.ecommerce_brand_id', (int) $params['brand_id']);
        }
        if (! empty($params['store_id'])) {
            $query->where('ecommerce_products.ecommerce_store_id', (int) $params['store_id']);
        }
        $min = isset($params['min_price']) && $params['min_price'] !== '' ? (float) $params['min_price'] : null;
        $max = isset($params['max_price']) && $params['max_price'] !== '' ? (float) $params['max_price'] : null;
        if ($min !== null || $max !== null) {
            $query->whereHas('variants', function ($v) use ($min, $max) {
                $v->where('is_active', true);
                if ($min !== null) {
                    $v->where('price', '>=', $min);
                }
                if ($max !== null) {
                    $v->where('price', '<=', $max);
                }
            });
        }
        if (filter_var($params['on_sale'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price'));
        }
        if (filter_var($params['in_stock'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereRaw('stock_qty - reserved_qty > 0'));
        }
    }

    /** Every word must match the name, brand, category, description or a SKU. */
    private function applySearch(Builder $query, string $q): void
    {
        if ($q === '') {
            return;
        }
        $words = array_slice(array_filter(preg_split('/\s+/u', $q) ?: []), 0, 6);

        foreach ($words as $word) {
            $like = '%'.$this->escapeLike($word).'%';
            $query->where(function ($w) use ($like) {
                $w->whereRaw("ecommerce_products.name LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("ecommerce_products.description LIKE ? ESCAPE '!'", [$like])
                    ->orWhereHas('brand', fn ($b) => $b->whereRaw("name LIKE ? ESCAPE '!'", [$like]))
                    ->orWhereHas('category', fn ($c) => $c->whereRaw("name LIKE ? ESCAPE '!'", [$like]))
                    ->orWhereHas('variants', fn ($v) => $v->whereRaw("sku LIKE ? ESCAPE '!'", [$like]));
            });
        }
    }

    private function applySort(Builder $query, string $sort, string $q): void
    {
        match ($sort) {
            'price_asc' => $query->orderByRaw('price_min is null')->orderBy('price_min')->orderByDesc('ecommerce_products.id'),
            'price_desc' => $query->orderByRaw('price_max is null')->orderByDesc('price_max')->orderByDesc('ecommerce_products.id'),
            'discount' => $query->orderByRaw('discount_max is null')->orderByDesc('discount_max')->orderByDesc('ecommerce_products.id'),
            'relevance' => $q !== '' ? $this->orderByRelevance($query, $q) : $query->orderByDesc('ecommerce_products.id'),
            default => $query->orderByDesc('ecommerce_products.id'),
        };
    }

    private function orderByRelevance(Builder $query, string $q): void
    {
        $esc = $this->escapeLike($q);
        $query->orderByRaw(
            "CASE
                WHEN LOWER(ecommerce_products.name) = LOWER(?) THEN 100
                WHEN ecommerce_products.name LIKE ? ESCAPE '!' THEN 60
                WHEN ecommerce_products.name LIKE ? ESCAPE '!' THEN 40
                WHEN EXISTS (SELECT 1 FROM ecommerce_product_variants v WHERE v.ecommerce_product_id = ecommerce_products.id AND v.deleted_at IS NULL AND v.sku LIKE ? ESCAPE '!') THEN 30
                WHEN EXISTS (SELECT 1 FROM ecommerce_brands b WHERE b.id = ecommerce_products.ecommerce_brand_id AND b.name LIKE ? ESCAPE '!') THEN 20
                WHEN EXISTS (SELECT 1 FROM ecommerce_categories c WHERE c.id = ecommerce_products.ecommerce_category_id AND c.name LIKE ? ESCAPE '!') THEN 10
                ELSE 0
            END DESC",
            [$q, $esc.'%', '%'.$esc.'%', '%'.$esc.'%', '%'.$esc.'%', '%'.$esc.'%']
        )->orderByDesc('ecommerce_products.id');
    }

    private function variantAggregate(string $expression): \Illuminate\Database\Query\Builder
    {
        return DB::table('ecommerce_product_variants')
            ->selectRaw($expression)
            ->whereColumn('ecommerce_product_variants.ecommerce_product_id', 'ecommerce_products.id')
            ->where('ecommerce_product_variants.is_active', true)
            ->whereNull('ecommerce_product_variants.deleted_at');
    }

    /** @return array<string, mixed> */
    private function presentRow(EcommerceProduct $p): array
    {
        $variants = $p->variants;
        $cheapest = $variants->sortBy('price')->first();
        $discount = null;
        if ($cheapest && $cheapest->compare_at_price !== null && $cheapest->compare_at_price > $cheapest->price) {
            $discount = (int) round((($cheapest->compare_at_price - $cheapest->price) / $cheapest->compare_at_price) * 100);
        }
        $available = (int) $variants->sum(fn ($v) => max(0, $v->stock_qty - $v->reserved_qty));

        return [
            'id' => $p->id,
            'name' => $p->name,
            'image_url' => $p->image_url,
            'brand' => $p->brand?->name,
            'category' => $p->category?->name,
            'seller' => ['id' => $p->store?->id, 'name' => $p->store?->name],
            'rating' => (float) $p->rating_avg,
            'rating_count' => (int) $p->rating_count,
            'price_min' => $p->price_min !== null ? (float) $p->price_min : null,
            'price_max' => $p->price_max !== null ? (float) $p->price_max : null,
            'compare_at_price' => $discount !== null ? $cheapest->compare_at_price : null,
            'discount_percent' => $discount ?? 0,
            'variant_count' => $variants->count(),
            'in_stock' => $available > 0,
            'available_qty' => $available,
            // Set only when the product has a single variant, so a card can add it to the cart without a picker.
            'default_variant_id' => $variants->count() === 1 && $available > 0 ? $variants->first()->id : null,
        ];
    }

    /** Escape LIKE wildcards with `!` (every LIKE below says ESCAPE '!'), portable across MySQL and SQLite. */
    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /** @return Collection<int, EcommerceCategory> */
    private function allCategories(): Collection
    {
        return $this->categories ??= EcommerceCategory::query()->orderBy('sort_order')->orderBy('name')->get();
    }

    /** Ids of inactive categories and everything beneath them. */
    private function inactiveCategoryIds(): array
    {
        $all = $this->allCategories();
        $inactive = $all->where('active', false)->pluck('id')->all();
        $out = [];
        foreach ($inactive as $id) {
            $out = array_merge($out, $this->descendantIds($id));
        }

        return array_values(array_unique($out));
    }

    /** @return list<int> the category itself plus all descendants */
    private function descendantIds(int $id): array
    {
        $byParent = $this->allCategories()->groupBy(fn ($c) => $c->parent_id ?? 0);
        $ids = [$id];
        $stack = [$id];
        while ($stack) {
            $current = array_pop($stack);
            foreach ($byParent->get($current, collect()) as $child) {
                if (! in_array($child->id, $ids, true)) {
                    $ids[] = $child->id;
                    $stack[] = $child->id;
                }
            }
        }

        return $ids;
    }

    /** @return list<string> */
    private function categoryPath(int $id): array
    {
        $byId = $this->allCategories()->keyBy('id');
        $path = [];
        $guard = 0;
        while ($id && isset($byId[$id]) && $guard++ < 10) {
            array_unshift($path, $byId[$id]->name);
            $id = (int) $byId[$id]->parent_id;
        }

        return $path;
    }

    /**
     * Visible product count per category id, rolled up so a parent counts its children's products.
     *
     * @return array<int, int>
     */
    private function categoryCounts(?string $zoneId): array
    {
        $direct = $this->visibleProducts($zoneId)
            ->reorder()
            ->select('ecommerce_products.ecommerce_category_id', DB::raw('count(*) as c'))
            ->groupBy('ecommerce_products.ecommerce_category_id')
            ->pluck('c', 'ecommerce_category_id');

        $counts = [];
        foreach ($this->allCategories() as $category) {
            $ids = $this->descendantIds($category->id);
            $counts[$category->id] = (int) collect($ids)->sum(fn ($id) => (int) ($direct[$id] ?? 0));
        }

        return $counts;
    }

    /** @param  array<int, int>  $counts */
    private function categoryTree(array $counts, ?int $parent = null): array
    {
        return $this->allCategories()
            ->filter(fn ($c) => $c->parent_id === $parent && $c->active && ($counts[$c->id] ?? 0) > 0)
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'image_url' => $c->image_url,
                'product_count' => $counts[$c->id],
                'children' => $this->categoryTree($counts, $c->id),
            ])
            ->values()
            ->all();
    }

    /** @return list<array{id: int, name: string, logo_url: ?string, product_count: int}> */
    private function brandFacets(?string $zoneId, int $limit, bool $withOffers = false): array
    {
        $rows = $this->visibleProducts($zoneId)
            ->reorder()
            ->whereNotNull('ecommerce_products.ecommerce_brand_id')
            ->select('ecommerce_products.ecommerce_brand_id', DB::raw('count(*) as c'))
            ->groupBy('ecommerce_products.ecommerce_brand_id')
            ->pluck('c', 'ecommerce_brand_id');

        $brands = EcommerceBrand::query()->where('active', true)->whereIn('id', $rows->keys())->get()
            ->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'logo_url' => $b->logo_url, 'product_count' => (int) $rows[$b->id]])
            ->sortBy([['product_count', 'desc'], ['name', 'asc']])
            ->take($limit)->values()->all();

        return $withOffers ? $this->withBrandOffers($zoneId, $brands) : $brands;
    }

    /**
     * Adds what the home's brand cards need: the best discount among the brand's products, the root categories it
     * sells in (for the category chips) and the one it sells most in (the card's sub-line).
     *
     * @param  list<array<string, mixed>>  $brands
     * @return list<array<string, mixed>>
     */
    private function withBrandOffers(?string $zoneId, array $brands): array
    {
        if ($brands === []) {
            return [];
        }
        $brandIds = array_column($brands, 'id');
        $visible = $this->visibleProducts($zoneId)->reorder()->select('ecommerce_products.id');

        $discounts = DB::table('ecommerce_product_variants as v')
            ->join('ecommerce_products as p', 'p.id', '=', 'v.ecommerce_product_id')
            ->whereIn('p.id', $visible)
            ->whereIn('p.ecommerce_brand_id', $brandIds)
            ->where('v.is_active', true)->whereNull('v.deleted_at')
            ->whereNotNull('v.compare_at_price')->whereColumn('v.compare_at_price', '>', 'v.price')
            ->groupBy('p.ecommerce_brand_id')
            ->selectRaw('p.ecommerce_brand_id as b, max((v.compare_at_price - v.price) * 100.0 / v.compare_at_price) as d')
            ->pluck('d', 'b');

        $pairs = $this->visibleProducts($zoneId)->reorder()
            ->whereIn('ecommerce_products.ecommerce_brand_id', $brandIds)
            ->select('ecommerce_products.ecommerce_brand_id', 'ecommerce_products.ecommerce_category_id', DB::raw('count(*) as c'))
            ->groupBy('ecommerce_products.ecommerce_brand_id', 'ecommerce_products.ecommerce_category_id')
            ->get();

        $byId = $this->allCategories()->keyBy('id');
        $rootOf = function (int $id) use ($byId): ?int {
            for ($hops = 0; $hops < 10 && $byId->has($id); $hops++) {
                $parent = $byId[$id]->parent_id;
                if ($parent === null) {
                    return $id;
                }
                $id = (int) $parent;
            }

            return null;
        };

        $roots = [];   // brand => root category id => product count
        foreach ($pairs as $pair) {
            $root = $rootOf((int) $pair->ecommerce_category_id);
            if ($root !== null) {
                $roots[(int) $pair->ecommerce_brand_id][$root] = ($roots[(int) $pair->ecommerce_brand_id][$root] ?? 0) + (int) $pair->c;
            }
        }

        return array_map(function (array $brand) use ($discounts, $roots, $byId) {
            $counts = $roots[$brand['id']] ?? [];
            arsort($counts);
            $top = array_key_first($counts);

            return $brand + [
                'max_discount_percent' => (int) floor((float) ($discounts[$brand['id']] ?? 0)),
                'category_ids' => array_map('intval', array_keys($counts)),
                'category' => $top !== null ? $byId[$top]->name : null,
            ];
        }, $brands);
    }
}
