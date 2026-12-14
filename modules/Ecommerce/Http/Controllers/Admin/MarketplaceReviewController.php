<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceQuestion;
use Modules\Ecommerce\Models\EcommerceReview;
use Modules\Ecommerce\Services\EcommerceAdminAudit;
use Modules\Ecommerce\Services\EcommerceReviewService;

/**
 * @group Ecommerce-Admin-Reviews
 *
 * The moderation queue: reviews waiting for a look (flagged by the text filter or by reports), hidden ones, everything;
 * hide with a reason or publish again. Questions can be hidden the same way.
 */
class MarketplaceReviewController extends Controller
{
    public function __construct(private readonly EcommerceReviewService $reviews)
    {
    }

    public function index(): Response
    {
        return Inertia::render('ecommerce/admin/reviews/index', [
            'app_for' => env('APP_FOR'),
            'can' => ['support' => access()->hasPermissions(['ecommerce-support'])],
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $v = $request->validate(['status' => ['nullable', 'in:needs_attention,flagged,hidden,published,all'], 'kind' => ['nullable', 'in:reviews,questions'], 'search' => ['nullable', 'string', 'max:100']]);
        $status = $v['status'] ?? 'needs_attention';
        $like = ! empty($v['search']) ? '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $v['search']).'%' : null;

        if (($v['kind'] ?? 'reviews') === 'questions') {
            $page = EcommerceQuestion::query()->with(['user:id,name', 'product:id,name'])
                ->when($status === 'hidden', fn ($q) => $q->where('status', 'hidden'), fn ($q) => $q->where('status', 'published'))
                ->when($like, fn ($q) => $q->whereRaw("question LIKE ? ESCAPE '!'", [$like]))->latest('id')->paginate(20);

            return response()->json(['kind' => 'questions', 'data' => $page->getCollection()->map(fn ($q) => ['id' => $q->id, 'product' => $q->product?->name, 'author' => $q->user?->name, 'question' => $q->question, 'answer' => $q->answer, 'status' => $q->status, 'at' => $q->created_at?->toDateTimeString()])->all(), 'last_page' => $page->lastPage(), 'total' => $page->total()]);
        }

        $page = EcommerceReview::query()->with(['user:id,name', 'product:id,name', 'reply'])
            ->when($status === 'needs_attention', fn ($q) => $q->where('status', EcommerceReview::FLAGGED))
            ->when(in_array($status, ['flagged', 'hidden', 'published'], true), fn ($q) => $q->where('status', $status))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->whereRaw("body LIKE ? ESCAPE '!'", [$like])->orWhereRaw("title LIKE ? ESCAPE '!'", [$like])))
            ->latest('id')->paginate(20);

        return response()->json(['kind' => 'reviews', 'data' => $page->getCollection()->map(fn ($r) => [
            'id' => $r->id, 'product' => $r->product?->name, 'author' => $r->user?->name, 'rating' => $r->rating, 'title' => $r->title, 'body' => $r->body,
            'photos' => array_map(fn ($p) => asset('storage/uploads/ecommerce/reviews/'.$p), $r->photos ?? []), 'status' => $r->status, 'reports' => $r->report_count,
            'hidden_reason' => $r->hidden_reason, 'reply' => $r->reply?->body, 'at' => $r->created_at?->toDateTimeString(),
        ])->all(), 'last_page' => $page->lastPage(), 'total' => $page->total()]);
    }

    public function hide(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return $this->guard(function () use ($id, $v) {
            $r = $this->reviews->hide($id, (int) auth()->id(), $v['reason']);
            EcommerceAdminAudit::record('hide_review', 'review', $id, $v['reason'], [], $r->ecommerce_store_id);

            return ['status' => $r->status];
        });
    }

    public function restore(int $id): JsonResponse
    {
        return $this->guard(function () use ($id) {
            $r = $this->reviews->restore($id, (int) auth()->id());
            EcommerceAdminAudit::record('restore_review', 'review', $id, null, [], $r->ecommerce_store_id);

            return ['status' => $r->status];
        });
    }

    public function hideQuestion(Request $request, int $id): JsonResponse
    {
        $hide = (bool) $request->input('hide', true);

        return $this->guard(function () use ($id, $hide) {
            $q = $this->reviews->hideQuestion($id, $hide);
            EcommerceAdminAudit::record($hide ? 'hide_question' : 'restore_question', 'question', $id, null, [], $q->ecommerce_store_id);

            return ['status' => $q->status];
        });
    }

    private function guard(callable $action): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        try {
            return response()->json(['success' => true] + $action());
        } catch (EcommerceOrderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus);
        }
    }
}
