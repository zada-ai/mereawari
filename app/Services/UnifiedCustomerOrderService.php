<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\Request\Request as RideRequest;
use App\Transformers\Requests\TripRequestTransformer;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Support\CourierCustomerPresenter;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Services\EcommerceOrderPresenter;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Transformers\FoodOrderTransformer;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Grocery\Transformers\GroceryOrderTransformer;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Transformers\PharmacyOrderTransformer;

/**
 * @group Service-Unified-Customer-Order-History
 *
 * Merges Food/Grocery/Pharmacy/Ecommerce order history into one chronologically
 * paginated list — a lightweight UNION across the order tables
 * determines page contents/order, then only the current page's rows are
 * hydrated and transformed via each vertical's own existing service/transformer.
 */
class UnifiedCustomerOrderService
{
    private const PENDING_PAYMENT = 'pending_payment';

    /**
     * @return array{data: array<int, array<string, mixed>>, meta: array{current_page: int, last_page: int, per_page: int, total: int, has_more: bool}}
     */
    public function paginateForUser(User $user, int $page = 1, int $perPage = 15, bool $includeCourier = false, array $options = []): array
    {
        $perPage = min(max($perPage, 1), 50);
        $filters = $this->filters($options, $includeCourier);

        $paginator = $this->pageRows($user, $filters)->paginate($perPage, ['*'], 'page', $page);

        $idsByVertical = [];
        foreach ($paginator->items() as $row) {
            $idsByVertical[$row->vertical][] = $row->id;
        }

        $ordersById = [];
        foreach ($idsByVertical as $vertical => $ids) {
            foreach ($this->hydrateAndTransform($vertical, $ids) as $id => $transformed) {
                $ordersById[$id] = $transformed;
            }
        }

        $data = [];
        foreach ($paginator->items() as $row) {
            if (isset($ordersById[$row->id])) {
                $data[] = $ordersById[$row->id];
            }
        }

        $meta = [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'has_more' => $paginator->hasMorePages(),
        ];
        if (! empty($options['with_counts'])) {
            // Per module and stage, ignoring the module and stage filters: the page puts them on the chips and the filter.
            $meta['counts'] = $this->countsIgnoringFilters($user, $filters);
        }

        return ['data' => $data, 'meta' => $meta];
    }

    /**
     * What the caller asked for, as one array: whether to include rides and parcels, which modules, which stage.
     *
     * @param  array{include_rides?: bool, verticals?: list<string>, stage?: ?string}  $options
     * @return array{rides: bool, courier: bool, verticals: list<string>, stage: ?string}
     */
    public function filters(array $options, bool $includeCourier = false): array
    {
        $asked = array_values($options['verticals'] ?? []);
        $verticals = array_values(array_intersect($asked, self::VERTICALS));
        // Only unknown module names asked for: nothing matches (an empty page), not "everything".
        if ($asked !== [] && $verticals === []) {
            $verticals = ['none'];
        }
        $stage = $options['stage'] ?? null;

        return [
            'rides' => (bool) ($options['include_rides'] ?? false),
            'courier' => $includeCourier,
            'verticals' => $verticals,
            'stage' => in_array($stage, UnifiedOrderStage::STAGES, true) ? $stage : null,
        ];
    }

    public const VERTICALS = ['ride', 'food', 'grocery', 'pharmacy', 'ecommerce', 'courier'];

    /**
     * The newest-first union of the customer's orders across the chosen modules and stage: id, module and date only.
     * Only the page that is asked for is loaded and shaped afterwards.
     *
     * @param  array{rides: bool, courier: bool, verticals: list<string>, stage: ?string}  $filters
     * @return \Illuminate\Database\Query\Builder
     */
    public function pageRows(User $user, array $filters)
    {
        return $this->buildUnionQuery($user, $filters['courier'], $filters);
    }

    /**
     * The counts the chips and the stage filter show: every module the app asked to see, whatever module or stage is
     * currently selected, so choosing one chip does not zero the others.
     *
     * @param  array{rides: bool, courier: bool, verticals: list<string>, stage: ?string}  $filters
     * @return array<string, array{active: int, completed: int, cancelled: int}>
     */
    public function countsIgnoringFilters(User $user, array $filters): array
    {
        return $this->counts($user, $this->filters(['include_rides' => $filters['rides']], $filters['courier']));
    }

    /**
     * Orders per module and stage (active, completed, cancelled).
     *
     * @param  array{rides: bool, courier: bool, verticals: list<string>, stage: ?string}  $filters
     * @return array<string, array{active: int, completed: int, cancelled: int}>
     */
    public function counts(User $user, array $filters): array
    {
        $out = [];
        foreach ($this->sources($user, $filters['courier'], $filters['rides']) as $vertical => $query) {
            $row = (clone $query)->selectRaw($this->stageCaseSql($vertical).' as stage, count(*) as total')->groupBy(DB::raw($this->stageCaseSql($vertical)))->get();
            $counts = ['active' => 0, 'completed' => 0, 'cancelled' => 0];
            foreach ($row as $r) {
                $counts[$r->stage] = (int) $r->total;
            }
            $out[$vertical] = $counts;
        }

        return $out;
    }

    /**
     * @param  array{rides: bool, courier: bool, verticals: list<string>, stage: ?string}  $filters
     * @return \Illuminate\Database\Query\Builder
     */
    private function buildUnionQuery(User $user, bool $includeCourier = false, array $filters = [])
    {
        $filters += ['rides' => false, 'courier' => $includeCourier, 'verticals' => [], 'stage' => null];
        $queries = [];

        foreach ($this->sources($user, $filters['courier'], $filters['rides']) as $vertical => $query) {
            if ($filters['verticals'] !== [] && ! in_array($vertical, $filters['verticals'], true)) {
                continue;
            }
            if ($filters['stage'] !== null) {
                $query->whereRaw('('.$this->stageCaseSql($vertical).') = ?', [$filters['stage']]);
            }
            $queries[] = $query->select('id', DB::raw("'{$vertical}' as vertical"), 'created_at');
        }

        // Nothing selected (every module filtered out): an empty page, not an error.
        if ($queries === []) {
            return DB::table('food_orders')->select('id', DB::raw("'food' as vertical"), 'created_at')->whereRaw('1 = 0');
        }

        $first = array_shift($queries);
        foreach ($queries as $query) {
            $first->unionAll($query);
        }

        return $first->orderByDesc('created_at');
    }

    /**
     * One base query per module the customer can see, before any select, module or stage filter.
     *
     * @return array<string, \Illuminate\Database\Query\Builder>
     */
    private function sources(User $user, bool $includeCourier, bool $includeRides): array
    {
        $sources = [];

        // Rides: taxi and delivery rides only (food, grocery and pharmacy deliveries also leave a row in `requests` but
        // already show as their own orders), and only rides that really happened or still can: finished, cancelled,
        // scheduled or on the road. A booking that never found a driver and never closed is not an order.
        if ($includeRides && Schema::hasTable('requests')) {
            $sources['ride'] = DB::table('requests')
                ->where('user_id', $user->id)
                ->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereIn('transport_type', RideRequest::TAXI_DELIVERY_TRANSPORT_TYPES)->orWhereNull('transport_type'))
                ->where(fn ($q) => $q->where('is_completed', 1)->orWhere('is_cancelled', 1)->orWhere('is_later', 1)->orWhere('is_driver_started', 1));
        }
        if (class_exists(FoodOrder::class)) {
            $sources['food'] = $this->verticalQuery('food_orders', $user);
        }
        if (class_exists(GroceryOrder::class)) {
            $sources['grocery'] = $this->verticalQuery('grocery_orders', $user);
        }
        if (class_exists(PharmacyOrder::class)) {
            $sources['pharmacy'] = $this->verticalQuery('pharmacy_orders', $user);
        }

        // Ecommerce keeps no status on the parent order (it lives on the seller shares) and an unpaid online order is
        // still the customer's to pay or see cancelled, so nothing is filtered out here.
        if (class_exists(EcommerceOrder::class)) {
            $sources['ecommerce'] = DB::table('ecommerce_orders')->where('user_id', $user->id);
        }

        // Parcel jobs. Only for apps that asked: builds that predate courier rows read any unknown type as a grocery
        // order. A marketplace delivery (source_type set) is already shown under its e-commerce order.
        if ($includeCourier && class_exists(CourierOrder::class) && Schema::hasTable('courier_orders')) {
            $sources['courier'] = DB::table('courier_orders')
                ->where('user_id', $user->id)
                ->whereNull('source_type')
                ->where('status', '!=', self::PENDING_PAYMENT);
        }

        return $sources;
    }

    private function verticalQuery(string $table, User $user)
    {
        return DB::table($table)
            ->where('user_id', $user->id)
            ->where('status', '!=', self::PENDING_PAYMENT);
    }

    /** SQL that turns a row of the module's table into 'active', 'completed' or 'cancelled' (see UnifiedOrderStage). */
    private function stageCaseSql(string $vertical): string
    {
        $list = fn (array $values) => implode(',', array_map(fn ($v) => "'".str_replace("'", "''", $v)."'", $values));

        if ($vertical === 'ride') {
            return "case when is_cancelled = 1 then 'cancelled' when is_completed = 1 then 'completed' else 'active' end";
        }
        if ($vertical === 'ecommerce') {
            $dead = $list(UnifiedOrderStage::MARKETPLACE_DEAD);
            $live = "select 1 from ecommerce_sub_orders s where s.ecommerce_order_id = ecommerce_orders.id and s.status not in ({$dead})";

            return "case when not exists ({$live}) then 'cancelled' when not exists ({$live} and s.status != 'delivered') then 'completed' else 'active' end";
        }

        $completed = $list(UnifiedOrderStage::statuses($vertical, UnifiedOrderStage::COMPLETED));
        $cancelled = $list(UnifiedOrderStage::statuses($vertical, UnifiedOrderStage::CANCELLED));

        return "case when status in ({$completed}) then 'completed' when status in ({$cancelled}) then 'cancelled' else 'active' end";
    }

    /**
     * @param string $vertical
     * @param array<int, string> $ids
     * @return array<string, array<string, mixed>> keyed by order id
     */
    private function hydrateAndTransform(string $vertical, array $ids): array
    {
        return match ($vertical) {
            'food' => $this->transformFood($ids),
            'grocery' => $this->transformGrocery($ids),
            'pharmacy' => $this->transformPharmacy($ids),
            'ecommerce' => $this->transformEcommerce($ids),
            'courier' => $this->transformCourier($ids),
            'ride' => $this->transformRides($ids),
            default => [],
        };
    }

    /** @param array<int, string> $ids */
    private function transformFood(array $ids): array
    {
        $transformer = app(FoodOrderTransformer::class);
        $orders = FoodOrder::query()
            ->with(['store', 'items.menuItem', 'review.itemRatings'])
            ->whereIn('id', $ids)
            ->get();

        $result = [];
        foreach ($orders as $order) {
            $result[$order->id] = $transformer->transform($order) + ['vertical' => 'food', 'stage' => UnifiedOrderStage::forStatus('food', $this->statusValue($order->status))];
        }

        return $result;
    }

    /** @param array<int, string> $ids */
    private function transformGrocery(array $ids): array
    {
        $transformer = app(GroceryOrderTransformer::class);
        $orders = GroceryOrder::query()
            ->with(['store:id,name,slug,logo,banner', 'items.product:id,name,image'])
            ->whereIn('id', $ids)
            ->get();

        $result = [];
        foreach ($orders as $order) {
            $result[$order->id] = $transformer->transform($order) + ['vertical' => 'grocery', 'stage' => UnifiedOrderStage::forStatus('grocery', $this->statusValue($order->status))];
        }

        return $result;
    }

    /** @param array<int, string> $ids */
    private function transformPharmacy(array $ids): array
    {
        $transformer = app(PharmacyOrderTransformer::class);
        $orders = PharmacyOrder::query()
            ->with(['store:id,name,slug,logo,banner', 'items.product:id,name,image'])
            ->whereIn('id', $ids)
            ->get();

        $result = [];
        foreach ($orders as $order) {
            $result[$order->id] = $transformer->transform($order) + ['vertical' => 'pharmacy', 'stage' => UnifiedOrderStage::forStatus('pharmacy', $this->statusValue($order->status))];
        }

        return $result;
    }

    /** @param array<int, string> $ids */
    private function transformEcommerce(array $ids): array
    {
        $presenter = app(EcommerceOrderPresenter::class);
        $orders = EcommerceOrder::query()
            ->with(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests', 'subOrders.returns'])
            ->whereIn('id', $ids)
            ->get();

        $result = [];
        foreach ($orders as $order) {
            $payload = $presenter->order($order) + ['vertical' => 'ecommerce'];
            $result[$order->id] = $payload + ['stage' => UnifiedOrderStage::forMarketplace((string) ($payload['status'] ?? ''))];
        }

        return $result;
    }

    /** @param array<int, string> $ids */
    private function transformCourier(array $ids): array
    {
        $orders = CourierOrder::query()
            ->with(['stops', 'parcels', 'returnOf:id,order_no'])
            ->whereIn('id', $ids)
            ->get();

        $result = [];
        foreach ($orders as $order) {
            $result[$order->id] = CourierCustomerPresenter::card($order) + ['vertical' => 'courier', 'stage' => UnifiedOrderStage::forStatus('courier', $order->statusEnum()->value)];
        }

        return $result;
    }

    /**
     * Rides in the same shape the ride history API gives (the app opens the trip summary straight from it), plus the
     * module and the stage the Orders page filters on.
     *
     * @param  array<int, string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function transformRides(array $ids): array
    {
        $result = [];
        foreach (RideRequest::query()->with(['driverDetail', 'requestBill'])->whereIn('id', $ids)->get() as $ride) {
            $data = fractal($ride, new TripRequestTransformer())->parseIncludes(['driverDetail', 'requestBill'])->toArray()['data'] ?? [];
            $result[$ride->id] = $data + [
                'vertical' => 'ride',
                'stage' => UnifiedOrderStage::forRide((bool) $ride->is_completed, (bool) $ride->is_cancelled),
            ];
        }

        return $result;
    }

    /** A status column may be a backed enum or a plain string. */
    private function statusValue(mixed $status): string
    {
        return $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    }
}
