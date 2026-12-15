<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceReturnPresenter;
use Modules\Ecommerce\Services\EcommerceUpload;
use Modules\Ecommerce\Services\EcommerceReturnService;

/**
 * @group Ecommerce-Api-Returns
 *
 * The signed-in customer's returns: what can be returned from a delivered share, a priced preview, the request
 * (idempotent by client_token), the list, detail, withdrawing, and appealing a rejection.
 */
class ReturnController extends Controller
{
    use FormatsEcommerceApiResponse;

    public function __construct(
        private readonly EcommerceReturnService $returns,
        private readonly EcommerceReturnPresenter $presenter,
    ) {
    }

    /** What can still be returned from one seller share, with reasons. */
    public function options(Request $request, int $subOrderId): JsonResponse
    {
        $sub = $this->mySubOrder($request, $subOrderId);

        return $this->success($this->presenter->options($sub, $this->returns));
    }

    /**
     * Preview the refund before asking.
     *
     * @bodyParam reason string required defective|damaged|wrong_item|not_as_described|changed_mind
     * @bodyParam items array required [{item_id, quantity}]
     */
    public function quote(Request $request, int $subOrderId): JsonResponse
    {
        $v = $request->validate($this->rules(false));
        $sub = $this->mySubOrder($request, $subOrderId);

        return $this->guard(fn () => $this->success($this->presenter->quote($this->returns->quote($sub, $v['items'], $v['reason']))));
    }

    /**
     * @bodyParam client_token string Idempotency key; a repeat returns the same return.
     * @bodyParam photos file[] Up to 4 images; at least one for a defect claim.
     */
    public function store(Request $request, int $subOrderId): JsonResponse
    {
        $v = $request->validate($this->rules(true));
        $this->mySubOrder($request, $subOrderId);

        $photos = [];
        foreach ($request->file('photos', []) as $file) {
            $photos[] = EcommerceUpload::store($file, 'uploads/ecommerce/returns');
        }

        return $this->guard(function () use ($request, $subOrderId, $v, $photos) {
            $result = $this->returns->request($request->user(), $subOrderId, $v['items'], $v['reason'], $v['note'] ?? null, $photos, $v['client_token'] ?? null);

            return $this->success($this->presenter->customer($result['return']), ['replayed' => $result['replayed']], $result['replayed'] ? 200 : 201);
        });
    }

    public function index(Request $request): JsonResponse
    {
        $page = EcommerceReturnRequest::query()->where('user_id', $request->user()->id)->with(['items.orderItem', 'subOrder'])->orderByDesc('id')->paginate(15);

        return $this->success($page->getCollection()->map(fn ($r) => $this->presenter->customer($r))->all(), $this->paginationMeta($page));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->success($this->presenter->customer($this->mine($request, $id)));
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $this->mine($request, $id);

        return $this->guard(fn () => $this->success($this->presenter->customer($this->returns->cancel($request->user(), $id))));
    }

    /** @bodyParam note string Why the rejection is wrong. */
    public function appeal(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->mine($request, $id);

        return $this->guard(fn () => $this->success($this->presenter->customer($this->returns->appeal($request->user(), $id, $v['note'] ?? null))));
    }

    /** @return array<string, mixed> */
    private function rules(bool $withExtras): array
    {
        $rules = [
            'reason' => ['required', 'string', 'in:defective,damaged,wrong_item,not_as_described,changed_mind'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
        ];
        if ($withExtras) {
            $rules += [
                'note' => ['nullable', 'string', 'max:1000'],
                'client_token' => ['nullable', 'string', 'max:64'],
                'photos' => ['nullable', 'array', 'max:4'],
                'photos.*' => EcommerceUpload::rules(),
            ];
        }

        return $rules;
    }

    private function mySubOrder(Request $request, int $subOrderId): EcommerceSubOrder
    {
        $sub = EcommerceSubOrder::query()->with('items')->whereKey($subOrderId)
            ->whereHas('order', fn ($q) => $q->where('user_id', $request->user()->id))->first();
        abort_unless($sub, 404, 'Order not found.');

        return $sub;
    }

    private function mine(Request $request, int $id): EcommerceReturnRequest
    {
        $return = EcommerceReturnRequest::query()->where('user_id', $request->user()->id)->with(['items.orderItem', 'subOrder'])->find($id);
        abort_unless($return, 404, 'Return not found.');

        return $return;
    }

    private function guard(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (EcommerceOrderException $e) {
            return response()->json(['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }
    }
}
