<?php

namespace Modules\Courier\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Http\Controllers\Web\Concerns\WrapsLandingPage;
use Modules\Courier\Services\CourierTrackingService;

/**
 * @group Courier-Web-Tracking
 *
 * Public, no-login tracking: /track (look a parcel up by number + phone) and /track/{token} (a shared
 * link). Both show the status timeline only.
 */
class CourierTrackingController extends Controller
{
    use WrapsLandingPage;

    public function __construct(private readonly CourierTrackingService $tracking)
    {
    }

    /** The look-up form. */
    public function form(Request $request): Response
    {
        return $this->page($request, 'form', null, null);
    }

    /** A shared link: the timeline, or a plain "not available" for an unknown or expired one. */
    public function show(Request $request, string $token): Response
    {
        $order = $this->tracking->find($token);

        return $this->page($request, $order ? 'found' : 'missing', $order ? $this->tracking->payload($order) : null, $order ? $token : null);
    }

    /** Polled by the page while the job is open. Same data, same rules. */
    public function data(string $token): JsonResponse
    {
        $order = $this->tracking->find($token);

        return $order
            ? response()->json(['success' => true, 'data' => $this->tracking->payload($order)])
            : response()->json(['success' => false, 'error_code' => 'tracking_unavailable', 'message' => 'This tracking link is not available.'], 404);
    }

    /** Number + phone -> the link. A miss never says which of the two was wrong. */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_no' => ['required', 'string', 'max:40'],
            'phone' => ['required', 'string', 'max:30'],
        ]);

        $order = $this->tracking->lookup($data['order_no'], $data['phone']);

        return $order
            ? response()->json(['success' => true, 'url' => '/track/'.$order->tracking_token])
            : response()->json(['success' => false, 'error_code' => 'not_found', 'message' => 'We could not find a parcel with those details.'], 404);
    }

    private function page(Request $request, string $state, ?array $tracking, ?string $token): Response
    {
        return Inertia::render('pages/landingpage/track', [
            'state' => $state,
            'tracking' => $tracking,
            'token' => $token,
        ] + $this->shell($request));
    }
}
