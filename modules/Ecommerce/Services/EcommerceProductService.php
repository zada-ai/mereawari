<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductImage;
use Modules\Ecommerce\Models\EcommerceProductOption;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceStore;

/**
 * @group Ecommerce-Service-Product
 *
 * The one place that validates and persists a product with its options and variants, shared by
 * the admin panel, the seller web portal and the seller mobile API.
 *
 * Payload shape:
 *   category_id, brand_id?, name, description?, status, weight_grams?, length_cm?, width_cm?,
 *   height_cm?, is_returnable?, sort_order?,
 *   specs:    [{name, value}],
 *   options:  [{name, values: [string, ...]}]            (empty for a simple product)
 *   variants: [{id?, sku, price, compare_at_price?, stock_qty, weight_grams?, is_active?,
 *               options: [string, ...]}]                  (one value per option, same order)
 */
class EcommerceProductService
{
    public const MAX_OPTIONS = 3;

    public const MAX_VALUES_PER_OPTION = 30;

    public const MAX_VARIANTS = 100;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> validated, normalised payload
     *
     * @throws ValidationException
     */
    public function validate(array $input, EcommerceStore $store, ?EcommerceProduct $product = null): array
    {
        $validator = Validator::make($input, [
            'category_id' => 'required|integer|exists:ecommerce_categories,id,deleted_at,NULL',
            'brand_id' => 'nullable|integer|exists:ecommerce_brands,id,deleted_at,NULL',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:20000',
            'status' => 'required|string|in:'.implode(',', EcommerceProduct::STATUSES),
            'weight_grams' => 'nullable|integer|min:0|max:1000000',
            'length_cm' => 'nullable|numeric|min:0|max:10000',
            'width_cm' => 'nullable|numeric|min:0|max:10000',
            'height_cm' => 'nullable|numeric|min:0|max:10000',
            'is_returnable' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
            'specs' => 'nullable|array|max:50',
            'specs.*.name' => 'required|string|max:100',
            'specs.*.value' => 'required|string|max:255',
            'options' => 'nullable|array|max:'.self::MAX_OPTIONS,
            'options.*.name' => 'required|string|max:60',
            'options.*.values' => 'required|array|min:1|max:'.self::MAX_VALUES_PER_OPTION,
            'options.*.values.*' => 'required|string|max:60',
            'variants' => 'required|array|min:1|max:'.self::MAX_VARIANTS,
            'variants.*.id' => 'nullable|integer',
            'variants.*.sku' => 'required|string|max:100',
            'variants.*.price' => 'required|numeric|min:0|max:99999999',
            'variants.*.compare_at_price' => 'nullable|numeric|min:0|max:99999999',
            'variants.*.stock_qty' => 'required|integer|min:0|max:10000000',
            'variants.*.weight_grams' => 'nullable|integer|min:0|max:1000000',
            'variants.*.is_active' => 'nullable|boolean',
            'variants.*.options' => 'nullable|array',
            'variants.*.options.*' => 'required|string|max:60',
        ]);

        $validator->after(function ($validator) use ($input, $store, $product) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $this->crossCheck($validator, $input, $store, $product);
        });

        $data = $validator->validate();

        $data['options'] = array_values($data['options'] ?? []);
        $data['specs'] = array_values($data['specs'] ?? []);
        $data['variants'] = array_values($data['variants']);

        return $data;
    }

    /**
     * Create or update a product (with options, variants and specs) for a seller.
     *
     * @param  array<string, mixed>  $data  output of {@see validate()}
     */
    public function save(EcommerceStore $store, array $data, ?EcommerceProduct $product = null): EcommerceProduct
    {
        return DB::transaction(function () use ($store, $data, $product) {
            $attributes = [
                'ecommerce_store_id' => $store->id,
                'ecommerce_category_id' => $data['category_id'],
                'ecommerce_brand_id' => $data['brand_id'] ?? null,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'status' => $data['status'],
                'has_variants' => ! empty($data['options']),
                'weight_grams' => $data['weight_grams'] ?? null,
                'length_cm' => $data['length_cm'] ?? null,
                'width_cm' => $data['width_cm'] ?? null,
                'height_cm' => $data['height_cm'] ?? null,
                'is_returnable' => array_key_exists('is_returnable', $data) ? $data['is_returnable'] : null,
                'sort_order' => $data['sort_order'] ?? 0,
            ];

            if ($product) {
                $product->update($attributes);
            } else {
                $product = EcommerceProduct::create($attributes);
            }

            $valueIdsByOption = $this->syncOptions($product, $data['options']);
            $this->syncVariants($product, $data['variants'], $valueIdsByOption);
            $this->syncSpecs($product, $data['specs']);

            return $this->load($product);
        });
    }

    /** Product with everything the editors and the API need. */
    public function load(EcommerceProduct $product): EcommerceProduct
    {
        return $product->fresh()->load([
            'category:id,name,parent_id',
            'brand:id,name',
            'options.values',
            'variants.optionValues',
            'images',
            'productAttributes',
        ]);
    }

    /**
     * Flat array form used by every JSON response.
     *
     * @return array<string, mixed>
     */
    public function present(EcommerceProduct $product): array
    {
        $product = $product->relationLoaded('variants') ? $product : $this->load($product);

        return [
            'id' => $product->id,
            'store_id' => $product->ecommerce_store_id,
            'category_id' => $product->ecommerce_category_id,
            'category' => $product->category?->name,
            'brand_id' => $product->ecommerce_brand_id,
            'brand' => $product->brand?->name,
            'name' => $product->name,
            'description' => $product->description,
            'status' => $product->status,
            'image_url' => $product->image_url,
            'has_variants' => $product->has_variants,
            'weight_grams' => $product->weight_grams,
            'length_cm' => $product->length_cm,
            'width_cm' => $product->width_cm,
            'height_cm' => $product->height_cm,
            'is_returnable' => $product->is_returnable,
            'sort_order' => $product->sort_order,
            'specs' => $product->productAttributes->map(fn ($a) => ['name' => $a->attribute_name, 'value' => $a->attribute_value])->all(),
            'options' => $product->options->map(fn ($o) => [
                'id' => $o->id,
                'name' => $o->name,
                'values' => $o->values->pluck('value')->all(),
            ])->all(),
            'variants' => $product->variants->map(fn (EcommerceProductVariant $v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'price' => $v->price,
                'compare_at_price' => $v->compare_at_price,
                'stock_qty' => $v->stock_qty,
                'reserved_qty' => $v->reserved_qty,
                'available_qty' => $v->available_qty,
                'weight_grams' => $v->weight_grams,
                'is_active' => $v->is_active,
                'options' => $v->optionValues->sortBy('ecommerce_product_option_id')->pluck('value')->values()->all(),
                'label' => $v->optionLabel(),
            ])->all(),
            'images' => $product->images->map(fn ($i) => ['id' => $i->id, 'url' => $i->url, 'variant_id' => $i->ecommerce_product_variant_id, 'color' => $i->color_value])->all(),
            'created_at' => $product->created_at?->toIso8601String(),
        ];
    }

    /**
     * Compact row for catalog lists (requires `variants` and `category` to be loaded).
     *
     * @return array<string, mixed>
     */
    public function summary(EcommerceProduct $product): array
    {
        $variants = $product->variants;
        $prices = $variants->pluck('price');

        return [
            'id' => $product->id,
            'store_id' => $product->ecommerce_store_id,
            'name' => $product->name,
            'image_url' => $product->image_url,
            'status' => $product->status,
            'category' => $product->category?->name,
            'variant_count' => $variants->count(),
            'price_min' => $prices->min(),
            'price_max' => $prices->max(),
            'stock_total' => (int) $variants->sum('stock_qty'),
            'available_total' => (int) $variants->sum(fn ($v) => max(0, $v->stock_qty - $v->reserved_qty)),
            'skus' => $variants->pluck('sku')->take(3)->all(),
        ];
    }

    /**
     * Shared catalog list query for sellers (`$storeId` set) and the admin (null = every seller).
     *
     * @param  array{q?: string, category_id?: int|string, status?: string}  $filters
     */
    public function paginate(?int $storeId, array $filters, int $perPage = 20): \Illuminate\Pagination\LengthAwarePaginator
    {
        $q = trim((string) ($filters['q'] ?? ''));

        return EcommerceProduct::query()
            ->with(['category:id,name', 'variants', 'store:id,name'])
            ->when($storeId, fn ($query) => $query->where('ecommerce_store_id', $storeId))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('name', 'like', "%{$q}%")
                        ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', "%{$q}%"));
                });
            })
            ->when(! empty($filters['category_id']), fn ($query) => $query->where('ecommerce_category_id', (int) $filters['category_id']))
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(max(1, min(100, $perPage)));
    }

    /**
     * Active categories as a flat, depth-ordered list ("Fashion", "Fashion › Shoes") for selects.
     *
     * @return array<int, array{id: int, name: string, label: string, parent_id: ?int}>
     */
    public function categoryOptions(): array
    {
        $all = \Modules\Ecommerce\Models\EcommerceCategory::query()
            ->where('active', true)
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'parent_id', 'name']);

        $byParent = $all->groupBy(fn ($c) => $c->parent_id ?? 0);
        $out = [];
        $walk = function (int $parent, string $prefix) use (&$walk, &$out, $byParent) {
            foreach ($byParent->get($parent, collect()) as $c) {
                $label = $prefix === '' ? $c->name : $prefix.' › '.$c->name;
                $out[] = ['id' => $c->id, 'name' => $c->name, 'label' => $label, 'parent_id' => $c->parent_id];
                $walk($c->id, $label);
            }
        };
        $walk(0, '');

        return $out;
    }

    /** Store an uploaded gallery image; the first one becomes the product's cover image. */
    public function addImage(EcommerceProduct $product, UploadedFile $file, ?int $variantId = null, ?string $colorValue = null): EcommerceProductImage
    {
        $colorValue = $this->validColor($product, $colorValue);
        if ($variantId !== null && ! $product->variants()->whereKey($variantId)->exists()) {
            throw ValidationException::withMessages(['variant_id' => 'That variant does not belong to this product.']);
        }

        $filename = EcommerceUpload::store($file, 'uploads/ecommerce/products');

        $image = $product->images()->create([
            'ecommerce_product_variant_id' => $variantId,
            'color_value' => $colorValue,
            'path' => $filename,
            'sort_order' => (int) $product->images()->max('sort_order') + 1,
        ]);

        if (! $product->image) {
            $product->update(['image' => $filename]);
        }

        return $image;
    }

    /** Say which colour an existing photo shows (null = shared by every colour). */
    public function setImageColor(EcommerceProduct $product, int $imageId, ?string $colorValue): EcommerceProductImage
    {
        $image = $product->images()->findOrFail($imageId);
        $image->update(['color_value' => $this->validColor($product, $colorValue)]);

        return $image;
    }

    /**
     * A photo's colour must be one of the product's colour option values, so a typo can never hide a photo from every colour.
     *
     * @throws ValidationException
     */
    private function validColor(EcommerceProduct $product, ?string $colorValue): ?string
    {
        $colorValue = $colorValue === null ? null : trim($colorValue);
        if ($colorValue === null || $colorValue === '') {
            return null;
        }
        $known = $product->options()->with('values')->get()
            ->filter(fn ($o) => preg_match('/colo|coul|لون/iu', (string) $o->name))
            ->flatMap(fn ($o) => $o->values->pluck('value'))->all();
        foreach ($known as $value) {
            if (mb_strtolower((string) $value) === mb_strtolower($colorValue)) {
                return (string) $value;
            }
        }

        throw ValidationException::withMessages(['color_value' => 'That colour is not one of this product\'s colours.']);
    }

    public function removeImage(EcommerceProduct $product, int $imageId): void
    {
        $image = $product->images()->findOrFail($imageId);
        Storage::disk('local')->delete('uploads/ecommerce/products/'.$image->path);
        $image->delete();

        if ($product->image === $image->path) {
            $product->update(['image' => $product->images()->orderBy('sort_order')->value('path')]);
        }
    }

    /** Soft-delete a product, freeing its SKUs for reuse. */
    public function delete(EcommerceProduct $product): void
    {
        DB::transaction(function () use ($product) {
            foreach ($product->variants()->get() as $variant) {
                $this->trashVariant($variant);
            }
            foreach ($product->images()->get() as $image) {
                Storage::disk('local')->delete('uploads/ecommerce/products/'.$image->path);
            }
            $product->images()->delete();
            $product->delete();
        });
    }

    // ---------------------------------------------------------------- internals

    private function crossCheck($validator, array $input, EcommerceStore $store, ?EcommerceProduct $product): void
    {
        $options = array_values($input['options'] ?? []);
        $variants = array_values($input['variants'] ?? []);

        // Option names and each option's values must be unique (case-insensitive).
        $names = array_map(fn ($o) => mb_strtolower(trim($o['name'])), $options);
        if (count($names) !== count(array_unique($names))) {
            $validator->errors()->add('options', 'Option names must be unique.');
        }
        foreach ($options as $i => $option) {
            $vals = array_map(fn ($v) => mb_strtolower(trim($v)), $option['values']);
            if (count($vals) !== count(array_unique($vals))) {
                $validator->errors()->add("options.$i.values", 'Option values must be unique.');
            }
        }

        if (empty($options) && count($variants) !== 1) {
            $validator->errors()->add('variants', 'A product without options has exactly one variant.');

            return;
        }

        $seenKeys = [];
        $seenSkus = [];
        $existing = $product ? $product->variants()->get()->keyBy('id') : collect();

        foreach ($variants as $i => $variant) {
            $combo = array_values($variant['options'] ?? []);

            if (count($combo) !== count($options)) {
                $validator->errors()->add("variants.$i.options", 'Choose one value for every option.');

                continue;
            }

            foreach ($combo as $j => $value) {
                $allowed = array_map(fn ($v) => mb_strtolower(trim($v)), $options[$j]['values']);
                if (! in_array(mb_strtolower(trim($value)), $allowed, true)) {
                    $validator->errors()->add("variants.$i.options.$j", "'{$value}' is not a value of {$options[$j]['name']}.");
                }
            }

            $key = mb_strtolower(implode('|', array_map('trim', $combo)));
            if (isset($seenKeys[$key])) {
                $validator->errors()->add("variants.$i.options", 'Two variants have the same combination of options.');
            }
            $seenKeys[$key] = true;

            $sku = mb_strtolower(trim($variant['sku']));
            if (isset($seenSkus[$sku])) {
                $validator->errors()->add("variants.$i.sku", 'SKU is used twice in this product.');
            }
            $seenSkus[$sku] = true;

            if (! empty($variant['id']) && ! $existing->has((int) $variant['id'])) {
                $validator->errors()->add("variants.$i.id", 'Unknown variant for this product.');
            }

            $taken = EcommerceProductVariant::query()
                ->where('ecommerce_store_id', $store->id)
                ->where('sku', trim($variant['sku']))
                ->when(! empty($variant['id']), fn ($q) => $q->where('id', '!=', (int) $variant['id']))
                ->exists();
            if ($taken) {
                $validator->errors()->add("variants.$i.sku", 'This SKU is already used by another product of yours.');
            }

            if (! empty($variant['id']) && $existing->has((int) $variant['id'])) {
                $reserved = (int) $existing[(int) $variant['id']]->reserved_qty;
                if ((int) $variant['stock_qty'] < $reserved) {
                    $validator->errors()->add("variants.$i.stock_qty", "{$reserved} unit(s) are held by open orders; stock cannot go below that.");
                }
            }

            if (isset($variant['compare_at_price']) && $variant['compare_at_price'] !== '' && (float) $variant['compare_at_price'] < (float) $variant['price']) {
                $validator->errors()->add("variants.$i.compare_at_price", 'Compare-at price must not be lower than the price.');
            }
        }

        if (($input['status'] ?? null) === EcommerceProduct::STATUS_ACTIVE) {
            $anyActive = collect($variants)->contains(fn ($v) => (bool) ($v['is_active'] ?? true));
            if (! $anyActive) {
                $validator->errors()->add('status', 'Enable at least one variant before publishing.');
            }
        }
    }

    /**
     * @param  array<int, array{name: string, values: array<int, string>}>  $options
     * @return array<int, array<string, int>> per option index: lowercase value => option value id
     */
    private function syncOptions(EcommerceProduct $product, array $options): array
    {
        $existing = $product->options()->with('values')->get();
        $keep = [];
        $map = [];

        foreach ($options as $i => $payload) {
            $name = trim($payload['name']);
            $option = $existing->first(fn ($o) => mb_strtolower($o->name) === mb_strtolower($name));
            if ($option) {
                $option->update(['name' => $name, 'sort_order' => $i]);
            } else {
                $option = EcommerceProductOption::create([
                    'ecommerce_product_id' => $product->id,
                    'name' => $name,
                    'sort_order' => $i,
                ]);
            }
            $keep[] = $option->id;

            $existingValues = $option->exists ? $option->values()->get() : collect();
            $keepValues = [];
            $map[$i] = [];
            foreach (array_values($payload['values']) as $j => $raw) {
                $value = trim($raw);
                $row = $existingValues->first(fn ($v) => mb_strtolower($v->value) === mb_strtolower($value));
                if ($row) {
                    $row->update(['value' => $value, 'sort_order' => $j]);
                } else {
                    $row = $option->values()->create(['value' => $value, 'sort_order' => $j]);
                }
                $keepValues[] = $row->id;
                $map[$i][mb_strtolower($value)] = $row->id;
            }
            $option->values()->whereNotIn('id', $keepValues)->delete();
        }

        $product->options()->whereNotIn('id', $keep ?: [0])->delete();

        return $map;
    }

    /**
     * @param  array<int, array<string, mixed>>  $variants
     * @param  array<int, array<string, int>>  $valueIds
     */
    private function syncVariants(EcommerceProduct $product, array $variants, array $valueIds): void
    {
        $existing = $product->variants()->get()->keyBy('id');
        $keep = [];

        foreach ($variants as $i => $payload) {
            $ids = [];
            foreach (array_values($payload['options'] ?? []) as $j => $value) {
                $ids[] = $valueIds[$j][mb_strtolower(trim($value))];
            }
            sort($ids);
            $key = implode('-', $ids);

            $variant = ! empty($payload['id']) ? $existing->get((int) $payload['id']) : null;
            // Same combination as before but no id sent: treat as the same SKU, keep its history.
            $variant ??= $existing->first(fn ($v) => ! in_array($v->id, $keep, true) && $v->options_key === $key);

            $attributes = [
                'ecommerce_product_id' => $product->id,
                'ecommerce_store_id' => $product->ecommerce_store_id,
                'sku' => trim($payload['sku']),
                'options_key' => $key,
                'price' => $payload['price'],
                'compare_at_price' => ($payload['compare_at_price'] ?? '') === '' ? null : $payload['compare_at_price'],
                'stock_qty' => $payload['stock_qty'],
                'weight_grams' => $payload['weight_grams'] ?? null,
                'is_active' => (bool) ($payload['is_active'] ?? true),
                'sort_order' => $i,
            ];

            if ($variant) {
                $variant->update($attributes);
            } else {
                $variant = EcommerceProductVariant::create($attributes);
            }

            $variant->optionValues()->sync($ids);
            $keep[] = $variant->id;
        }

        foreach ($existing as $variant) {
            if (! in_array($variant->id, $keep, true)) {
                $this->trashVariant($variant);
            }
        }
    }

    /** Soft-delete, renaming the unique SKU so the seller can reuse it. */
    private function trashVariant(EcommerceProductVariant $variant): void
    {
        $variant->sku = Str::limit($variant->sku, 80, '').'~del'.$variant->id;
        $variant->is_active = false;
        $variant->save();
        $variant->delete();
    }

    /** @param  array<int, array{name: string, value: string}>  $specs */
    private function syncSpecs(EcommerceProduct $product, array $specs): void
    {
        $product->productAttributes()->delete();
        foreach ($specs as $i => $spec) {
            $product->productAttributes()->create([
                'attribute_name' => trim($spec['name']),
                'attribute_value' => trim($spec['value']),
                'sort_order' => $i,
            ]);
        }
    }
}
