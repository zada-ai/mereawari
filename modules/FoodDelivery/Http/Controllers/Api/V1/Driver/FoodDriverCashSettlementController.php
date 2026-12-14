<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Driver\Cod\DriverSettlement;
use Modules\FoodDelivery\Services\DriverCodSettlementService;

/**
 * @group Food-Api-Driver-Cash-Settlements
 *
 * Driver COD cash dashboard, ledger, and settlement remittance requests.
 */
class FoodDriverCashSettlementController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * FoodDriverCashSettlementController constructor.
     *
     * @param DriverCodSettlementService $settlements
     */
    public function __construct(
        private readonly DriverCodSettlementService $settlements,
    ) {
    }

    /**
     * Return COD balance / settlement summary for the authenticated driver.
     */
    public function dashboard(): JsonResponse
    {
        $driver = auth()->user()?->driver;
        if (! $driver) {
            return response()->json(['success' => false, 'message' => 'Driver not found.'], 403);
        }

        return $this->success($this->settlements->driverDashboard((int) $driver->id));
    }

    /**
     * Paginated cash ledger entries, optionally filtered by date range.
     *
     * @queryParam from date optional Inclusive start date (Y-m-d).
     * @queryParam to date optional Inclusive end date (Y-m-d).
     * @queryParam per_page integer optional Page size (1–50, default 20).
     */
    public function ledger(Request $request): JsonResponse
    {
        $driver = auth()->user()?->driver;
        if (! $driver) {
            return response()->json(['success' => false, 'message' => 'Driver not found.'], 403);
        }

        $query = DriverCashLedger::query()
            ->where('driver_id', $driver->id)
            ->latest();

        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->string('from')->toString());
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->string('to')->toString());
        }

        $paginator = $query->paginate(min(50, max(1, (int) $request->query('per_page', 20))));

        return $this->success(
            collect($paginator->items())->map(fn (DriverCashLedger $row) => [
                'id' => $row->id,
                'entry_type' => $row->entry_type,
                'direction' => $row->direction,
                'amount' => (float) $row->amount,
                'balance_after' => (float) $row->balance_after,
                'food_order_id' => $row->food_order_id,
                'settlement_id' => $row->settlement_id,
                'meta' => $row->meta,
                'created_at' => $row->converted_created_at,
                'converted_created_at' => $row->converted_created_at,
            ])->values()->all(),
            $this->paginationMeta($paginator)
        );
    }

    /**
     * Paginated settlement remittance requests for the driver.
     *
     * @queryParam per_page integer optional Page size (1–50, default 20).
     */
    public function settlements(Request $request): JsonResponse
    {
        $driver = auth()->user()?->driver;
        if (! $driver) {
            return response()->json(['success' => false, 'message' => 'Driver not found.'], 403);
        }

        $paginator = DriverSettlement::query()
            ->where('driver_id', $driver->id)
            ->latest()
            ->paginate(min(50, max(1, (int) $request->query('per_page', 20))));

        return $this->success(
            collect($paginator->items())->map(fn (DriverSettlement $row) => $this->mapSettlement($row))->values()->all(),
            $this->paginationMeta($paginator)
        );
    }

    /**
     * Submit a COD remittance / settlement request.
     *
     * @bodyParam amount number required Amount to settle (min 0.01).
     * @bodyParam method string required One of: cash_office, bank_transfer, upi, wallet_adjust.
     * @bodyParam notes string optional Driver notes (max 1000).
     * @bodyParam external_ref string optional External reference (max 120).
     * @bodyParam idempotency_key string optional Idempotency key (max 120).
     */
    public function store(Request $request): JsonResponse
    {
        $driver = auth()->user()?->driver;
        if (! $driver) {
            return response()->json(['success' => false, 'message' => 'Driver not found.'], 403);
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'string', 'in:cash_office,bank_transfer,upi,wallet_adjust'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'external_ref' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $settlement = $this->settlements->submitRequest(
            (int) $driver->id,
            (float) $validated['amount'],
            $validated['method'],
            $validated['notes'] ?? null,
            $validated['external_ref'] ?? null,
            $validated['idempotency_key'] ?? null
        );

        return $this->success($this->mapSettlement($settlement), [], 201);
    }

    /**
     * Cancel a pending settlement request owned by the driver.
     *
     * @urlParam id string required Settlement id.
     */
    public function cancel(string $id): JsonResponse
    {
        $driver = auth()->user()?->driver;
        if (! $driver) {
            return response()->json(['success' => false, 'message' => 'Driver not found.'], 403);
        }

        $settlement = DriverSettlement::query()->findOrFail($id);
        $settlement = $this->settlements->cancelRequest($settlement, (int) $driver->id);

        return $this->success($this->mapSettlement($settlement));
    }

    /**
     * Map a settlement model to the API payload shape.
     *
     * @return array<string, mixed>
     */
    private function mapSettlement(DriverSettlement $row): array
    {
        return [
            'id' => $row->id,
            'reference_no' => $row->reference_no,
            'amount' => (float) $row->amount,
            'method' => $row->method,
            'status' => $row->status,
            'external_ref' => $row->external_ref,
            'driver_notes' => $row->driver_notes,
            'admin_notes' => $row->admin_notes,
            'rejected_reason' => $row->rejected_reason,
            'submitted_at' => $this->convertedTime($row->submitted_at),
            'converted_submitted_at' => $this->convertedTime($row->submitted_at),
            'paid_at' => $this->convertedTime($row->paid_at),
            'converted_paid_at' => $this->convertedTime($row->paid_at),
            'verified_at' => $this->convertedTime($row->verified_at),
            'converted_verified_at' => $this->convertedTime($row->verified_at),
            'created_at' => $this->convertedTime($row->created_at),
            'converted_created_at' => $this->convertedTime($row->created_at),
        ];
    }

    /** Convert a timestamp into the authenticated user's timezone string. */
    private function convertedTime(mixed $time): ?string
    {
        if ($time === null || ! auth()->user()) {
            return null;
        }

        $timezone = auth()->user()->timezone ?: config('app.timezone');

        return get_converted_time($time, $timezone);
    }
}
