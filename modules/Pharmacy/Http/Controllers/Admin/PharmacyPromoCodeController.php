<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Models\PharmacyCategory;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Models\PharmacyPromoCode;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStoreOffer;

/**
 * @group Pharmacy-Admin-PromoCodes
 *
 * CRUD and status management for pharmacy promo codes.
 */
class PharmacyPromoCodeController extends Controller
{
    /**
     * Render the promo codes list Inertia page.
     */
    public function index(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/promo-codes/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the create promo code Inertia form page.
     */
    public function create(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/promo-codes/create', [
            'stores' => $this->storeOptions(),
        ]);
    }

    /**
     * Render the edit promo code Inertia form page.
     */
    public function edit(int $id): Response
    {
        $promo = PharmacyPromoCode::with([
            'products:id,name,pharmacy_category_id,pharmacy_store_id',
            'categories:id,name,pharmacy_store_id',
        ])->findOrFail($id);

        $browseStoreId = null;
        if ($promo->products->isNotEmpty()) {
            $browseStoreId = $promo->products->first()->pharmacy_store_id;
        } elseif ($promo->categories->isNotEmpty()) {
            $browseStoreId = $promo->categories->first()->pharmacy_store_id;
        } else {
            $browseStoreId = $promo->store_id;
        }

        return Inertia::render('pharmacy-delivery/admin/promo-codes/create', [
            'promo' => array_merge($promo->toArray(), [
                'product_ids' => $promo->products->pluck('id')->values()->all(),
                'category_ids' => $promo->categories->pluck('id')->values()->all(),
                'browse_store_id' => $browseStoreId,
            ]),
            'stores' => $this->storeOptions(),
            'initial_catalog' => $browseStoreId ? $this->storeCatalogData((int) $browseStoreId) : null,
        ]);
    }

    /**
     * Return a filtered, paginated JSON list of promo codes for the admin table.
     */
    public function list(Request $request): JsonResponse
    {
        $query = PharmacyPromoCode::with('store:id,name')
            ->withCount(['usages', 'products', 'categories'])
            ->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('code', 'like', '%'.$search.'%');
        }

        if ($request->filled('status')) {
            $query->where('active', (int) $request->input('status') === 1);
        }

        $perPage = (int) $request->input('limit', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    /**
     * Create a new promo code.
     */
    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $this->validatePromoRequest($request);
        [$promoData, $productIds, $categoryIds] = $this->splitPayload($validated);

        $promo = PharmacyPromoCode::create($promoData);
        $promo->products()->sync($productIds);
        $promo->categories()->sync($categoryIds);

        return response()->json([
            'successMessage' => 'Promo code created successfully.',
            'promo' => $promo,
        ], 201);
    }

    /**
     * Update an existing promo code.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $promo = PharmacyPromoCode::findOrFail($id);
        $validated = $this->validatePromoRequest($request, $promo->id);
        [$promoData, $productIds, $categoryIds] = $this->splitPayload($validated);

        $promo->fill($promoData)->save();
        $promo->products()->sync($productIds);
        $promo->categories()->sync($categoryIds);

        return response()->json([
            'successMessage' => 'Promo code updated successfully.',
            'promo' => $promo,
        ]);
    }

    /**
     * Delete a promo code and unlink it from related store offers.
     */
    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $promo = PharmacyPromoCode::findOrFail($id);

        PharmacyStoreOffer::where('pharmacy_promo_code_id', $promo->id)->update([
            'active' => false,
            'pharmacy_promo_code_id' => null,
        ]);

        $promo->delete();

        return response()->json(['successMessage' => 'Promo code deleted successfully.']);
    }

    /**
     * Toggle active status for a promo code.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:pharmacy_promo_codes,id',
            'status' => 'required|boolean',
        ]);

        PharmacyPromoCode::where('id', $validated['id'])->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Status updated successfully.']);
    }

    /**
     * Return products + categories for a given store (used by the Vue item picker).
     */
    public function storeCatalog(int $storeId): JsonResponse
    {
        return response()->json($this->storeCatalogData($storeId));
    }

    /**
     * Validate and normalize promo create/update request payload.
     */
    private function validatePromoRequest(Request $request, ?int $excludeId = null): array
    {
        $codeRule = 'required|string|max:50|unique:pharmacy_promo_codes,code'.($excludeId ? ','.$excludeId : '');

        $validated = $request->validate([
            'code' => $codeRule,
            'type' => 'required|in:percentage,flat',
            'value' => 'required|numeric|min:0',
            'min_order_value' => 'nullable|numeric|min:0',
            'max_discount_amount' => 'nullable|numeric|min:0',
            'total_uses_limit' => 'nullable|integer|min:1',
            'per_user_limit' => 'nullable|integer|min:1',
            'store_id' => 'nullable|integer|exists:pharmacy_stores,id',
            'discount_target' => 'nullable|in:order,items',
            'product_ids' => 'nullable|array',
            'product_ids.*' => 'integer|exists:pharmacy_products,id',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'integer|exists:pharmacy_categories,id',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'active' => 'nullable|boolean',
        ]);

        return array_merge($validated, [
            'code' => strtoupper(trim($validated['code'])),
            'min_order_value' => $validated['min_order_value'] ?? 0,
            'per_user_limit' => $validated['per_user_limit'] ?? 1,
            'discount_target' => $validated['discount_target'] ?? 'order',
            'active' => $request->boolean('active', true),
        ]);
    }

    /**
     * Separate pivot arrays from the model payload.
     *
     * @return array{0: array, 1: array<int>, 2: array<int>}
     */
    private function splitPayload(array $validated): array
    {
        $productIds = array_map('intval', $validated['product_ids'] ?? []);
        $categoryIds = array_map('intval', $validated['category_ids'] ?? []);

        $promoData = array_diff_key($validated, array_flip(['product_ids', 'category_ids']));

        return [$promoData, $productIds, $categoryIds];
    }

    /**
     * Active categories and products for the Vue promo item/category picker.
     *
     * @return array{categories: array, items: array}
     */
    private function storeCatalogData(int $storeId): array
    {
        $categories = PharmacyCategory::query()
            ->where('pharmacy_store_id', $storeId)
            ->where('active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name'])
            ->toArray();

        $items = PharmacyProduct::query()
            ->where('pharmacy_store_id', $storeId)
            ->where('active', true)
            ->orderBy('pharmacy_category_id')
            ->orderBy('sort_order')
            ->get(['id', 'name', 'pharmacy_category_id'])
            ->toArray();

        return [
            'categories' => $categories,
            'items' => $items,
        ];
    }

    /**
     * Active stores for promo form select options.
     */
    private function storeOptions(): array
    {
        return PharmacyStore::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->toArray();
    }
}
