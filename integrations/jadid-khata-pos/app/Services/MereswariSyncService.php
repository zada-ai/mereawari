<?php

namespace App\Services;

use App\Category;
use App\Models\MereswariConnection;
use App\Product;
use App\Variation;
use App\VariationLocationDetails;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MereswariSyncService
{
    /**
     * Test connectivity & HMAC auth against MereSwari VPS.
     *
     * @return array<string, mixed>
     */
    public function ping(MereswariConnection $conn): array
    {
        return $this->signedPost($conn, '/ping', []);
    }

    /**
     * Push all product categories for a business to MereSwari (parent categories first).
     *
     * @return array<string, mixed>
     */
    public function syncAllCategories(MereswariConnection $conn): array
    {
        $categories = Category::query()
            ->where('business_id', $conn->business_id)
            ->where('category_type', 'product')
            ->orderBy('parent_id')
            ->orderBy('id')
            ->get();

        $totalProcessed = 0;
        $totalFailed = 0;

        foreach ($categories->chunk(200) as $chunk) {
            $payload = [
                'categories' => $chunk->map(fn (Category $cat) => $this->formatCategory($cat))->values()->all(),
            ];

            $res = $this->signedPost($conn, '/categories/sync', $payload);
            $totalProcessed += (int) data_get($res, 'data.processed', 0);
            $totalFailed += (int) data_get($res, 'data.failed', empty($res['success']) ? count($payload['categories']) : 0);
        }

        $conn->update([
            'last_synced_at' => now(),
            'last_status' => "Categories: {$totalProcessed} ok, {$totalFailed} failed",
        ]);

        return [
            'processed' => $totalProcessed,
            'failed' => $totalFailed,
        ];
    }

    /**
     * Push all products (with categories, prices, and location stock) for a business to MereSwari.
     *
     * @return array<string, mixed>
     */
    public function syncAllProducts(MereswariConnection $conn): array
    {
        // Always sync categories first so parent/child categories exist cleanly in MereSwari
        $catResult = $this->syncAllCategories($conn);

        $totalProcessed = 0;
        $totalFailed = 0;

        Product::query()
            ->where('business_id', $conn->business_id)
            ->where('is_inactive', 0)
            ->with(['category', 'unit', 'variations'])
            ->orderBy('id')
            ->chunk(100, function ($products) use ($conn, &$totalProcessed, &$totalFailed) {
                $formatted = [];
                foreach ($products as $product) {
                    $formatted[] = $this->formatProduct($conn, $product);
                }

                if ($formatted === []) {
                    return;
                }

                $res = $this->signedPost($conn, '/products/sync', ['products' => $formatted]);
                $totalProcessed += (int) data_get($res, 'data.processed', 0);
                $totalFailed += (int) data_get($res, 'data.failed', empty($res['success']) ? count($formatted) : 0);
            });

        $conn->update([
            'last_synced_at' => now(),
            'last_status' => "Cats: {$catResult['processed']} ok | Products: {$totalProcessed} ok, {$totalFailed} failed",
        ]);

        return [
            'categories' => $catResult,
            'products' => [
                'processed' => $totalProcessed,
                'failed' => $totalFailed,
            ],
        ];
    }

    /**
     * Push a single created/updated Category to all active MereSwari connections for its business.
     */
    public function pushCategory(Category $category): void
    {
        if (($category->category_type ?? 'product') !== 'product') {
            return;
        }

        $connections = $this->activeAutoConnections((int) $category->business_id);
        foreach ($connections as $conn) {
            try {
                $this->signedPost($conn, '/categories/sync', [
                    'categories' => [$this->formatCategory($category)],
                ]);
            } catch (Throwable $e) {
                Log::warning('MereSwari pushCategory failed', ['cat_id' => $category->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Deactivate a deleted Category on MereSwari.
     */
    public function deactivateCategory(Category $category): void
    {
        $connections = $this->activeAutoConnections((int) $category->business_id);
        foreach ($connections as $conn) {
            try {
                $this->signedDelete($conn, '/categories/'.urlencode((string) $category->id));
            } catch (Throwable $e) {
                Log::warning('MereSwari deactivateCategory failed', ['cat_id' => $category->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Push a single created/updated Product to all active MereSwari connections for its business.
     */
    public function pushProduct(Product $product): void
    {
        $connections = $this->activeAutoConnections((int) $product->business_id);
        if ($connections->isEmpty()) {
            return;
        }

        $product->loadMissing(['category', 'unit', 'variations']);

        foreach ($connections as $conn) {
            try {
                $this->signedPost($conn, '/products/sync', [
                    'products' => [$this->formatProduct($conn, $product)],
                ]);
            } catch (Throwable $e) {
                Log::warning('MereSwari pushProduct failed', ['product_id' => $product->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Deactivate a deleted Product on MereSwari.
     */
    public function deactivateProduct(Product $product): void
    {
        $connections = $this->activeAutoConnections((int) $product->business_id);
        foreach ($connections as $conn) {
            try {
                $this->signedDelete($conn, '/products/'.urlencode((string) $product->id));
            } catch (Throwable $e) {
                Log::warning('MereSwari deactivateProduct failed', ['product_id' => $product->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Push instant stock update when VariationLocationDetails changes (sale / purchase / adjustment).
     */
    public function pushStock(VariationLocationDetails $vld): void
    {
        $product = Product::query()->find($vld->product_id);
        if (! $product) {
            return;
        }

        $connections = $this->activeAutoConnections((int) $product->business_id);
        foreach ($connections as $conn) {
            // If connection is scoped to a specific POS branch/location, ignore other locations
            if ($conn->location_id && (int) $conn->location_id !== (int) $vld->location_id) {
                continue;
            }

            try {
                $qty = $this->resolveProductStock($conn, $product);
                $this->signedPost($conn, '/stock/sync', [
                    'items' => [[
                        'jk_id' => (string) $product->id,
                        'sku' => (string) $product->sku,
                        'stock_qty' => $qty,
                    ]],
                ]);
            } catch (Throwable $e) {
                Log::warning('MereSwari pushStock failed', ['product_id' => $product->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, MereswariConnection>
     */
    protected function activeAutoConnections(int $businessId)
    {
        try {
            return MereswariConnection::query()
                ->where('business_id', $businessId)
                ->where('is_active', true)
                ->where('auto_sync_enabled', true)
                ->get();
        } catch (Throwable $e) {
            return collect();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatCategory(Category $cat): array
    {
        return [
            'jk_id' => (string) $cat->id,
            'name' => (string) $cat->name,
            'parent_jk_id' => ! empty($cat->parent_id) ? (string) $cat->parent_id : null,
            'active' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatProduct(MereswariConnection $conn, Product $product): array
    {
        /** @var Variation|null $firstVar */
        $firstVar = $product->variations->first();
        $price = $firstVar ? (float) ($firstVar->sell_price_inc_tax ?: $firstVar->default_sell_price ?: 0) : 0.0;
        $stock = $this->resolveProductStock($conn, $product);
        $unitName = strtolower(trim((string) ($product->unit->short_name ?? 'pcs')));

        return [
            'jk_id' => (string) $product->id,
            'name' => (string) $product->name,
            'sku' => (string) ($product->sku ?: ('JK-'.$product->id)),
            'category_jk_id' => $product->category_id ? (string) $product->category_id : null,
            'category_name' => $product->category ? (string) $product->category->name : 'General',
            'description' => strip_tags((string) ($product->product_description ?? '')),
            'price' => round($price, 2),
            'stock_qty' => $stock,
            'unit_of_measure' => $unitName ?: 'pcs',
            'unit_value' => 1,
            'active' => ! (bool) ($product->is_inactive ?? false),
            'is_available' => ! (bool) ($product->is_inactive ?? false) && ($product->enable_stock ? $stock > 0 : true),
        ];
    }

    protected function resolveProductStock(MereswariConnection $conn, Product $product): int
    {
        if (! $product->enable_stock) {
            return 999;
        }

        $q = VariationLocationDetails::query()->where('product_id', $product->id);
        if ($conn->location_id) {
            $q->where('location_id', $conn->location_id);
        }

        return max(0, (int) floor((float) $q->sum('qty_available')));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function signedPost(MereswariConnection $conn, string $path, array $payload): array
    {
        $url = rtrim((string) $conn->api_base_url, '/').$path;
        $body = $payload === [] ? '{}' : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", (string) $conn->webhook_secret);

        try {
            $resp = Http::timeout(20)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'X-JK-Api-Key' => $conn->api_key,
                    'X-JK-Timestamp' => $timestamp,
                    'X-JK-Signature' => 'sha256='.$signature,
                ])
                ->withBody($body, 'application/json')
                ->post($url);

            $json = $resp->json();
            if (is_array($json)) {
                return $json;
            }

            return [
                'success' => false,
                'message' => 'HTTP '.$resp->status().': '.mb_substr($resp->body(), 0, 300),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function signedDelete(MereswariConnection $conn, string $path): array
    {
        $url = rtrim((string) $conn->api_base_url, '/').$path;
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', "{$timestamp}.", (string) $conn->webhook_secret);

        try {
            $resp = Http::timeout(15)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'X-JK-Api-Key' => $conn->api_key,
                    'X-JK-Timestamp' => $timestamp,
                    'X-JK-Signature' => 'sha256='.$signature,
                ])
                ->delete($url);

            return $resp->json() ?? ['success' => $resp->successful()];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
