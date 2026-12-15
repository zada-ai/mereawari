<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use App\Models\Request\Request;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Validation\ValidationException;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Services\FoodCancellationService;
use Modules\FoodDelivery\Services\FoodOrderRefundService;
use Modules\FoodDelivery\Services\FoodTripEnrichmentService;
use Modules\FoodDelivery\Services\FoodTripService;
use Modules\FoodDelivery\Transformers\FoodOrderTransformer;

/**
 * @group Food-Api-Driver-Trip-Outcomes
 *
 * Driver food-trip outcomes: redispatch, cancel order, or fail delivery.
 */
class FoodDriverTripOutcomeController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * FoodDriverTripOutcomeController constructor.
     *
     * @param FoodCancellationService $cancellations
     * @param FoodTripService $trips
     * @param FoodTripEnrichmentService $enrichment
     * @param FoodOrderTransformer $orderTransformer
     */
    public function __construct(
        private readonly FoodCancellationService $cancellations,
        private readonly FoodTripService $trips,
        private readonly FoodTripEnrichmentService $enrichment,
        private readonly FoodOrderTransformer $orderTransformer,
    ) {}

    /**
     * List driver-facing cancellation / fail-delivery reason codes.
     */
    public function reasons(): JsonResponse
    {
        return $this->success($this->cancellations->listReasons('driver'));
    }

    /**
     * Apply a trip outcome for the driver's assigned food request.
     *
     * @urlParam requestId string required Trip/request id.
     * @bodyParam outcome string required One of: redispatch, cancel_order, fail_delivery.
     * @bodyParam reason_code string optional Reason code from the reasons list.
     * @bodyParam note string optional Free-text note (max 500).
     * @bodyParam idempotency_key string optional Idempotency key for cancel/fail flows.
     */
    public function store(HttpRequest $httpRequest, string $requestId): JsonResponse
    {
        $driver = auth()->user()?->driver;
        abort_unless($driver, 403, 'Driver account required');

        $validated = $httpRequest->validate([
            'outcome' => ['required', 'string', 'in:redispatch,cancel_order,fail_delivery'],
            'reason_code' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $trip = Request::query()
            ->where('id', $requestId)
            ->where('transport_type', 'food')
            ->where('driver_id', $driver->id)
            ->firstOrFail();

        $order = FoodOrder::query()
            ->with(['store', 'items.menuItem', 'user', 'trip'])
            ->findOrFail($trip->food_order_id);

        $reasonCode = $validated['reason_code'] ?? null;
        $note = $validated['note'] ?? null;
        $idempotencyKey = $validated['idempotency_key'] ?? null;
        $outcome = $validated['outcome'];

        $order = match ($outcome) {
            'redispatch' => $this->handleRedispatch($order, $trip, $reasonCode, $note),
            'cancel_order' => $this->handleCancelOrder($order, $trip, $reasonCode, $note, $idempotencyKey),
            'fail_delivery' => $this->handleFailDelivery($order, $trip, $reasonCode, $note, $idempotencyKey),
            default => throw ValidationException::withMessages([
                'outcome' => 'Invalid outcome.',
            ]),
        };

        return $this->success([
            'outcome' => $outcome,
            'order' => $this->orderTransformer->transform($order),
            'food_delivery' => $this->enrichment->enrich(
                Request::query()->find($order->request_id) ?? $trip->fresh()
            ),
        ]);
    }

    /** Redispatch before pickup: release driver and find a replacement. */
    private function handleRedispatch(
        FoodOrder $order,
        Request $trip,
        ?string $reasonCode,
        ?string $note
    ): FoodOrder {
        if ((bool) $trip->is_trip_start || $order->status === FoodOrderStatus::PickedUp) {
            throw ValidationException::withMessages([
                'outcome' => 'Redispatch is only available before pickup.',
            ]);
        }

        return $this->trips->redispatchAfterDriverRelease(
            $order,
            $reasonCode ?: 'drv_other',
            $note
        );
    }

    /** Cancel the order before pickup on behalf of the driver. */
    private function handleCancelOrder(
        FoodOrder $order,
        Request $trip,
        ?string $reasonCode,
        ?string $note,
        ?string $idempotencyKey
    ): FoodOrder {
        if ((bool) $trip->is_trip_start || $order->status === FoodOrderStatus::PickedUp) {
            throw ValidationException::withMessages([
                'outcome' => 'After pickup use failed delivery instead of cancel order.',
            ]);
        }

        return $this->cancellations->executeCancel(
            $order,
            FoodOrderRefundService::CANCELLED_BY_DRIVER,
            FoodOrderStatus::CancelledByDriver,
            $reasonCode ?: 'drv_other',
            $note,
            $idempotencyKey
        );
    }

    /** Mark failed delivery after pickup, enforcing contact wait when configured. */
    private function handleFailDelivery(
        FoodOrder $order,
        Request $trip,
        ?string $reasonCode,
        ?string $note,
        ?string $idempotencyKey
    ): FoodOrder {
        if (! (bool) $trip->is_trip_start && $order->status !== FoodOrderStatus::PickedUp) {
            throw ValidationException::withMessages([
                'outcome' => 'Failed delivery is only available after pickup.',
            ]);
        }

        $contactSeconds = max(0, (int) (get_settings('food_fail_contact_seconds') ?: 360));
        $startedAt = $this->asCarbon(
            $trip->trip_start_time ?? $trip->updated_at ?? $trip->accepted_at ?? $trip->created_at
        );
        if ($contactSeconds > 0 && $startedAt) {
            $elapsed = $startedAt->diffInSeconds(now());
            if ($elapsed < $contactSeconds) {
                throw ValidationException::withMessages([
                    'outcome' => sprintf(
                        'Please wait %d more seconds after arriving / starting delivery before marking failed delivery.',
                        max(1, $contactSeconds - $elapsed)
                    ),
                ]);
            }
        }

        return $this->cancellations->executeFailedDelivery(
            $order,
            $reasonCode ?: 'drv_cust_unreachable',
            $note,
            $idempotencyKey
        );
    }

    /** Coerce mixed datetime values to Carbon, or null when unparseable. */
    private function asCarbon(mixed $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
