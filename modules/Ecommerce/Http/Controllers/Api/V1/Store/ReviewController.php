<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Models\EcommerceQuestion;
use Modules\Ecommerce\Models\EcommerceReview;
use Modules\Ecommerce\Services\EcommerceReviewPresenter as View;
use Modules\Ecommerce\Services\EcommerceReviewService;
use Modules\Ecommerce\Services\StorePortalContext;

/**
 * @group Ecommerce-Store-Api-Reviews
 *
 * The seller's reviews and questions: read, reply once (change it for 7 days), report an unfair review, answer a question.
 */
class ReviewController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsEcommerceApiResponse;

    public function __construct(private readonly EcommerceReviewService $reviews, private readonly StorePortalContext $portal)
    {
    }

    /** @queryParam tab string new (no reply yet) | all */
    public function index(Request $request): JsonResponse
    {
        $store = $this->store();
        $page = EcommerceReview::query()->where('ecommerce_store_id', $store->id)->where('status', '!=', EcommerceReview::HIDDEN)
            ->when($request->query('tab', 'new') === 'new', fn ($q) => $q->whereDoesntHave('reply')->where('status', EcommerceReview::PUBLISHED))
            ->with(['reply', 'user:id,name', 'orderItem', 'product:id,name'])->orderByDesc('id')->paginate(20);
        $counts = ['new' => EcommerceReview::query()->where('ecommerce_store_id', $store->id)->where('status', EcommerceReview::PUBLISHED)->whereDoesntHave('reply')->count()];

        return $this->success($page->getCollection()->map(fn ($r) => View::sellerReview($r))->all(), ['counts' => $counts, 'rating' => (float) $store->rating, 'rating_count' => (int) $store->rating_count] + $this->paginationMeta($page));
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['body' => ['required', 'string', 'min:2', 'max:1000']]);
        $store = $this->store(true);

        return $this->guard(function () use ($store, $id, $v) {
            $this->reviews->reply($store->id, $id, $v['body']);

            return $this->success(View::sellerReview(EcommerceReview::query()->with(['reply', 'user:id,name', 'orderItem', 'product:id,name'])->findOrFail($id)));
        });
    }

    public function report(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $store = $this->store(true);
        abort_unless(EcommerceReview::query()->whereKey($id)->where('ecommerce_store_id', $store->id)->exists(), 404, 'Review not found.');

        return $this->guard(function () use ($request, $id, $v) {
            $this->reviews->report($request->user()->id, $id, $v['reason'] ?? null);

            return $this->success(['reported' => true]);
        });
    }

    /** @queryParam tab string unanswered | answered */
    public function questions(Request $request): JsonResponse
    {
        $store = $this->store();
        $unanswered = $request->query('tab', 'unanswered') === 'unanswered';
        $page = EcommerceQuestion::query()->where('ecommerce_store_id', $store->id)->where('status', 'published')
            ->when($unanswered, fn ($q) => $q->whereNull('answered_at'), fn ($q) => $q->whereNotNull('answered_at'))
            ->with(['user:id,name', 'product:id,name'])->orderByDesc('id')->paginate(20);
        $counts = ['unanswered' => EcommerceQuestion::query()->where('ecommerce_store_id', $store->id)->where('status', 'published')->whereNull('answered_at')->count()];

        return $this->success($page->getCollection()->map(fn ($q) => View::question($q, true))->all(), ['counts' => $counts] + $this->paginationMeta($page));
    }

    public function answer(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['answer' => ['required', 'string', 'min:2', 'max:1000']]);
        $store = $this->store(true);

        return $this->guard(fn () => $this->success(View::question($this->reviews->answer($store->id, $id, $v['answer']), true)));
    }

    private function guard(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (EcommerceOrderException $e) {
            return response()->json(['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }
    }

    private function store(bool $write = false)
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);
        if ($write) {
            $this->denyIfDemo();
        }

        return $this->portal->resolveCurrentStore();
    }
}
