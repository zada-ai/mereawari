<?php

namespace App\Services\Integration;

use App\Models\Integration\JadidKhataConnection;
use App\Models\Integration\JadidKhataIdMap;
use App\Models\Integration\JadidKhataSyncLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuCategory;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\Grocery\Models\GroceryCategory;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Models\GroceryStore;
use Modules\Pharmacy\Models\PharmacyCategory;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Models\PharmacyStore;
use RuntimeException;
use Throwable;

class JadidKhataSyncService
{
    /**
     * Resolve store record for a connection to verify it exists.
     */
    public function resolveStore(string $vertical, int $storeId): ?array
    {
        $model = match ($vertical) {
            'food_delivery' => FoodStore::query()->find($storeId),
            'grocery' => GroceryStore::query()->find($storeId),
            'pharmacy' => PharmacyStore::query()->find($storeId),
            'ecommerce' => EcommerceStore::query()->find($storeId),
            default => null,
        };

        if (! $model) {
            return null;
        }

        return [
            'id' => (int) $model->id,
            'name' => (string) ($model->name ?? ('Store #'.$model->id)),
        ];
    }

    /**
     * Sync categories from Jadid Khata into the connected vertical/store.
     *
     * @param  array<int, array<string, mixed>>  $categories
     * @return array<string, mixed>
     */
    public function syncCategories(JadidKhataConnection $conn, array $categories): array
    {
        $processed = 0;
        $failed = 0;
        $mapped = [];
        $errors = [];

        // Sort parent categories before child categories so parent_jk_id resolves cleanly
        usort($categories, static function ($a, $b) {
            $aHasParent = ! empty($a['parent_jk_id']) ? 1 : 0;
            $bHasParent = ! empty($b['parent_jk_id']) ? 1 : 0;

            return $aHasParent <=> $bHasParent;
        });

        foreach ($categories as $idx => $item) {
            $jkId = trim((string) ($item['jk_id'] ?? ''));
            $name = trim((string) ($item['name'] ?? ''));

            if ($jkId === '' || $name === '') {
                $failed++;
                $errors[] = ['index' => $idx, 'jk_id' => $jkId, 'error' => 'jk_id and name are required.'];
                continue;
            }

            try {
                $localId = DB::transaction(fn () => $this->upsertCategory($conn, $jkId, $name, $item));
                $mapped[$jkId] = $localId;
                $processed++;
            } catch (Throwable $e) {
                $failed++;
                $errors[] = ['index' => $idx, 'jk_id' => $jkId, 'error' => $e->getMessage()];
            }
        }

        $conn->update(['last_synced_at' => now()]);
        $this->logSync($conn, 'inbound', 'categories.sync', $processed, $failed, $errors ? json_encode(array_slice($errors, 0, 10)) : 'OK');

        return [
            'processed' => $processed,
            'failed' => $failed,
            'mapped' => $mapped,
            'errors' => $errors,
        ];
    }

    /**
     * Sync products from Jadid Khata into the connected vertical/store.
     * Automatically generates/links categories sent by Jadid Khata.
     *
     * @param  array<int, array<string, mixed>>  $products
     * @return array<string, mixed>
     */
    public function syncProducts(JadidKhataConnection $conn, array $products): array
    {
        $processed = 0;
        $failed = 0;
        $mapped = [];
        $errors = [];

        foreach ($products as $idx => $item) {
            $jkId = trim((string) ($item['jk_id'] ?? ''));
            $name = trim((string) ($item['name'] ?? ''));

            if ($jkId === '' || $name === '') {
                $failed++;
                $errors[] = ['index' => $idx, 'jk_id' => $jkId, 'error' => 'jk_id and name are required.'];
                continue;
            }

            try {
                $localId = DB::transaction(fn () => $this->upsertProduct($conn, $jkId, $name, $item));
                $mapped[$jkId] = $localId;
                $processed++;
            } catch (Throwable $e) {
                $failed++;
                $errors[] = ['index' => $idx, 'jk_id' => $jkId, 'error' => $e->getMessage()];
            }
        }

        $conn->update(['last_synced_at' => now()]);
        $this->logSync($conn, 'inbound', 'products.sync', $processed, $failed, $errors ? json_encode(array_slice($errors, 0, 10)) : 'OK');

        return [
            'processed' => $processed,
            'failed' => $failed,
            'mapped' => $mapped,
            'errors' => $errors,
        ];
    }

    /**
     * Fast real-time stock / availability sync from Jadid Khata POS.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function syncStock(JadidKhataConnection $conn, array $items): array
    {
        $processed = 0;
        $failed = 0;
        $errors = [];

        foreach ($items as $idx => $item) {
            $jkId = trim((string) ($item['jk_id'] ?? ''));
            $sku = trim((string) ($item['sku'] ?? ''));

            if ($jkId === '' && $sku === '') {
                $failed++;
                $errors[] = ['index' => $idx, 'error' => 'jk_id or sku is required.'];
                continue;
            }

            try {
                DB::transaction(fn () => $this->applyStockUpdate($conn, $jkId, $sku, $item));
                $processed++;
            } catch (Throwable $e) {
                $failed++;
                $errors[] = ['index' => $idx, 'jk_id' => $jkId, 'sku' => $sku, 'error' => $e->getMessage()];
            }
        }

        $conn->update(['last_synced_at' => now()]);
        $this->logSync($conn, 'inbound', 'stock.sync', $processed, $failed, $errors ? json_encode(array_slice($errors, 0, 10)) : 'OK');

        return [
            'processed' => $processed,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    /**
     * Soft-deactivate a synced category.
     */
    public function deactivateCategory(JadidKhataConnection $conn, string $jkId): bool
    {
        $map = JadidKhataIdMap::query()
            ->where('connection_id', $conn->id)
            ->where('entity_type', 'category')
            ->where('jk_id', $jkId)
            ->first();

        if (! $map) {
            return false;
        }

        match ($conn->vertical) {
            'food_delivery' => MenuCategory::query()->where('id', $map->local_id)->update(['active' => false]),
            'grocery' => GroceryCategory::query()->where('id', $map->local_id)->update(['active' => false]),
            'pharmacy' => PharmacyCategory::query()->where('id', $map->local_id)->update(['active' => false]),
            'ecommerce' => EcommerceCategory::query()->where('id', $map->local_id)->update(['active' => false]),
            default => null,
        };

        $this->logSync($conn, 'inbound', 'category.deactivate', 1, 0, "jk_id={$jkId}");

        return true;
    }

    /**
     * Soft-deactivate a synced product.
     */
    public function deactivateProduct(JadidKhataConnection $conn, string $jkId): bool
    {
        $map = JadidKhataIdMap::query()
            ->where('connection_id', $conn->id)
            ->where('entity_type', 'product')
            ->where('jk_id', $jkId)
            ->first();

        if (! $map) {
            return false;
        }

        match ($conn->vertical) {
            'food_delivery' => MenuItem::query()->where('id', $map->local_id)->update(['active' => false, 'is_available' => false]),
            'grocery' => GroceryProduct::query()->where('id', $map->local_id)->update(['active' => false, 'is_available' => false]),
            'pharmacy' => PharmacyProduct::query()->where('id', $map->local_id)->update(['active' => false, 'is_available' => false]),
            'ecommerce' => EcommerceProduct::query()->where('id', $map->local_id)->update(['status' => EcommerceProduct::STATUS_HIDDEN]),
            default => null,
        };

        $this->logSync($conn, 'inbound', 'product.deactivate', 1, 0, "jk_id={$jkId}");

        return true;
    }

    /**
     * Phase 2 helper: push an online MereSwari order to Jadid Khata POS webhook with HMAC-SHA256 signature.
     *
     * @param  array<string, mixed>  $orderPayload
     */
    public function pushOrderToJadidKhata(JadidKhataConnection $conn, array $orderPayload): bool
    {
        $url = trim((string) ($conn->jk_webhook_url ?? ''));
        if ($url === '' || ! $conn->is_active) {
            return false;
        }

        $body = json_encode($orderPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", (string) $conn->webhook_secret);

        try {
            $resp = Http::timeout(15)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-MS-Api-Key' => $conn->api_key,
                    'X-MS-Timestamp' => $timestamp,
                    'X-MS-Signature' => 'sha256='.$signature,
                    'X-MS-Event' => 'order.created',
                ])
                ->withBody($body, 'application/json')
                ->post($url);

            $ok = $resp->successful();
            $this->logSync(
                $conn,
                'outbound',
                'order.push',
                $ok ? 1 : 0,
                $ok ? 0 : 1,
                $ok ? 'HTTP '.$resp->status() : 'HTTP '.$resp->status().': '.mb_substr($resp->body(), 0, 300),
                ['order_id' => $orderPayload['order_id'] ?? null]
            );

            return $ok;
        } catch (Throwable $e) {
            Log::error('Jadid Khata order push failed', [
                'connection_id' => $conn->id,
                'error' => $e->getMessage(),
            ]);
            $this->logSync($conn, 'outbound', 'order.push', 0, 1, $e->getMessage(), ['order_id' => $orderPayload['order_id'] ?? null]);

            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function upsertCategory(JadidKhataConnection $conn, string $jkId, string $name, array $item): int
    {
        $sortOrder = (int) ($item['sort_order'] ?? 0);
        $active = array_key_exists('active', $item) ? (bool) $item['active'] : true;

        $map = JadidKhataIdMap::query()
            ->where('connection_id', $conn->id)
            ->where('entity_type', 'category')
            ->where('jk_id', $jkId)
            ->first();

        $localId = $map?->local_id;

        if ($conn->vertical === 'food_delivery') {
            $cat = $localId
                ? MenuCategory::withTrashed()->where('id', $localId)->where('food_store_id', $conn->store_id)->first()
                : null;
            if (! $cat) {
                $cat = MenuCategory::withTrashed()
                    ->where('food_store_id', $conn->store_id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->first();
            }
            if ($cat) {
                if ($cat->trashed()) {
                    $cat->restore();
                }
                $cat->update(['name' => $name, 'sort_order' => $sortOrder, 'active' => $active]);
            } else {
                $cat = MenuCategory::query()->create([
                    'food_store_id' => $conn->store_id,
                    'name' => $name,
                    'sort_order' => $sortOrder,
                    'active' => $active,
                ]);
            }
            $localId = (int) $cat->id;
        } elseif ($conn->vertical === 'grocery') {
            $cat = $localId
                ? GroceryCategory::withTrashed()->where('id', $localId)->where('grocery_store_id', $conn->store_id)->first()
                : null;
            if (! $cat) {
                $cat = GroceryCategory::withTrashed()
                    ->where('grocery_store_id', $conn->store_id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->first();
            }
            if ($cat) {
                if ($cat->trashed()) {
                    $cat->restore();
                }
                $cat->update(['name' => $name, 'sort_order' => $sortOrder, 'active' => $active]);
            } else {
                $cat = GroceryCategory::query()->create([
                    'grocery_store_id' => $conn->store_id,
                    'name' => $name,
                    'sort_order' => $sortOrder,
                    'active' => $active,
                ]);
            }
            $localId = (int) $cat->id;
        } elseif ($conn->vertical === 'pharmacy') {
            $cat = $localId
                ? PharmacyCategory::withTrashed()->where('id', $localId)->where('pharmacy_store_id', $conn->store_id)->first()
                : null;
            if (! $cat) {
                $cat = PharmacyCategory::withTrashed()
                    ->where('pharmacy_store_id', $conn->store_id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->first();
            }
            if ($cat) {
                if ($cat->trashed()) {
                    $cat->restore();
                }
                $cat->update(['name' => $name, 'sort_order' => $sortOrder, 'active' => $active]);
            } else {
                $cat = PharmacyCategory::query()->create([
                    'pharmacy_store_id' => $conn->store_id,
                    'name' => $name,
                    'sort_order' => $sortOrder,
                    'active' => $active,
                ]);
            }
            $localId = (int) $cat->id;
        } elseif ($conn->vertical === 'ecommerce') {
            $parentId = null;
            $parentJkId = trim((string) ($item['parent_jk_id'] ?? ''));
            if ($parentJkId !== '') {
                $parentId = JadidKhataIdMap::query()
                    ->where('connection_id', $conn->id)
                    ->where('entity_type', 'category')
                    ->where('jk_id', $parentJkId)
                    ->value('local_id');
            }

            $cat = $localId ? EcommerceCategory::withTrashed()->find($localId) : null;
            if (! $cat) {
                $cat = EcommerceCategory::withTrashed()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->when($parentId, fn ($q) => $q->where('parent_id', $parentId))
                    ->first();
            }
            if ($cat) {
                if ($cat->trashed()) {
                    $cat->restore();
                }
                $cat->update([
                    'name' => $name,
                    'parent_id' => $parentId ?? $cat->parent_id,
                    'sort_order' => $sortOrder,
                    'active' => $active,
                ]);
            } else {
                $cat = EcommerceCategory::query()->create([
                    'parent_id' => $parentId,
                    'name' => $name,
                    'sort_order' => $sortOrder,
                    'active' => $active,
                    'is_returnable' => true,
                ]);
            }
            $localId = (int) $cat->id;
        } else {
            throw new RuntimeException('Unsupported vertical: '.$conn->vertical);
        }

        JadidKhataIdMap::query()->updateOrCreate(
            [
                'connection_id' => $conn->id,
                'entity_type' => 'category',
                'jk_id' => $jkId,
            ],
            [
                'local_id' => $localId,
            ]
        );

        return $localId;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function upsertProduct(JadidKhataConnection $conn, string $jkId, string $name, array $item): int
    {
        $categoryId = $this->resolveOrCreateCategoryForProduct($conn, $item);
        $price = max(0, (float) ($item['price'] ?? 0));
        $discountPrice = isset($item['discount_price']) && $item['discount_price'] !== '' ? (float) $item['discount_price'] : null;
        $stockQty = max(0, (int) ($item['stock_qty'] ?? 0));
        $active = array_key_exists('active', $item) ? (bool) $item['active'] : true;
        $isAvailable = array_key_exists('is_available', $item) ? (bool) $item['is_available'] : ($active && $stockQty > 0);
        $description = isset($item['description']) ? (string) $item['description'] : null;
        $sortOrder = (int) ($item['sort_order'] ?? 0);
        $sku = trim((string) ($item['sku'] ?? ''));
        if ($sku === '') {
            $sku = 'JK-'.$conn->store_id.'-'.Str::upper(Str::slug($jkId));
        }

        $map = JadidKhataIdMap::query()
            ->where('connection_id', $conn->id)
            ->where('entity_type', 'product')
            ->where('jk_id', $jkId)
            ->first();

        $localId = $map?->local_id;

        if ($conn->vertical === 'food_delivery') {
            $product = $localId
                ? MenuItem::withTrashed()->where('id', $localId)->where('food_store_id', $conn->store_id)->first()
                : null;

            $discount = ($discountPrice !== null && $discountPrice < $price) ? round($price - $discountPrice, 2) : 0;

            $attrs = [
                'food_store_id' => $conn->store_id,
                'food_menu_category_id' => $categoryId,
                'name' => $name,
                'description' => $description,
                'base_price' => $price,
                'discount' => $discount,
                'discount_type' => 'fixed',
                'is_available' => $isAvailable,
                'active' => $active,
                'sort_order' => $sortOrder,
            ];

            if ($product) {
                if ($product->trashed()) {
                    $product->restore();
                }
                $product->update($attrs);
            } else {
                $product = MenuItem::query()->create($attrs);
            }
            $localId = (int) $product->id;
        } elseif ($conn->vertical === 'grocery') {
            $unit = strtolower(trim((string) ($item['unit_of_measure'] ?? 'pcs')));
            if (! in_array($unit, GroceryProduct::UNITS, true)) {
                $unit = 'pcs';
            }
            $unitValue = max(0.01, (float) ($item['unit_value'] ?? 1));

            $product = $localId
                ? GroceryProduct::withTrashed()->where('id', $localId)->where('grocery_store_id', $conn->store_id)->first()
                : null;
            if (! $product) {
                $product = GroceryProduct::withTrashed()
                    ->where('grocery_store_id', $conn->store_id)
                    ->where('sku', $sku)
                    ->first();
            }

            $attrs = [
                'grocery_store_id' => $conn->store_id,
                'grocery_category_id' => $categoryId,
                'sku' => $sku,
                'name' => $name,
                'description' => $description,
                'unit_of_measure' => $unit,
                'unit_value' => $unitValue,
                'price' => $price,
                'discount_price' => $discountPrice,
                'stock_qty' => $stockQty,
                'is_available' => $isAvailable,
                'active' => $active,
                'sort_order' => $sortOrder,
            ];

            if ($product) {
                if ($product->trashed()) {
                    $product->restore();
                }
                $product->update($attrs);
            } else {
                $product = GroceryProduct::query()->create($attrs);
            }
            $localId = (int) $product->id;
        } elseif ($conn->vertical === 'pharmacy') {
            $unit = strtolower(trim((string) ($item['unit_of_measure'] ?? 'pack')));
            if (! in_array($unit, PharmacyProduct::UNITS, true)) {
                $unit = 'pack';
            }
            $unitValue = max(0.01, (float) ($item['unit_value'] ?? 1));

            $product = $localId
                ? PharmacyProduct::withTrashed()->where('id', $localId)->where('pharmacy_store_id', $conn->store_id)->first()
                : null;
            if (! $product) {
                $product = PharmacyProduct::withTrashed()
                    ->where('pharmacy_store_id', $conn->store_id)
                    ->where('sku', $sku)
                    ->first();
            }

            $attrs = [
                'pharmacy_store_id' => $conn->store_id,
                'pharmacy_category_id' => $categoryId,
                'sku' => $sku,
                'name' => $name,
                'generic_name' => $item['generic_name'] ?? null,
                'manufacturer' => $item['manufacturer'] ?? null,
                'strength' => $item['strength'] ?? null,
                'dosage_form' => $item['dosage_form'] ?? null,
                'pack_size' => $item['pack_size'] ?? null,
                'description' => $description,
                'unit_of_measure' => $unit,
                'unit_value' => $unitValue,
                'price' => $price,
                'discount_price' => $discountPrice,
                'stock_qty' => $stockQty,
                'requires_prescription' => (bool) ($item['requires_prescription'] ?? false),
                'is_available' => $isAvailable,
                'active' => $active,
                'sort_order' => $sortOrder,
            ];

            if ($product) {
                if ($product->trashed()) {
                    $product->restore();
                }
                $product->update($attrs);
            } else {
                $product = PharmacyProduct::query()->create($attrs);
            }
            $localId = (int) $product->id;
        } elseif ($conn->vertical === 'ecommerce') {
            $product = $localId
                ? EcommerceProduct::withTrashed()->where('id', $localId)->where('ecommerce_store_id', $conn->store_id)->first()
                : null;

            $attrs = [
                'ecommerce_store_id' => $conn->store_id,
                'ecommerce_category_id' => $categoryId,
                'name' => $name,
                'description' => $description,
                'status' => $active ? EcommerceProduct::STATUS_ACTIVE : EcommerceProduct::STATUS_HIDDEN,
                'has_variants' => false,
                'sort_order' => $sortOrder,
            ];

            if ($product) {
                if ($product->trashed()) {
                    $product->restore();
                }
                $product->update($attrs);
            } else {
                $product = EcommerceProduct::query()->create($attrs);
            }

            // Upsert default variant carrying SKU, price & stock
            $variant = EcommerceProductVariant::withTrashed()
                ->where('ecommerce_product_id', $product->id)
                ->where('ecommerce_store_id', $conn->store_id)
                ->first();

            $sellPrice = ($discountPrice !== null && $discountPrice > 0 && $discountPrice < $price) ? $discountPrice : $price;
            $compareAt = ($discountPrice !== null && $discountPrice > 0 && $discountPrice < $price) ? $price : null;

            $variantAttrs = [
                'ecommerce_product_id' => $product->id,
                'ecommerce_store_id' => $conn->store_id,
                'sku' => $sku,
                'options_key' => 'default',
                'price' => $sellPrice,
                'compare_at_price' => $compareAt,
                'stock_qty' => $stockQty,
                'is_active' => $active && $isAvailable,
                'sort_order' => 0,
            ];

            if ($variant) {
                if ($variant->trashed()) {
                    $variant->restore();
                }
                $variant->update($variantAttrs);
            } else {
                EcommerceProductVariant::query()->create($variantAttrs);
            }

            $localId = (int) $product->id;
        } else {
            throw new RuntimeException('Unsupported vertical: '.$conn->vertical);
        }

        JadidKhataIdMap::query()->updateOrCreate(
            [
                'connection_id' => $conn->id,
                'entity_type' => 'product',
                'jk_id' => $jkId,
            ],
            [
                'local_id' => $localId,
                'sku' => $sku,
            ]
        );

        return $localId;
    }

    /**
     * Resolve or auto-generate the product's category from Jadid Khata payload.
     *
     * @param  array<string, mixed>  $item
     */
    protected function resolveOrCreateCategoryForProduct(JadidKhataConnection $conn, array $item): int
    {
        $catJkId = trim((string) ($item['category_jk_id'] ?? ''));
        $catName = trim((string) ($item['category_name'] ?? ''));

        if ($catJkId !== '') {
            $mappedId = JadidKhataIdMap::query()
                ->where('connection_id', $conn->id)
                ->where('entity_type', 'category')
                ->where('jk_id', $catJkId)
                ->value('local_id');

            if ($mappedId) {
                return (int) $mappedId;
            }
        }

        if ($conn->auto_create_categories) {
            $effectiveName = $catName !== '' ? $catName : 'General';
            $effectiveJkId = $catJkId !== '' ? $catJkId : ('auto_'.Str::slug($effectiveName));

            return $this->upsertCategory($conn, $effectiveJkId, $effectiveName, ['active' => true]);
        }

        throw new RuntimeException('Category not mapped and auto_create_categories is disabled.');
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function applyStockUpdate(JadidKhataConnection $conn, string $jkId, string $sku, array $item): void
    {
        $mapQuery = JadidKhataIdMap::query()
            ->where('connection_id', $conn->id)
            ->where('entity_type', 'product');

        if ($jkId !== '') {
            $map = (clone $mapQuery)->where('jk_id', $jkId)->first();
        } else {
            $map = (clone $mapQuery)->where('sku', $sku)->first();
        }

        $hasAbsolute = array_key_exists('stock_qty', $item) && $item['stock_qty'] !== null && $item['stock_qty'] !== '';
        $delta = (int) ($item['delta'] ?? 0);

        if ($conn->vertical === 'grocery') {
            $product = $map
                ? GroceryProduct::query()->where('id', $map->local_id)->where('grocery_store_id', $conn->store_id)->first()
                : GroceryProduct::query()->where('grocery_store_id', $conn->store_id)->where('sku', $sku)->first();

            if (! $product) {
                throw new RuntimeException('Grocery product not found.');
            }
            $newQty = $hasAbsolute ? max(0, (int) $item['stock_qty']) : max(0, (int) $product->stock_qty + $delta);
            $product->update([
                'stock_qty' => $newQty,
                'is_available' => $newQty > 0,
            ]);
        } elseif ($conn->vertical === 'pharmacy') {
            $product = $map
                ? PharmacyProduct::query()->where('id', $map->local_id)->where('pharmacy_store_id', $conn->store_id)->first()
                : PharmacyProduct::query()->where('pharmacy_store_id', $conn->store_id)->where('sku', $sku)->first();

            if (! $product) {
                throw new RuntimeException('Pharmacy product not found.');
            }
            $newQty = $hasAbsolute ? max(0, (int) $item['stock_qty']) : max(0, (int) $product->stock_qty + $delta);
            $product->update([
                'stock_qty' => $newQty,
                'is_available' => $newQty > 0,
            ]);
        } elseif ($conn->vertical === 'ecommerce') {
            $variant = $map
                ? EcommerceProductVariant::query()->where('ecommerce_product_id', $map->local_id)->where('ecommerce_store_id', $conn->store_id)->first()
                : EcommerceProductVariant::query()->where('ecommerce_store_id', $conn->store_id)->where('sku', $sku)->first();

            if (! $variant) {
                throw new RuntimeException('Ecommerce variant not found.');
            }
            $newQty = $hasAbsolute ? max(0, (int) $item['stock_qty']) : max(0, (int) $variant->stock_qty + $delta);
            $variant->update([
                'stock_qty' => $newQty,
                'is_active' => $newQty > 0,
            ]);
        } elseif ($conn->vertical === 'food_delivery') {
            $product = $map
                ? MenuItem::query()->where('id', $map->local_id)->where('food_store_id', $conn->store_id)->first()
                : null;

            if (! $product) {
                throw new RuntimeException('Food menu item not found.');
            }
            $available = $hasAbsolute ? ((int) $item['stock_qty'] > 0) : ($delta > 0);
            $product->update(['is_available' => $available]);
        }
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    protected function logSync(
        JadidKhataConnection $conn,
        string $direction,
        string $action,
        int $processed,
        int $failed,
        ?string $summary = null,
        ?array $meta = null
    ): void {
        $status = $failed === 0 ? 'success' : ($processed > 0 ? 'partial' : 'failed');

        JadidKhataSyncLog::query()->create([
            'connection_id' => $conn->id,
            'direction' => $direction,
            'action' => $action,
            'status' => $status,
            'processed_count' => $processed,
            'failed_count' => $failed,
            'summary' => $summary,
            'payload_meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
