<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use App\Models\Request\Request;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Services\PharmacyCancellationService;
use Modules\Pharmacy\Services\PharmacyOrderRefundService;
use Modules\Pharmacy\Services\PharmacyTripEnrichmentService;
use Modules\Pharmacy\Services\PharmacyTripService;
use Modules\Pharmacy\Transformers\PharmacyOrderTransformer;

/**
 * @group Pharmacy-Api-Driver-Trip-Outcomes
 *
 * Driver pharmacy-trip outcomes: redispatch, cancel order, or fail delivery.
 */
class PharmacyDriverTripOutcomeController extends Controller
{
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly PharmacyCancellationService $cancellations,
        private readonly PharmacyTripService $trips,
        private readonly PharmacyTripEnrichmentService $enrichment,
        private readonly PharmacyOrderTransformer $orderTransformer,
    ) {
    }

    public function reasons(): JsonResponse
    {
        return $this->success($this->cancellations->listReasons('driver'));
    }

    /**
     * @bodyParam outcome string required One of: redispatch, cancel_order, fail_delivery.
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
            ->where('transport_type', 'pharmacy')
            ->where('driver_id', $driver->id)
            ->firstOrFail();

        $order = PharmacyOrder::query()->with(['store', 'items.product', 'user', 'trip'])->findOrFail($trip->pharmacy_order_id);

        $reasonCode = $validated['reason_code'] ?? null;
        $note = $validated['note'] ?? null;
        $idempotencyKey = $validated['idempotency_key'] ?? null;
        $outcome = $validated['outcome'];

        $order = match ($outcome) {
            'redispatch' => $this->handleRedispatch($order, $trip, $reasonCode, $note),
            'cancel_order' => $this->handleCancelOrder($order, $trip, $reasonCode, $note, $idempotencyKey),
            'fail_delivery' => $this->handleFailDelivery($order, $trip, $reasonCode, $note, $idempotencyKey),
            default => throw ValidationException::withMessages(['outcome' => 'Invalid outcome.']),
        };

        return $this->success([
            'outcome' => $outcome,
            'order' => $this->orderTransformer->transform($order),
            'pharmacy_delivery' => $this->enrichment->enrich(Request::query()->find($order->request_id) ?? $trip->fresh()),
        ]);
    }

    private function handleRedispatch(PharmacyOrder $order, Request $trip, ?string $reasonCode, ?string $note): PharmacyOrder
    {
        if ((bool) $trip->is_trip_start || $order->status === PharmacyOrderStatus::PickedUp) {
            throw ValidationException::withMessages(['outcome' => 'Redispatch is only available before pickup.']);
        }

        return $this->trips->redispatchAfterDriverRelease($order, $reasonCode ?: 'drv_other', $note);
    }

    private function handleCancelOrder(PharmacyOrder $order, Request $trip, ?string $reasonCode, ?string $note, ?string $idempotencyKey): PharmacyOrder
    {
        if ((bool) $trip->is_trip_start || $order->status === PharmacyOrderStatus::PickedUp) {
            throw ValidationException::withMessages(['outcome' => 'After pickup use failed delivery instead of cancel order.']);
        }

        return $this->cancellations->executeCancel(
            $order,
            PharmacyOrderRefundService::CANCELLED_BY_DRIVER,
            PharmacyOrderStatus::CancelledByDriver,
            $reasonCode ?: 'drv_other',
            $note,
            $idempotencyKey
        );
    }

    private function handleFailDelivery(PharmacyOrder $order, Request $trip, ?string $reasonCode, ?string $note, ?string $idempotencyKey): PharmacyOrder
    {
        if (! (bool) $trip->is_trip_start && $order->status !== PharmacyOrderStatus::PickedUp) {
            throw ValidationException::withMessages(['outcome' => 'Failed delivery is only available after pickup.']);
        }

        $contactSeconds = max(0, (int) (get_settings('pharmacy_fail_contact_seconds') ?: 360));
        $startedAt = $this->asCarbon($trip->trip_start_time ?? $trip->updated_at ?? $trip->accepted_at ?? $trip->created_at);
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

        return $this->cancellations->executeFailedDelivery($order, $reasonCode ?: 'drv_cust_unreachable', $note, $idempotencyKey);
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
