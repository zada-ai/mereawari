<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Auth\Role as RoleConstant;
use App\Models\Country;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\FoodDelivery\Enums\FoodOrderChannel;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Enums\FoodPaymentMethod;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodOrderItem;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuCategory;
use Modules\FoodDelivery\Models\MenuItem;

/**
 * @group Food-Service-Pos
 *
 * Store portal POS catalog, quoting, walk-in customer resolution, and counter order creation.
 */
class FoodPosService
{
    private const WALK_IN_EMAIL = 'pos-walk-in@food.local';

    /**
     * FoodPosService constructor.
     *
     * @param  MenuPricingService  $pricing
     */
    public function __construct(private readonly MenuPricingService $pricing)
    {
    }

    /**
     * Active menu categories and available items for the store POS catalog.
     *
     * @return Collection<int, MenuCategory>
     */
    public function getCatalog(FoodStore $store): Collection
    {
        return MenuCategory::query()
            ->where('food_store_id', $store->id)
            ->where('active', true)
            ->with([
                'items' => fn ($query) => $query
                    ->where('active', true)
                    ->where('is_available', true)
                    ->with(['variantGroups.options', 'addons'])
                    ->orderBy('sort_order'),
            ])
            ->orderBy('sort_order')
            ->get()
            ->map(function (MenuCategory $category) {
                $category->setRelation(
                    'items',
                    $category->items->map(function (MenuItem $item) {
                        return $this->formatCatalogItem($item);
                    })
                );

                return $category;
            });
    }

    /**
     * Price POS order lines and return line details plus order totals.
     *
     * @param  array<int, array{
     *   food_menu_item_id: int,
     *   quantity: int,
     *   variant_option_ids?: array<int>,
     *   addons?: array<int, array{id: int, qty?: int}>
     * }>  $lines
     * @return array{
     *   lines: array<int, array<string, mixed>>,
     *   totals: array<string, float>
     * }
     */
    public function quote(FoodStore $store, array $lines, string $orderType): array
    {
        $type = $this->resolveOrderType($orderType);
        $pricedLines = $this->priceLines($store, $lines);

        return [
            'lines' => array_map(fn (array $line) => [
                'food_menu_item_id' => $line['menu_item']->id,
                'quantity' => $line['quantity'],
                'variations' => $line['variations'],
                'unit_price' => $line['unit_price'],
                'line_total' => $line['line_total'],
                'name' => $line['name'],
                'variant_labels' => $line['variant_labels'],
                'addon_labels' => $line['addon_labels'],
            ], $pricedLines),
            'totals' => $this->pricing->calculateOrderTotals($store, $pricedLines, $type),
        ];
    }

    /**
     * Create a paid POS order (walk-in / counter) for the store and staff placer.
     *
     * @param  array{
     *   order_type: string,
     *   payment_method: string,
     *   customer_name?: string|null,
     *   customer_mobile?: string|null,
     *   table_number?: string|null,
     *   delivery_address?: string|null,
     *   delivery_lat?: float|null,
     *   delivery_lng?: float|null,
     *   notes?: string|null,
     *   items: array<int, array{
     *     food_menu_item_id: int,
     *     quantity: int,
     *     variant_option_ids?: array<int>,
     *     addons?: array<int, array{id: int, qty?: int}>
     *   }>
     * }  $payload
     */
    public function createOrder(FoodStore $store, User $staff, array $payload): FoodOrder
    {
        $orderType = $this->resolveOrderType($payload['order_type'] ?? '');
        $paymentMethod = $this->resolvePaymentMethod($payload['payment_method'] ?? '');
        $this->validateOrderPayload($orderType, $payload);

        $pricedLines = $this->priceLines($store, $payload['items'] ?? []);

        if ($pricedLines === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one item to the order.',
            ]);
        }

        $totals = $this->pricing->calculateOrderTotals($store, $pricedLines, $orderType, [
            'lat' => isset($payload['delivery_lat']) ? (float) $payload['delivery_lat'] : null,
            'lng' => isset($payload['delivery_lng']) ? (float) $payload['delivery_lng'] : null,
        ]);
        $customer = $this->resolveCustomer([
            'name' => $payload['customer_name'] ?? null,
            'mobile' => $payload['customer_mobile'] ?? null,
        ]);

        return DB::transaction(function () use ($store, $staff, $payload, $orderType, $paymentMethod, $pricedLines, $totals, $customer) {
            $order = FoodOrder::create([
                'user_id' => $customer->id,
                'food_store_id' => $store->id,
                'order_no' => FoodOrderService::generateOrderNo(),
                'status' => FoodOrderStatus::StoreAccepted,
                'order_channel' => FoodOrderChannel::Pos,
                'order_type' => $orderType,
                'table_number' => $payload['table_number'] ?? null,
                'customer_name' => $payload['customer_name'] ?? $customer->name,
                'customer_mobile' => $payload['customer_mobile'] ?? $customer->mobile,
                'placed_by_user_id' => $staff->id,
                'delivery_lat' => $payload['delivery_lat'] ?? null,
                'delivery_lng' => $payload['delivery_lng'] ?? null,
                'delivery_address' => $payload['delivery_address'] ?? null,
                'base_price' => $totals['subtotal'],
                'total_price' => $totals['total'],
                'delivery_fee' => $totals['delivery_fee'],
                'service_tax' => $totals['service_tax'],
                'convenience_fee' => $totals['convenience_fee'],
                'discount' => $totals['discount'],
                'store_price' => $totals['store_price'],
                'payment_opt' => $paymentMethod->paymentOpt(),
                'payment_method' => $paymentMethod,
                'is_paid' => true,
                'notes' => $payload['notes'] ?? null,
            ]);

            foreach ($pricedLines as $line) {
                FoodOrderItem::create([
                    'food_order_id' => $order->id,
                    'food_menu_item_id' => $line['menu_item']->id,
                    'quantity' => $line['quantity'],
                    'base_price' => $line['unit_price'],
                    'price' => $line['line_total'],
                    'variations' => $line['variations'],
                ]);
            }

            return $order->fresh(['user', 'items.menuItem', 'store', 'placedBy']);
        });
    }

    /**
     * Resolve or create a POS customer user (by mobile, or shared walk-in account).
     *
     * @param  array{name?: string|null, mobile?: string|null}  $customer
     */
    public function resolveCustomer(array $customer): User
    {
        $mobile = $this->normalizeMobile($customer['mobile'] ?? null);
        $name = trim((string) ($customer['name'] ?? ''));

        if ($mobile) {
            $existing = User::query()
                ->belongsToRole(RoleConstant::USER)
                ->where('mobile', $mobile)
                ->first();

            if ($existing) {
                if ($name && $existing->name !== $name) {
                    $existing->update(['name' => $name]);
                }

                return $existing;
            }

            return $this->createGuestUser($name ?: 'POS Customer', $mobile);
        }

        $walkIn = User::query()->where('email', self::WALK_IN_EMAIL)->first();

        if ($walkIn) {
            return $walkIn;
        }

        return $this->createGuestUser($name ?: 'Walk-in Customer', null, self::WALK_IN_EMAIL);
    }

    private function createGuestUser(string $name, ?string $mobile, ?string $email = null): User
    {
        $countryId = (int) (Country::query()->value('id') ?: 1);

        $user = User::create([
            'name' => $name,
            'email' => $email ?: 'pos-'.Str::lower(Str::random(8)).'@food.local',
            'mobile' => $mobile ?: 'POS'.random_int(1000000, 9999999),
            'country' => $countryId,
            'password' => bcrypt(Str::random(32)),
            'active' => true,
        ]);

        $user->attachRole(RoleConstant::USER);

        return $user;
    }

    /**
     * @param  array<int, array{
     *   food_menu_item_id: int,
     *   quantity: int,
     *   variant_option_ids?: array<int>,
     *   addons?: array<int, array{id: int, qty?: int}>
     * }>  $lines
     * @return array<int, array{
     *   menu_item: MenuItem,
     *   quantity: int,
     *   variations: array{variant_option_ids: array<int>, addons: array<int, array{id: int, qty: int}>},
     *   unit_price: float,
     *   line_total: float,
     *   name: string,
     *   image_url: ?string,
     *   food_type: string,
     *   variant_labels: array<int, string>,
     *   addon_labels: array<int, string>
     * }>
     */
    private function priceLines(FoodStore $store, array $lines): array
    {
        $priced = [];

        foreach ($lines as $line) {
            $menuItem = MenuItem::query()
                ->where('id', $line['food_menu_item_id'])
                ->where('food_store_id', $store->id)
                ->where('active', true)
                ->where('is_available', true)
                ->with(['variantGroups.options', 'addons'])
                ->first();

            if (! $menuItem) {
                throw ValidationException::withMessages([
                    'items' => 'One or more menu items are unavailable for this store. Refresh the POS catalog and try again.',
                ]);
            }

            $quantity = max(1, (int) ($line['quantity'] ?? 1));
            $variations = $this->pricing->buildVariations($menuItem, $line);
            $unitPrice = $this->pricing->calculateUnitPrice($menuItem, $variations);

            $priced[] = [
                'menu_item' => $menuItem,
                'quantity' => $quantity,
                'variations' => $variations,
                'unit_price' => $unitPrice,
                'line_total' => round($unitPrice * $quantity, 2),
                'name' => $menuItem->name,
                'image_url' => $menuItem->image_url,
                'food_type' => $menuItem->food_type,
                'variant_labels' => $this->pricing->variantLabels($menuItem, $variations),
                'addon_labels' => $this->pricing->addonLabels($menuItem, $variations),
            ];
        }

        return $priced;
    }

    private function formatCatalogItem(MenuItem $item): MenuItem
    {
        $item->setAttribute('variant_groups', $item->variantGroups->map(fn ($group) => [
            'id' => $group->id,
            'name' => $group->name,
            'is_required' => (bool) $group->is_required,
            'options' => $group->options->where('active', true)->map(fn ($option) => [
                'id' => $option->id,
                'name' => $option->name,
                'price' => (float) $option->price,
                'is_default' => (bool) $option->is_default,
            ])->values(),
        ])->values());

        $item->setAttribute('addons', $item->addons->where('active', true)->map(fn ($addon) => [
            'id' => $addon->id,
            'name' => $addon->name,
            'price' => (float) $addon->price,
            'food_type' => $addon->food_type,
            'max_quantity' => (int) $addon->max_quantity,
        ])->values());

        return $item;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateOrderPayload(FoodOrderType $orderType, array $payload): void
    {
        if ($orderType === FoodOrderType::Delivery) {
            if (empty(trim((string) ($payload['delivery_address'] ?? '')))) {
                throw ValidationException::withMessages([
                    'delivery_address' => 'Delivery address is required.',
                ]);
            }

            if (empty(trim((string) ($payload['customer_mobile'] ?? '')))) {
                throw ValidationException::withMessages([
                    'customer_mobile' => 'Customer mobile is required for delivery orders.',
                ]);
            }
        }
    }

    private function resolveOrderType(string $value): FoodOrderType
    {
        $type = FoodOrderType::tryFrom($value);

        if (! $type) {
            throw ValidationException::withMessages([
                'order_type' => 'Invalid order type selected.',
            ]);
        }

        return $type;
    }

    private function resolvePaymentMethod(string $value): FoodPaymentMethod
    {
        $method = FoodPaymentMethod::tryFrom($value);

        if (! $method) {
            throw ValidationException::withMessages([
                'payment_method' => 'Invalid payment method selected.',
            ]);
        }

        return $method;
    }

    private function normalizeMobile(?string $mobile): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $mobile);

        return $digits !== '' ? $digits : null;
    }
}
