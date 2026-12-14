<?php

namespace Modules\Pharmacy\Services;

use App\Base\Constants\Auth\Role as RoleConstant;
use App\Models\Country;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\Enums\PharmacyOrderChannel;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Enums\PharmacyOrderType;
use Modules\Pharmacy\Enums\PharmacyPosPaymentMethod;
use Modules\Pharmacy\Models\PharmacyCategory;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyOrderItem;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * @group Pharmacy-Service-Pos
 *
 * Store portal POS catalog, quoting, walk-in customer resolution, and counter order creation.
 *
 * Unlike online checkout (PharmacyCheckoutService, cart-bound and always Delivery),
 * a POS sale is built directly from a staff-entered item list, is paid in full at
 * the counter, and is created straight through to "ready for pickup" then
 * immediately completed — the customer is standing at the till, not waiting on a
 * driver. Completion reuses PharmacyOrderService::markComplete() so settlement,
 * stock, and reporting all stay on the exact same path as every other order.
 */
class PharmacyPosService
{
    private const WALK_IN_EMAIL = 'pos-walk-in@pharmacy.local';

    public function __construct(private readonly PharmacyOrderService $orders)
    {
    }

    /**
     * Active catalog categories and available products for the store POS.
     *
     * @return Collection<int, PharmacyCategory>
     */
    public function getCatalog(PharmacyStore $store): Collection
    {
        return PharmacyCategory::query()
            ->where('pharmacy_store_id', $store->id)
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
     * @param  array<int, array{pharmacy_product_id: int, quantity: int}>  $lines
     * @return array{lines: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function quote(PharmacyStore $store, array $lines): array
    {
        $pricedLines = $this->priceLines($store, $lines);

        return [
            'lines' => array_map(fn (array $line) => [
                'pharmacy_product_id' => $line['product']->id,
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
     * PharmacyOrderService::markComplete() — a counter sale has no separate
     * "picking" stage since the customer already has the goods in hand.
     *
     * @param  array{
     *   payment_method: string,
     *   customer_name?: string|null,
     *   customer_mobile?: string|null,
     *   notes?: string|null,
     *   items: array<int, array{pharmacy_product_id: int, quantity: int}>
     * }  $payload
     */
    public function createOrder(PharmacyStore $store, User $staff, array $payload): PharmacyOrder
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
            $order = PharmacyOrder::create([
                'user_id' => $customer->id,
                'pharmacy_store_id' => $store->id,
                'order_no' => PharmacyOrderService::generateOrderNo(),
                'status' => PharmacyOrderStatus::ReadyForPickup,
                'channel' => PharmacyOrderChannel::Pos,
                'type' => PharmacyOrderType::Pickup,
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
                PharmacyOrderItem::create([
                    'pharmacy_order_id' => $order->id,
                    'pharmacy_product_id' => $line['product']->id,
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
            'email' => $email ?: 'pos-'.Str::lower(Str::random(8)).'@pharmacy.local',
            'mobile' => $mobile ?: 'POS'.random_int(1000000, 9999999),
            'country' => $countryId,
            'password' => bcrypt(Str::random(32)),
            'active' => true,
        ]);

        $user->attachRole(RoleConstant::USER);

        return $user;
    }

    /**
     * @param  array<int, array{pharmacy_product_id: int, quantity: int}>  $lines
     * @return array<int, array{product: PharmacyProduct, quantity: int, unit_price: float, line_total: float, name: string}>
     */
    private function priceLines(PharmacyStore $store, array $lines): array
    {
        $priced = [];

        foreach ($lines as $line) {
            $product = PharmacyProduct::query()
                ->where('id', $line['pharmacy_product_id'])
                ->where('pharmacy_store_id', $store->id)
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

    private function resolvePaymentMethod(string $value): PharmacyPosPaymentMethod
    {
        $method = PharmacyPosPaymentMethod::tryFrom($value);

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
