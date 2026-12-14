<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceQuestion;
use Modules\Ecommerce\Models\EcommerceReview;
use Modules\Ecommerce\Services\EcommerceReviewPresenter as View;
use Modules\Ecommerce\Services\EcommerceReviewService;
use Modules\Ecommerce\Services\EcommerceUpload;

/**
 * @group Ecommerce-Api-Reviews
 *
 * Public: a product's reviews (with the star summary) and answered questions. Signed in: the order lines a customer can
 * still review, writing / editing / deleting their own review, reporting someone else's, and asking a question.
 */
class ReviewController extends Controller
{
    use FormatsEcommerceApiResponse;

    public function __construct(private readonly EcommerceReviewService $reviews)
    {
    }

    public function index(Request $request, int $productId): JsonResponse
    {
        abort_unless(EcommerceProduct::query()->where('status', 'active')->whereKey($productId)->exists(), 404, 'Product not found.');
        $page = EcommerceReview::query()->where('ecommerce_product_id', $productId)->where('status', EcommerceReview::PUBLISHED)->with(['reply', 'user:id,name', 'orderItem'])
            ->orderByDesc('id')->paginate(10);

        return $this->success($page->getCollection()->map(fn ($r) => View::review($r))->all(), ['summary' => $this->reviews->summary($productId)] + $this->paginationMeta($page));
    }

    public function questions(int $productId): JsonResponse
    {
        abort_unless(EcommerceProduct::query()->where('status', 'active')->whereKey($productId)->exists(), 404, 'Product not found.');
        $page = EcommerceQuestion::query()->where('ecommerce_product_id', $productId)->where('status', 'published')->whereNotNull('answered_at')->with('user:id,name')->orderByDesc('id')->paginate(10);

        return $this->success($page->getCollection()->map(fn ($q) => View::question($q))->all(), $this->paginationMeta($page));
    }

    /** The customer's delivered order lines that have no review yet. */
    public function eligible(Request $request): JsonResponse
    {
        return $this->success($this->reviews->reviewable($request->user())->map(fn ($i) => [
            'item_id' => $i->id, 'product_id' => $i->ecommerce_product_id, 'name' => $i->product_name, 'label' => $i->variant_label, 'image_url' => $i->image,
            'sub_order_no' => $i->subOrder?->sub_order_no, 'delivered_at' => $i->subOrder?->delivered_at?->toIso8601String(),
        ])->all());
    }

    public function mine(Request $request): JsonResponse
    {
        $page = EcommerceReview::query()->where('user_id', $request->user()->id)->with(['reply', 'user:id,name', 'orderItem', 'product:id,name'])->orderByDesc('id')->paginate(15);

        return $this->success($page->getCollection()->map(fn ($r) => View::review($r, true))->all(), $this->paginationMeta($page));
    }

    /**
     * @bodyParam rating integer required 1 to 5
     * @bodyParam title string
     * @bodyParam body string
     * @bodyParam photos file[] Up to 3 photos
     */
    public function store(Request $request, int $itemId): JsonResponse
    {
        $v = $request->validate($this->rules(true));

        return $this->guard(function () use ($request, $itemId, $v) {
            $photos = [];
            foreach ($request->file('photos', []) as $file) {
                $photos[] = EcommerceUpload::store($file, 'uploads/ecommerce/reviews');
            }

            return $this->success(View::review($this->reviews->create($request->user(), $itemId, (int) $v['rating'], $v['title'] ?? null, $v['body'] ?? null, $photos), true), [], 201);
        });
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $v = $request->validate($this->rules(false));

        return $this->guard(fn () => $this->success(View::review($this->reviews->update($request->user(), $id, (int) $v['rating'], $v['title'] ?? null, $v['body'] ?? null), true)));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->guard(function () use ($request, $id) {
            $this->reviews->delete($request->user(), $id);

            return $this->success(['deleted' => true]);
        });
    }

    public function report(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return $this->guard(function () use ($request, $id, $v) {
            $this->reviews->report($request->user()->id, $id, $v['reason'] ?? null);

            return $this->success(['reported' => true]);
        });
    }

    public function ask(Request $request, int $productId): JsonResponse
    {
        $v = $request->validate(['question' => ['required', 'string', 'max:500']]);

        return $this->guard(fn () => $this->success(View::question($this->reviews->ask($request->user(), $productId, $v['question'])), [], 201));
    }

    /** @return array<string, mixed> */
    private function rules(bool $photos): array
    {
        return ['rating' => ['required', 'integer', 'between:1,5'], 'title' => ['nullable', 'string', 'max:120'], 'body' => ['nullable', 'string', 'max:2000']]
            + ($photos ? ['photos' => ['nullable', 'array', 'max:3'], 'photos.*' => EcommerceUpload::rules()] : []);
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
