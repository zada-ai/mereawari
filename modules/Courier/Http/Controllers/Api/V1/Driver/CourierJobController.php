<?php

namespace Modules\Courier\Http\Controllers\Api\V1\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Support\CourierJobPresenter;

/**
 * @group Courier-Api-Driver-Jobs
 *
 * The driver's claimed jobs: list, detail, release, stop order and next-stop suggestion.
 */
class CourierJobController extends CourierApiController
{
    public function index(): JsonResponse
    {
        return $this->attempt(fn () => CourierOrder::query()
            ->where('claimed_by_driver_id', $this->driver()->id)
            ->whereIn('status', [CourierOrderStatus::Assigned->value, CourierOrderStatus::InProgress->value])
            ->with(['stops.proofs', 'parcels'])
            ->orderBy('claimed_at')
            ->get()
            ->map(fn ($order) => CourierJobPresenter::detail($order))
            ->all());
    }

    /**
     * Finished jobs this driver held, newest first. `tab=completed` is delivered jobs; `tab=cancelled`
     * is everything that ended without a (full) delivery: failed and cancelled. A job taken back off
     * the driver (released, or unassigned by a dispatcher) goes back to the pool and is not history.
     *
     * @queryParam tab string completed|cancelled. Default completed.
     * @queryParam page integer Default 1.
     */
    public function history(Request $request): JsonResponse
    {
        $v = $request->validate(['tab' => ['nullable', 'in:completed,cancelled'], 'page' => ['nullable', 'integer', 'min:1'], 'limit' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $statuses = ($v['tab'] ?? 'completed') === 'completed'
            ? [CourierOrderStatus::Completed->value]
            : [CourierOrderStatus::Failed->value, CourierOrderStatus::Cancelled->value];

        return $this->attempt(function () use ($v, $statuses) {
            $page = CourierOrder::query()
                ->where('claimed_by_driver_id', $this->driver()->id)
                ->whereIn('status', $statuses)
                ->with(['stops', 'parcels'])
                ->orderByRaw('COALESCE(cancelled_at, settled_at, updated_at) DESC')
                ->orderByDesc('id')
                ->paginate($v['limit'] ?? 15, ['*'], 'page', $v['page'] ?? 1);

            return [
                'items' => $page->getCollection()->map(fn ($o) => CourierJobPresenter::historyRow($o))->values()->all(),
                'page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ];
        });
    }

    public function show(string $id): JsonResponse
    {
        return $this->attempt(fn () => CourierJobPresenter::detail($this->ownedOrder($id)));
    }

    /** @bodyParam reason string Optional reason shown in the audit trail. */
    public function release(Request $request, string $id, CourierPoolService $pool): JsonResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;

        return $this->attempt(function () use ($id, $reason, $pool) {
            $pool->release($this->driver(), $id, $reason);

            return ['released' => true];
        });
    }

    /** @bodyParam stop_ids integer[] required Every remaining stop id, in the driver's chosen order. */
    public function sequence(Request $request, string $id, CourierStopService $stops): JsonResponse
    {
        $v = $request->validate(['stop_ids' => ['required', 'array', 'min:1'], 'stop_ids.*' => ['integer']]);

        return $this->attempt(fn () => CourierJobPresenter::detail(
            $stops->setDriverSequence($this->driver(), $id, $v['stop_ids'])
        ));
    }

    public function nextStop(Request $request, string $id, CourierStopService $stops): JsonResponse
    {
        $v = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return $this->attempt(function () use ($id, $v, $stops) {
            $order = $this->ownedOrder($id);
            $stop = $stops->suggestNextStop($order, (float) $v['latitude'], (float) $v['longitude']);

            return ['stop' => $stop ? CourierJobPresenter::stop($stop, $order) : null];
        });
    }

    private function ownedOrder(string $id): CourierOrder
    {
        return CourierOrder::query()
            ->whereKey($id)
            ->where('claimed_by_driver_id', $this->driver()->id)
            ->with(['stops.proofs', 'parcels'])
            ->firstOrFail();
    }
}
