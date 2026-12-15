<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierDispute;
use Modules\Courier\Services\CourierDisputeService;

/**
 * @group Courier-Admin-Disputes
 *
 * Problems customers reported on delivered jobs: review the photos and decide on a wallet refund.
 */
class CourierDisputeController extends Controller
{
    public function __construct(private readonly CourierDisputeService $disputes)
    {
    }

    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), ['open', 'approved', 'rejected'], true) ? $request->query('status') : 'open';

        $page = CourierDispute::query()
            ->with(['order:id,order_no,total_price,payment_method', 'user:id,name,mobile', 'driver:id,name,mobile'])
            ->where('status', $status)
            ->orderBy('created_at', $status === 'open' ? 'asc' : 'desc')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('courier/admin/disputes/index', [
            'status' => $status,
            'counts' => CourierDispute::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'can_charge_driver' => $this->disputes->driverChargeAllowed(),
            'reasons' => CourierDisputeService::REASONS,
            'disputes' => [
                'data' => $page->getCollection()->map(fn (CourierDispute $d) => [
                    'id' => $d->id,
                    'order_id' => $d->courier_order_id,
                    'order_no' => $d->order?->order_no,
                    'order_total' => (float) $d->order?->total_price,
                    'payment_method' => $d->order?->payment_method,
                    'customer' => $d->user ? ['name' => $d->user->name, 'mobile' => $d->user->mobile] : null,
                    'driver' => $d->driver ? ['name' => $d->driver->name, 'mobile' => $d->driver->mobile] : null,
                    'reason_code' => $d->reason_code,
                    'note' => $d->note,
                    'photos' => $d->photoUrls(),
                    'status' => $d->status,
                    'max_refund' => (float) $d->amount_requested_max,
                    'resolution_amount' => (float) $d->resolution_amount,
                    'driver_charged' => (bool) $d->driver_charged,
                    'admin_note' => $d->admin_note,
                    'at' => $d->created_at?->toDateTimeString(),
                    'resolved_at' => $d->resolved_at?->toDateTimeString(),
                ])->values(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'charge_driver' => ['nullable', 'boolean'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);
        $dispute = CourierDispute::query()->findOrFail($id);

        return $this->decide(fn () => $this->disputes->approve(
            $dispute, (float) $data['amount'], (bool) ($data['charge_driver'] ?? false), $data['admin_note'] ?? null, $request->user()?->id,
        ));
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['admin_note' => ['required', 'string', 'max:500']]);
        $dispute = CourierDispute::query()->findOrFail($id);

        return $this->decide(fn () => $this->disputes->reject($dispute, $data['admin_note'], $request->user()?->id));
    }

    private function decide(\Closure $action): JsonResponse
    {
        try {
            $d = $action();

            return response()->json(['success' => true, 'status' => $d->status]);
        } catch (CourierException $e) {
            return response()->json(['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }
    }
}
