<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierFailureReviewService;

/**
 * @group Courier-Admin-Failure-Review
 *
 * Admin-only: jobs where the driver turned up but got no call-out fee from the automatic rules.
 */
class CourierFailureReviewController extends Controller
{
    public function __construct(private readonly CourierFailureReviewService $reviews)
    {
    }

    public function index(): Response
    {
        return Inertia::render('courier/admin/failures', ['app_for' => env('APP_FOR')]);
    }

    public function list(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('limit', 10), 1), 100);
        $reviewed = $request->query('review') === 'reviewed';

        $orders = $this->reviews->query($reviewed)
            ->with(['user:id,name,mobile', 'driver:id,name,mobile', 'stops', 'returnOf:id,order_no'])
            ->orderByDesc($reviewed ? 'failure_reviewed_at' : 'updated_at')
            ->paginate($perPage);

        $orders->getCollection()->transform(function (CourierOrder $o) {
            $stop = $o->stops->filter(fn ($s) => $s->arrived_at)->sortByDesc('arrived_at')->first();

            return [
                'id' => $o->id,
                'order_no' => $o->order_no,
                'status' => $o->status,
                'cancelled_by' => $o->cancelled_by,
                'is_return' => $o->isReturnJob(),
                'return_of_no' => $o->isReturnJob() ? $o->returnOf?->order_no : null,
                'ended_at' => ($o->cancelled_at ?? $o->updated_at)?->toDateTimeString(),
                'driver' => $o->driver ? ['id' => $o->driver->id, 'name' => $o->driver->name, 'mobile' => $o->driver->mobile] : null,
                'customer' => $o->user ? ['name' => $o->user->name, 'mobile' => $o->user->mobile] : null,
                'driver_amount' => (float) $o->driver_amount,
                'callout_fee' => (float) $o->callout_fee,
                'failed_stop' => $stop ? [
                    'type' => $stop->type,
                    'address' => $stop->address,
                    'reason' => $stop->failure_reason_code,
                    'note' => $stop->failure_note,
                    'arrival_verified' => (bool) $stop->arrival_verified,
                    'arrival_check' => $stop->arrival_check,
                    'arrival_distance_m' => $stop->arrival_distance_m,
                ] : null,
                'why_no_fee' => $this->reviews->whyNoFee($o),
                'suggested_fee' => $this->reviews->suggestedFee($o),
                'review' => $o->failure_review_status ? [
                    'status' => $o->failure_review_status,
                    'note' => $o->failure_review_note,
                    'at' => $o->failure_reviewed_at?->toDateTimeString(),
                ] : null,
            ];
        });

        return response()->json(['results' => $orders->items(), 'paginator' => $orders]);
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0'], 'note' => ['required', 'string', 'max:255']]);

        return $this->act(fn (CourierOrder $o) => $this->reviews->approve($o, (int) auth()->id(), (float) $data['amount'], $data['note']), $id, 'Call-out fee paid.');
    }

    public function dismiss(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);

        return $this->act(fn (CourierOrder $o) => $this->reviews->dismiss($o, (int) auth()->id(), $data['note']), $id, 'Dismissed with no fee.');
    }

    private function act(\Closure $action, string $id, string $success): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        try {
            $action(CourierOrder::query()->findOrFail($id));
        } catch (CourierException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'error_code' => $e->errorCode], $e->httpStatus);
        }

        return response()->json(['success' => true, 'message' => $success]);
    }
}
