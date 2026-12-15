<?php

namespace Modules\Grocery\Services;

use App\Base\Constants\Auth\Role as RoleConstant;
use App\Models\Country;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Grocery\Enums\GroceryOrderChannel;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Enums\GroceryOrderType;
use Modules\Grocery\Enums\GroceryPosPaymentMethod;
use Modules\Grocery\Models\GroceryCategory;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Grocery\Models\GroceryOrderItem;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Models\GroceryStore;

/**
 * @group Grocery-Service-Pos
 *
 * Store portal POS catalog, quoting, walk-in customer resolution, and counter order creation.
 *
 * Unlike online checkout (GroceryCheckoutService, cart-bound and always Delivery),
 * a POS sale is built directly from a staff-entered item list, is paid in full at
 * the counter, and is created straight through to "ready for pickup" then
 * immediately completed — the customer is standing at the till, not waiting on a
 * driver. Completion reuses GroceryOrderService::markComplete() so settlement,
 * stock, and reporting all stay on the exact same path as every other order.
 */
class GroceryPosService
{
    private const WALK_IN_EMAIL = 'pos-walk-in@grocery.local';

    public function __construct(private readonly GroceryOrderService $orders)
    {
    }

    /**
     * Active catalog categories and available products for the store POS.
     *
     * @return Collection<int, GroceryCategory>
     */
    public function getCatalog(GroceryStore $store): Collection
    {
        return GroceryCategory::query()
            ->where('grocery_store_id', $store->id)
            ->where('active', true)
            ->with([
                'products' => fn ($query) => $query
                    ->where('active', true)
                    ->where('is_available', true)
                    ->orderBy('sort_order'),
            ])
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Price POS order lines and return line details plus order totals.
     *
     * @param  array<int, array{grocery_product_id: int, quantity: int}>  $lines
     * @return array{lines: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function quote(GroceryStore $store, array $lines): array
    {
        $pricedLines = $this->priceLines($store, $lines);

        return [
            'lines' => array_map(fn (array $line) => [
                'grocery_product_id' => $line['product']->id,
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'line_total' => $line['line_total'],
                'name' => $line['name'],
            ], $pricedLines),
            'totals' => $this->calculateTotals($pricedLines),
        ];
    }

    /**
     * Create a paid POS order (walk-in / counter) for the store and staff placer.
     *
     * Creates straight through to ReadyForPickup and immediately completes it via
     * GroceryOrderService::markComplete() — a counter sale has no separate
     * "picking" stage since the customer already has the goods in hand.
     *
     * @param  array{
     *   payment_method: string,
     *   customer_name?: string|null,
     *   customer_mobile?: string|null,
     *   notes?: string|null,
     *   items: array<int, array{grocery_product_id: int, quantity: int}>
     * }  $payload
     */
    public function createOrder(GroceryStore $store, User $staff, array $payload): GroceryOrder
    {
        $tender = $this->resolvePaymentMethod($payload['payment_method'] ?? '');
        $pricedLines = $this->priceLines($store, $payload['items'] ?? []);

        if ($pricedLines === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one item to the order.',
            ]);
        }

        $totals = $this->calculateTotals($pricedLines);
        $customer = $this->resolveCustomer([
            'name' => $payload['customer_name'] ?? null,
            'mobile' => $payload['customer_mobile'] ?? null,
        ]);

        $notes = trim((string) ($payload['notes'] ?? ''));
        $notes = trim('POS tender: '.$tender->label().($notes !== '' ? "\n".$notes : ''));

        $order = DB::transaction(function () use ($store, $staff, $payload, $tender, $pricedLines, $totals, $customer, $notes) {
            $order = GroceryOrder::create([
                'user_id' => $customer->id,
                'grocery_store_id' => $store->id,
                'order_no' => GroceryOrderService::generateOrderNo(),
                'status' => GroceryOrderStatus::ReadyForPickup,
                'channel' => GroceryOrderChannel::Pos,
                'type' => GroceryOrderType::Pickup,
                'customer_name' => $payload['customer_name'] ?? $customer->name,
                'customer_mobile' => $payload['customer_mobile'] ?? $customer->mobile,
                'placed_by_user_id' => $staff->id,
                'base_price' => $totals['subtotal'],
                'total_price' => $totals['total'],
                'delivery_fee' => 0,
                'service_tax' => 0,
                'convenience_fee' => 0,
                'discount' => 0,
                'store_price' => $totals['subtotal'],
                'payment_method' => $tender->orderPaymentMethod(),
                'is_paid' => true,
                'notes' => $notes !== '' ? $notes : null,
                'otp' => (string) random_int(1000, 9999),
            ]);

            foreach ($pricedLines as $line) {
                GroceryOrderItem::create([
                    'grocery_order_id' => $order->id,
                    'grocery_product_id' => $line['product']->id,
                    'quantity' => $line['quantity'],
                    'base_price' => $line['unit_price'],
                    'price' => $line['line_total'],
                ]);

                $line['product']->decrement('stock_qty', $line['quantity']);
            }

            return $order;
        });

        return $this->orders->markComplete($store, (string) $order->id);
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
            'email' => $email ?: 'pos-'.Str::lower(Str::random(8)).'@grocery.local',
            'mobile' => $mobile ?: 'POS'.random_int(1000000, 9999999),
            'country' => $countryId,
            'password' => bcrypt(Str::random(32)),
            'active' => true,
        ]);

        $user->attachRole(RoleConstant::USER);

        return $user;
    }

    /**
     * @param  array<int, array{grocery_product_id: int, quantity: int}>  $lines
     * @return array<int, array{product: GroceryProduct, quantity: int, unit_price: float, line_total: float, name: string}>
     */
    private function priceLines(GroceryStore $store, array $lines): array
    {
        $priced = [];

        foreach ($lines as $line) {
            $product = GroceryProduct::query()
                ->where('id', $line['grocery_product_id'])
                ->where('grocery_store_id', $store->id)
                ->where('active', true)
                ->where('is_available', true)
                ->first();

            if (! $product) {
                throw ValidationException::withMessages([
                    'items' => 'One or more products are unavailable for this store. Refresh the POS catalog and try again.',
                ]);
            }

            $quantity = max(1, (int) ($line['quantity'] ?? 1));

            if ($product->stock_qty < $quantity) {
                throw ValidationException::withMessages([
                    'items' => "Not enough stock for {$product->name} (".$product->stock_qty.' left).',
                ]);
            }

            $unitPrice = (float) $product->effective_price;

            $priced[] = [
                'product' => $product,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => round($unitPrice * $quantity, 2),
                'name' => $product->name,
            ];
        }

        return $priced;
    }

    /**
     * @param  array<int, array{line_total: float}>  $pricedLines
     * @return array{subtotal: float, total: float}
     */
    private function calculateTotals(array $pricedLines): array
    {
        $subtotal = round(array_sum(array_column($pricedLines, 'line_total')), 2);

        return [
            'subtotal' => $subtotal,
            'total' => $subtotal,
        ];
    }

    private function resolvePaymentMethod(string $value): GroceryPosPaymentMethod
    {
        $method = GroceryPosPaymentMethod::tryFrom($value);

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
