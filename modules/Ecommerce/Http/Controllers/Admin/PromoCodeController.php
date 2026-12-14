<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommercePromoCode;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceAdminAudit;

/**
 * @group Ecommerce-Admin-Promo-Codes
 *
 * Discount codes customers type at checkout, like the Food and Grocery pages: percentage or flat, a minimum order, a cap,
 * total and per-customer limits, a schedule, every seller or one seller, the whole basket or only chosen products and
 * categories. A discount comes out of the seller's money (commission stays on the full price), so changing or creating
 * a code needs the finance permission and is written to the audit trail. A seller's own code can be shown as an
 * "Offers" badge on the seller's page.
 */
class PromoCodeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('ecommerce/admin/promo-codes/index', [
            'app_for' => env('APP_FOR'),
            'sellers' => EcommerceStore::query()->orderBy('name')->get(['id', 'name']),
            'categories' => EcommerceCategory::query()->orderBy('name')->get(['id', 'name']),
            'can' => ['finance' => access()->hasPermissions(['ecommerce-finance'])],
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $rows = EcommercePromoCode::query()->with(['store:id,name', 'products:id,name', 'categories:id,name'])
            ->withCount('usages')->withSum('usages as discount_given', 'discount_applied')
            ->when($request->query('q'), fn ($q, $term) => $q->where('code', 'like', '%'.strtoupper(trim($term)).'%'))
            ->orderByDesc('id')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (EcommercePromoCode $p) => [
            'id' => $p->id, 'code' => $p->code, 'title' => $p->title, 'type' => $p->type, 'value' => $p->value,
            'min_order_value' => $p->min_order_value, 'max_discount_amount' => $p->max_discount_amount,
            'total_uses_limit' => $p->total_uses_limit, 'per_user_limit' => $p->per_user_limit,
            'seller_id' => $p->ecommerce_store_id, 'seller_name' => $p->store?->name,
            'discount_target' => $p->discount_target, 'starts_at' => $p->starts_at?->format('Y-m-d\TH:i'), 'ends_at' => $p->ends_at?->format('Y-m-d\TH:i'),
            'active' => $p->active, 'show_as_offer' => $p->show_as_offer, 'created_by_seller' => $p->created_by_seller,
            'uses' => (int) $p->usages_count, 'discount_given' => round((float) $p->discount_given, 2),
            'products' => $p->products->map(fn ($x) => ['id' => $x->id, 'name' => $x->name])->all(),
            'category_ids' => $p->categories->pluck('id')->all(),
            'running' => $p->active && (! $p->starts_at || $p->starts_at->isPast()) && (! $p->ends_at || $p->ends_at->isFuture()),
        ])->all()]);
    }

    /** Products to pick for a code (optionally one seller's), by name. */
    public function products(Request $request): JsonResponse
    {
        $rows = EcommerceProduct::query()->when($request->query('seller_id'), fn ($q, $id) => $q->where('ecommerce_store_id', $id))
            ->when($request->query('q'), fn ($q, $t) => $q->where('name', 'like', '%'.$t.'%'))->orderBy('name')->limit(20)->get(['id', 'name']);

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        $data = $this->validated($request, null);
        $promo = DB::transaction(function () use ($data) {
            $promo = EcommercePromoCode::query()->create($this->columns($data));
            $this->syncScope($promo, $data);

            return $promo;
        });
        EcommerceAdminAudit::record('promo_create', 'promo_code', $promo->id, null, ['code' => $promo->code, 'type' => $promo->type, 'value' => $promo->value, 'seller' => $promo->ecommerce_store_id]);

        return response()->json(['successMessage' => 'Promo code created.', 'id' => $promo->id], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        $promo = EcommercePromoCode::query()->findOrFail($id);
        $data = $this->validated($request, $promo);
        DB::transaction(function () use ($promo, $data) {
            $promo->update($this->columns($data));
            $this->syncScope($promo, $data);
        });
        EcommerceAdminAudit::record('promo_update', 'promo_code', $promo->id, null, ['code' => $promo->code, 'type' => $promo->type, 'value' => $promo->value, 'active' => $promo->active]);

        return response()->json(['successMessage' => 'Promo code updated.']);
    }

    public function toggle(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        $promo = EcommercePromoCode::query()->findOrFail($id);
        $promo->update(['active' => ! $promo->active]);
        EcommerceAdminAudit::record($promo->active ? 'promo_enable' : 'promo_disable', 'promo_code', $promo->id, null, ['code' => $promo->code]);

        return response()->json(['successMessage' => $promo->active ? 'Code switched on.' : 'Code switched off.', 'active' => $promo->active]);
    }

    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        $promo = EcommercePromoCode::query()->findOrFail($id);
        if ($promo->usages()->exists() || DB::table('ecommerce_orders')->where('promo_code_id', $promo->id)->exists()) {
            return response()->json(['alertMessage' => 'This code has been used by customers, so it is kept for the records. Switch it off instead.'], 422);
        }
        $promo->delete();
        EcommerceAdminAudit::record('promo_delete', 'promo_code', $id, null, ['code' => $promo->code]);

        return response()->json(['successMessage' => 'Promo code deleted.']);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?EcommercePromoCode $existing): array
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
            'seller_id' => ['nullable', 'integer', 'exists:ecommerce_stores,id'],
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
            'ends_at.after' => 'The end must be after the start.',
        ]);

        if ($data['type'] === 'percentage' && $data['value'] > 100) {
            abort(response()->json(['message' => 'A percentage cannot be more than 100.', 'errors' => ['value' => ['A percentage cannot be more than 100.']]], 422));
        }
        if (! empty($data['show_as_offer']) && empty($data['seller_id'])) {
            abort(response()->json(['message' => 'Only a seller\'s own code can be shown as an offer.', 'errors' => ['show_as_offer' => ['Pick a seller first.']]], 422));
        }
        if (! empty($data['seller_id']) && ! empty($data['product_ids'])) {
            $foreign = EcommerceProduct::query()->whereIn('id', $data['product_ids'])->where('ecommerce_store_id', '!=', $data['seller_id'])->exists();
            if ($foreign) {
                abort(response()->json(['message' => 'Those products belong to a different seller.', 'errors' => ['product_ids' => ['Those products belong to a different seller.']]], 422));
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function columns(array $d): array
    {
        return [
            'code' => $d['code'], 'title' => $d['title'] ?? null, 'type' => $d['type'], 'value' => $d['value'],
            'min_order_value' => $d['min_order_value'] ?? 0, 'max_discount_amount' => $d['type'] === 'percentage' ? ($d['max_discount_amount'] ?? null) : null,
            'total_uses_limit' => $d['total_uses_limit'] ?? null, 'per_user_limit' => $d['per_user_limit'],
            'ecommerce_store_id' => $d['seller_id'] ?? null, 'discount_target' => $d['discount_target'],
            'starts_at' => $d['starts_at'] ?? null, 'ends_at' => $d['ends_at'] ?? null, 'active' => $d['active'],
            'show_as_offer' => ! empty($d['show_as_offer']) && ! empty($d['seller_id']),
        ];
    }

    private function syncScope(EcommercePromoCode $promo, array $d): void
    {
        $promo->products()->sync($d['product_ids'] ?? []);
        $promo->categories()->sync($d['category_ids'] ?? []);
    }
}
