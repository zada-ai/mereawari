<?php

namespace App\Http\Controllers\Api\V1\Integration;

use App\Http\Controllers\Controller;
use App\Models\Integration\JadidKhataConnection;
use App\Services\Integration\JadidKhataSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JadidKhataSyncController extends Controller
{
    public function __construct(
        protected JadidKhataSyncService $sync
    ) {}

    public function ping(Request $request): JsonResponse
    {
        /** @var JadidKhataConnection $conn */
        $conn = $request->attributes->get('jk_connection');
        $store = $this->sync->resolveStore($conn->vertical, (int) $conn->store_id);

        return response()->json([
            'success' => true,
            'connection' => [
                'id' => $conn->id,
                'name' => $conn->name,
                'vertical' => $conn->vertical,
                'store_id' => $conn->store_id,
                'store_name' => $store['name'] ?? null,
                'auto_create_categories' => $conn->auto_create_categories,
            ],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function syncCategories(Request $request): JsonResponse
    {
        /** @var JadidKhataConnection $conn */
        $conn = $request->attributes->get('jk_connection');

        $data = $request->validate([
            'categories' => ['required', 'array', 'min:1', 'max:500'],
            'categories.*.jk_id' => ['required'],
            'categories.*.name' => ['required', 'string', 'max:255'],
            'categories.*.parent_jk_id' => ['nullable'],
            'categories.*.sort_order' => ['nullable', 'integer'],
            'categories.*.active' => ['nullable', 'boolean'],
        ]);

        $result = $this->sync->syncCategories($conn, $data['categories']);

        return response()->json([
            'success' => $result['failed'] === 0,
            'data' => $result,
        ], $result['failed'] === 0 ? 200 : 207);
    }

    public function syncProducts(Request $request): JsonResponse
    {
        /** @var JadidKhataConnection $conn */
        $conn = $request->attributes->get('jk_connection');

        $data = $request->validate([
            'products' => ['required', 'array', 'min:1', 'max:500'],
            'products.*.jk_id' => ['required'],
            'products.*.name' => ['required', 'string', 'max:255'],
            'products.*.sku' => ['nullable', 'string', 'max:120'],
            'products.*.category_jk_id' => ['nullable'],
            'products.*.category_name' => ['nullable', 'string', 'max:255'],
            'products.*.description' => ['nullable', 'string'],
            'products.*.price' => ['required', 'numeric', 'min:0'],
            'products.*.discount_price' => ['nullable', 'numeric', 'min:0'],
            'products.*.stock_qty' => ['nullable', 'integer', 'min:0'],
            'products.*.unit_of_measure' => ['nullable', 'string', 'max:32'],
            'products.*.unit_value' => ['nullable', 'numeric', 'min:0.01'],
            'products.*.active' => ['nullable', 'boolean'],
            'products.*.is_available' => ['nullable', 'boolean'],
            'products.*.sort_order' => ['nullable', 'integer'],
        ]);

        $result = $this->sync->syncProducts($conn, $data['products']);

        return response()->json([
            'success' => $result['failed'] === 0,
            'data' => $result,
        ], $result['failed'] === 0 ? 200 : 207);
    }

    public function syncStock(Request $request): JsonResponse
    {
        /** @var JadidKhataConnection $conn */
        $conn = $request->attributes->get('jk_connection');

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:1000'],
            'items.*.jk_id' => ['nullable'],
            'items.*.sku' => ['nullable', 'string', 'max:120'],
            'items.*.stock_qty' => ['nullable', 'integer', 'min:0'],
            'items.*.delta' => ['nullable', 'integer'],
        ]);

        $result = $this->sync->syncStock($conn, $data['items']);

        return response()->json([
            'success' => $result['failed'] === 0,
            'data' => $result,
        ], $result['failed'] === 0 ? 200 : 207);
    }

    public function deleteCategory(Request $request, string $jkId): JsonResponse
    {
        /** @var JadidKhataConnection $conn */
        $conn = $request->attributes->get('jk_connection');
        $found = $this->sync->deactivateCategory($conn, $jkId);

        return response()->json([
            'success' => $found,
            'message' => $found ? 'Category deactivated.' : 'Category mapping not found.',
        ], $found ? 200 : 404);
    }

    public function deleteProduct(Request $request, string $jkId): JsonResponse
    {
        /** @var JadidKhataConnection $conn */
        $conn = $request->attributes->get('jk_connection');
        $found = $this->sync->deactivateProduct($conn, $jkId);

        return response()->json([
            'success' => $found,
            'message' => $found ? 'Product deactivated.' : 'Product mapping not found.',
        ], $found ? 200 : 404);
    }
}
