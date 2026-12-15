<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Driver\Cod\DriverSettlement;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Services\DriverCodLedgerService;
use Modules\FoodDelivery\Services\DriverCodSettlementService;
use Modules\Grocery\Enums\GroceryPaymentMethod;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Pharmacy\Enums\PharmacyPaymentMethod;
use Modules\Pharmacy\Models\PharmacyOrder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @group Food-Admin-Cod-Settlements
 *
 * Admin COD cash settlement dashboard, driver balances, and remittance actions.
 */
class CodSettlementController extends Controller
{
    /**
     * CodSettlementController constructor.
     *
     * @param DriverCodSettlementService $settlements
     * @param DriverCodLedgerService $ledger
     */
    public function __construct(
        private readonly DriverCodSettlementService $settlements,
        private readonly DriverCodLedgerService $ledger,
    ) {
    }

    /**
     * Render the COD settlements admin dashboard page with summary stats.
     */
    public function index(): InertiaResponse
    {
        return Inertia::render('food-delivery/admin/cod-settlements/index', [
            'app_for' => env('APP_FOR'),
            'stats' => $this->settlements->adminDashboardStats(),
            'currency_symbol' => get_settings('currency_symbol') ?: '',
        ]);
    }

    /**
     * JSON refresh of COD dashboard summary stats.
     */
    public function dashboard(): JsonResponse
    {
        return response()->json([
            'stats' => $this->settlements->adminDashboardStats(),
            'currency_symbol' => get_settings('currency_symbol') ?: '',
        ]);
    }

    /**
     * Paginated driver COD balances filtered by status or search.
     */
    public function drivers(Request $request): JsonResponse
    {
        $status = $request->string('status')->toString();
        $search = $request->string('search')->toString();

        $query = DriverCodBalance::query()
            ->with(['driver:id,name,mobile,email'])
            ->when($status === 'blocked', fn ($q) => $q->whereNotNull('cod_blocked_at'))
            ->when($status === 'outstanding', fn ($q) => $q->where('outstanding_amount', '>', 0))
            ->when($status === 'overdue', function ($q) {
                $q->where('outstanding_amount', '>', 0)
                    ->where(function ($inner) {
                        $inner->whereNull('last_settlement_at')
                            ->orWhere('last_settlement_at', '<', now()->subDays(7));
                    });
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('driver', function ($d) use ($search) {
                    $d->where('name', 'like', '%'.$search.'%')
                        ->orWhere('mobile', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('outstanding_amount');

        $paginator = $query->paginate(20);
        $timezone = $this->adminTimezone();

        return response()->json([
            'results' => collect($paginator->items())->map(fn (DriverCodBalance $row) => [
                'driver_id' => $row->driver_id,
                'name' => $row->driver?->name,
                'mobile' => $row->driver?->mobile,
                'outstanding_amount' => (float) $row->outstanding_amount,
                'lifetime_collected' => (float) $row->lifetime_collected,
                'lifetime_remitted' => (float) $row->lifetime_remitted,
                'last_cod_at' => $this->formatAdminTime($row->last_cod_at, $timezone),
                'converted_last_cod_at' => $this->formatAdminTime($row->last_cod_at, $timezone),
                'last_settlement_at' => $this->formatAdminTime($row->last_settlement_at, $timezone),
                'converted_last_settlement_at' => $this->formatAdminTime($row->last_settlement_at, $timezone),
                'cod_blocked' => (bool) $row->cod_blocked_at,
            ])->values(),
            'paginator' => $paginator,
        ]);
    }

    /**
     * Driver COD detail: balance, ledger, settlements, and recent COD orders.
     */
    public function driverShow(int $id): JsonResponse
    {
        $driver = Driver::query()->findOrFail($id);
        $balance = $this->ledger->getOrCreateBalance($id);
        $dashboard = $this->settlements->driverDashboard($id);
        $timezone = $this->adminTimezone();

        $ledger = DriverCashLedger::query()
            ->where('driver_id', $id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (DriverCashLedger $row) => [
                'id' => $row->id,
                'entry_type' => $row->entry_type,
                'direction' => $row->direction,
                'amount' => (float) $row->amount,
                'balance_after' => (float) $row->balance_after,
                'food_order_id' => $row->food_order_id,
                'settlement_id' => $row->settlement_id,
                'meta' => $row->meta,
                'created_at' => $this->formatAdminTime($row->created_at, $timezone),
                'converted_created_at' => $this->formatAdminTime($row->created_at, $timezone),
            ])
            ->values();

        $settlements = DriverSettlement::query()
            ->where('driver_id', $id)
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn (DriverSettlement $row) => [
                'id' => $row->id,
                'reference_no' => $row->reference_no,
                'amount' => (float) $row->amount,
                'method' => $row->method,
                'status' => $row->status,
                'submitted_at' => $this->formatAdminTime($row->submitted_at, $timezone),
                'paid_at' => $this->formatAdminTime($row->paid_at, $timezone),
                'verified_at' => $this->formatAdminTime($row->verified_at, $timezone),
                'created_at' => $this->formatAdminTime($row->created_at, $timezone),
                'converted_created_at' => $this->formatAdminTime($row->created_at, $timezone),
            ])
            ->values();

        $codOrderColumns = ['id', 'order_no', 'total_price', 'store_net_amount', 'admin_commission_amount', 'delivery_fee_driver_amount', 'delivery_fee_platform_amount', 'settlement_finalized_at', 'is_paid'];

        $foodCodOrders = FoodOrder::query()
            ->where('payment_opt', 1)
            ->whereNotNull('settlement_finalized_at')
            ->whereHas('trip', fn ($q) => $q->where('driver_id', $id))
            ->latest('settlement_finalized_at')
            ->limit(30)
            ->get($codOrderColumns)
            ->map(fn (FoodOrder $order) => $this->mapCodOrder($order, 'food', $timezone));

        $groceryCodOrders = GroceryOrder::query()
            ->where('payment_method', GroceryPaymentMethod::Cash)
            ->whereNotNull('settlement_finalized_at')
            ->whereHas('trip', fn ($q) => $q->where('driver_id', $id))
            ->latest('settlement_finalized_at')
            ->limit(30)
            ->get($codOrderColumns)
            ->map(fn (GroceryOrder $order) => $this->mapCodOrder($order, 'grocery', $timezone));

        $pharmacyCodOrders = PharmacyOrder::query()
            ->where('payment_method', PharmacyPaymentMethod::Cash)
            ->whereNotNull('settlement_finalized_at')
            ->whereHas('trip', fn ($q) => $q->where('driver_id', $id))
            ->latest('settlement_finalized_at')
            ->limit(30)
            ->get($codOrderColumns)
            ->map(fn (PharmacyOrder $order) => $this->mapCodOrder($order, 'pharmacy', $timezone));

        $codOrders = $foodCodOrders
            ->concat($groceryCodOrders)
            ->concat($pharmacyCodOrders)
            ->sortByDesc(fn ($row) => $row['settlement_finalized_at_raw'])
            ->take(30)
            ->values()
            ->map(fn ($row) => collect($row)->except('settlement_finalized_at_raw')->all());

        return response()->json([
            'driver' => [
                'id' => $driver->id,
                'name' => $driver->name,
                'mobile' => $driver->mobile,
            ],
            'balance' => $balance,
            'dashboard' => $dashboard,
            'ledger' => $ledger,
            'settlements' => $settlements,
            'cod_orders' => $codOrders,
        ]);
    }

    /** Normalize a Food/Grocery/Pharmacy COD order row into a common shape for the driver-detail screen. */
    private function mapCodOrder(FoodOrder|GroceryOrder|PharmacyOrder $order, string $module, string $timezone): array
    {
        return [
            'id' => $order->id,
            'module' => $module,
            'order_no' => $order->order_no,
            'total_price' => (float) $order->total_price,
            'store_net_amount' => (float) ($order->store_net_amount ?? 0),
            'admin_commission_amount' => (float) ($order->admin_commission_amount ?? 0),
            'delivery_fee_driver_amount' => (float) ($order->delivery_fee_driver_amount ?? 0),
            'delivery_fee_platform_amount' => (float) ($order->delivery_fee_platform_amount ?? 0),
            'settlement_finalized_at' => $this->formatAdminTime($order->settlement_finalized_at, $timezone),
            'converted_settlement_finalized_at' => $this->formatAdminTime($order->settlement_finalized_at, $timezone),
            'settlement_finalized_at_raw' => (string) $order->settlement_finalized_at,
            'is_paid' => (bool) $order->is_paid,
        ];
    }

    /**
     * Paginated list of driver settlement records, optionally by status.
     */
    public function settlements(Request $request): JsonResponse
    {
        $status = $request->string('status')->toString();

        $paginator = DriverSettlement::query()
            ->with(['driver:id,name,mobile'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20);

        return response()->json([
            'results' => $paginator->items(),
            'paginator' => $paginator,
        ]);
    }

    /**
     * Approve a pending driver settlement remittance.
     */
    public function approve(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $settlement = DriverSettlement::query()->findOrFail($id);
        $settlement = $this->settlements->approve(
            $settlement,
            auth()->id(),
            $validated['notes'] ?? null
        );

        return response()->json([
            'successMessage' => 'Settlement approved.',
            'settlement' => $settlement,
        ]);
    }

    /**
     * Reject a pending driver settlement with a required reason.
     */
    public function reject(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $settlement = DriverSettlement::query()->findOrFail($id);
        $settlement = $this->settlements->reject($settlement, $validated['reason'], auth()->id());

        return response()->json([
            'successMessage' => 'Settlement rejected.',
            'settlement' => $settlement,
        ]);
    }

    /**
     * Record a COD remittance (cash/bank/UPI) or wallet adjustment as paid.
     */
    public function markPaid(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'driver_id' => ['required', 'integer', 'exists:drivers,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'string', 'in:cash_office,bank_transfer,upi,wallet_adjust,auto_wallet_deduct'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'external_ref' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        if ($validated['method'] === 'wallet_adjust') {
            $settlement = $this->settlements->walletOffset(
                (int) $validated['driver_id'],
                (float) $validated['amount'],
                auth()->id(),
                $validated['notes'] ?? null,
                $validated['idempotency_key'] ?? null
            );
        } else {
            $settlement = $this->settlements->markPaid(
                (int) $validated['driver_id'],
                (float) $validated['amount'],
                $validated['method'],
                auth()->id(),
                $validated['notes'] ?? null,
                $validated['external_ref'] ?? null,
                null,
                $validated['idempotency_key'] ?? null
            );
        }

        return response()->json([
            'successMessage' => 'Settlement recorded.',
            'settlement' => $settlement,
        ], 201);
    }

    /**
     * Apply a manual COD balance adjustment (increase or decrease payable).
     */
    public function adjust(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'driver_id' => ['required', 'integer', 'exists:drivers,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason_code' => ['required', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'increase_payable' => ['nullable', 'boolean'],
        ]);

        $adjustment = $this->settlements->adjust(
            (int) $validated['driver_id'],
            (float) $validated['amount'],
            $validated['reason_code'],
            $validated['notes'] ?? null,
            auth()->id(),
            (bool) ($validated['increase_payable'] ?? false)
        );

        return response()->json([
            'successMessage' => 'Adjustment applied.',
            'adjustment' => $adjustment,
        ], 201);
    }

    /**
     * Offset outstanding COD against the driver's wallet balance.
     */
    public function walletOffset(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'driver_id' => ['required', 'integer', 'exists:drivers,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $settlement = $this->settlements->walletOffset(
            (int) $validated['driver_id'],
            (float) $validated['amount'],
            auth()->id(),
            $validated['notes'] ?? null
        );

        return response()->json([
            'successMessage' => 'Wallet offset applied.',
            'settlement' => $settlement,
        ], 201);
    }

    /**
     * Export or return COD reports (pending, paid, or settlements) as CSV/JSON.
     */
    public function reports(Request $request): StreamedResponse|JsonResponse
    {
        $type = $request->string('type')->toString() ?: 'pending';
        $format = $request->string('format')->toString() ?: 'csv';
        $from = $request->string('from')->toString();
        $to = $request->string('to')->toString();

        if ($format === 'json') {
            return response()->json([
                'type' => $type,
                'rows' => $this->settlements->reportRows($type, $from, $to),
            ]);
        }

        $filename = 'cod-'.$type.'-'.now()->format('Ymd-His').'.csv';

        return Response::streamDownload(function () use ($type, $from, $to) {
            $out = fopen('php://output', 'w');
            $rows = $this->settlements->reportRows($type, $from, $to);
            if ($rows !== []) {
                fputcsv($out, array_keys($rows[0]));
                foreach ($rows as $row) {
                    fputcsv($out, $row);
                }
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /** Resolve timezone for admin-facing datetime display. */
    private function adminTimezone(): string
    {
        return auth()->user()?->timezone ?: (string) config('app.timezone');
    }

    /** Convert a datetime value into the admin user's timezone string. */
    private function formatAdminTime(mixed $time, ?string $timezone = null): ?string
    {
        if ($time === null || $time === '') {
            return null;
        }

        return get_converted_time($time, $timezone ?: $this->adminTimezone());
    }
}
