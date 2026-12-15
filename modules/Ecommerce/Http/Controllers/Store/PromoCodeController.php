<?php

namespace Modules\Ecommerce\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommercePromoCode;

/**
 * @group Ecommerce-Store-Promo-Codes
 *
 * A seller's own discount codes in the web portal. Same model and rules as the admin page and checkout, with three
 * differences: the code always belongs to the branch the seller is working in (never another seller's, never
 * marketplace-wide), only products of that branch can be chosen, and the discount comes out of the seller's own payout
 * (commission stays on the full price). Owners and managers only. Codes the admin made for this seller are listed
 * but read-only.
 */
class PromoCodeController extends Controller
{
    use AuthorizesStorePortal;
    use ResolvesStorePortal;

    public function index(): Response
    {
        $this->guard();

        return Inertia::render('ecommerce/store/promo-codes', array_merge($this->portalPageProps(), [
            'categories' => EcommerceCategory::query()->orderBy('name')->get(['id', 'name']),
        ]));
    }

    public function list(): JsonResponse
    {
        $store = $this->guard();
        $rows = EcommercePromoCode::query()->where('ecommerce_store_id', $store->id)
            ->with(['products:id,name', 'categories:id,name'])
            ->withCount('usages')->withSum('usages as discount_given', 'discount_applied')
            ->orderByDesc('id')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (EcommercePromoCode $p) => [
            'id' => $p->id, 'code' => $p->code, 'title' => $p->title, 'type' => $p->type, 'value' => $p->value,
            'min_order_value' => $p->min_order_value, 'max_discount_amount' => $p->max_discount_amount,
            'total_uses_limit' => $p->total_uses_limit, 'per_user_limit' => $p->per_user_limit,
            'discount_target' => $p->discount_target, 'starts_at' => $p->starts_at?->format('Y-m-d\TH:i'), 'ends_at' => $p->ends_at?->format('Y-m-d\TH:i'),
            'active' => $p->active, 'show_as_offer' => $p->show_as_offer, 'can_edit' => $p->created_by_seller,
            'uses' => (int) $p->usages_count, 'discount_given' => round((float) $p->discount_given, 2),
            'products' => $p->products->map(fn ($x) => ['id' => $x->id, 'name' => $x->name])->all(),
            'category_ids' => $p->categories->pluck('id')->all(),
            'running' => $p->active && (! $p->starts_at || $p->starts_at->isPast()) && (! $p->ends_at || $p->ends_at->isFuture()),
        ])->all()]);
    }

    /** The branch's own products to pick from, by name. */
    public function products(Request $request): JsonResponse
    {
        $store = $this->guard();
        $rows = EcommerceProduct::query()->where('ecommerce_store_id', $store->id)
            ->when($request->query('q'), fn ($q, $t) => $q->where('name', 'like', '%'.$t.'%'))->orderBy('name')->limit(20)->get(['id', 'name']);

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        $store = $this->guard();
        if ($denied = $this->demo()) {
            return $denied;
        }
        $data = $this->validated($request, null, $store->id);
        $promo = DB::transaction(function () use ($data, $store) {
            $promo = EcommercePromoCode::query()->create($this->columns($data, $store->id) + ['created_by_seller' => true]);
            $this->syncScope($promo, $data);

            return $promo;
        });

        return response()->json(['successMessage' => 'Promo code created.', 'id' => $promo->id], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $store = $this->guard();
        if ($denied = $this->demo()) {
            return $denied;
        }
        $promo = $this->ownCode($store->id, $id);
        $data = $this->validated($request, $promo, $store->id);
        DB::transaction(function () use ($promo, $data, $store) {
            $promo->update($this->columns($data, $store->id));
            $this->syncScope($promo, $data);
        });

        return response()->json(['successMessage' => 'Promo code updated.']);
    }

    public function toggle(int $id): JsonResponse
    {
        $store = $this->guard();
        if ($denied = $this->demo()) {
            return $denied;
        }
        $promo = $this->ownCode($store->id, $id);
        $promo->update(['active' => ! $promo->active]);

        return response()->json(['successMessage' => $promo->active ? 'Code switched on.' : 'Code switched off.', 'active' => $promo->active]);
    }

    /** Owners and managers of an approved, live branch; returns the branch they are working in. */
    private function guard(): \Modules\Ecommerce\Models\EcommerceStore
    {
        $portal = $this->authorizeStorePortal();
        if (! $portal->canManagePromos() || ! $portal->branchIsOperational()) {
            abort(403, 'Promo codes are available to owners and managers of an approved branch.');
        }

        return $this->ownedStore();
    }

    private function demo(): ?JsonResponse
    {
        return env('APP_FOR') === 'demo' ? response()->json(['alertMessage' => 'You are not Authorized'], 403) : null;
    }

    /** A code the seller made for this branch; anything else (another seller's, the admin's) is not found. */
    private function ownCode(int $storeId, int $id): EcommercePromoCode
    {
        return EcommercePromoCode::query()->where('ecommerce_store_id', $storeId)->where('created_by_seller', true)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?EcommercePromoCode $existing, int $storeId): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('ecommerce_promo_codes', 'code')->ignore($existing?->id)],
            'title' => ['nullable', 'string', 'max:120'],
            'type' => ['required', 'in:percentage,flat'],
            'value' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'min_order_value' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'gt:0'],
            'total_uses_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['required', 'integer', 'min:1'],
            'discount_target' => ['required', 'in:order,items'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'active' => ['required', 'boolean'],
            'show_as_offer' => ['nullable', 'boolean'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:ecommerce_products,id'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:ecommerce_categories,id'],
        ], [
            'code.regex' => 'Use capital letters, numbers, - or _ only.',
            'code.unique' => 'That code is already taken. Try another.',
            'ends_at.after' => 'The end must be after the start.',
        ]);

        if ($data['type'] === 'percentage' && $data['value'] > 100) {
            abort(response()->json(['message' => 'A percentage cannot be more than 100.', 'errors' => ['value' => ['A percentage cannot be more than 100.']]], 422));
        }
        if (! empty($data['product_ids'])) {
            $foreign = EcommerceProduct::query()->whereIn('id', $data['product_ids'])->where('ecommerce_store_id', '!=', $storeId)->exists();
            if ($foreign) {
                abort(response()->json(['message' => 'You can only pick your own products.', 'errors' => ['product_ids' => ['You can only pick your own products.']]], 422));
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function columns(array $d, int $storeId): array
    {
        return [
            'code' => $d['code'], 'title' => $d['title'] ?? null, 'type' => $d['type'], 'value' => $d['value'],
            'min_order_value' => $d['min_order_value'] ?? 0, 'max_discount_amount' => $d['type'] === 'percentage' ? ($d['max_discount_amount'] ?? null) : null,
            'total_uses_limit' => $d['total_uses_limit'] ?? null, 'per_user_limit' => $d['per_user_limit'],
            'ecommerce_store_id' => $storeId, 'discount_target' => $d['discount_target'],
            'starts_at' => $d['starts_at'] ?? null, 'ends_at' => $d['ends_at'] ?? null, 'active' => $d['active'],
            'show_as_offer' => ! empty($d['show_as_offer']),
        ];
    }

    private function syncScope(EcommercePromoCode $promo, array $d): void
    {
        $promo->products()->sync($d['product_ids'] ?? []);
        $promo->categories()->sync($d['category_ids'] ?? []);
    }
}
