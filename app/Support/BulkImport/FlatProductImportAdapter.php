<?php

namespace App\Support\BulkImport;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/**
 * Shared importer for modules whose product is one flat row per SKU inside a branch (Grocery, Pharmacy): products
 * matched by SKU (case-insensitive, this branch only), categories named in the file and created in the branch when
 * missing, blank cell = keep, `none` clears optional fields. A module supplies its models, its columns, and any
 * extra fields; everything else is here once.
 */
abstract class FlatProductImportAdapter implements ImportAdapter
{
    use UsesPictureArchive;

    /** @var array<string, int> lower(sku) => product id */
    private array $skus;

    /** @var array<string, int> lower(category name) => category id */
    private array $categories;

    private int $categoriesCreated = 0;

    /** @var list<array{id: int, url: string|null, key: string}> */
    private array $images = [];

    /** @return class-string<Model> */
    abstract protected function productModel(): string;

    /** @return class-string<Model> */
    abstract protected function categoryModel(): string;

    /** e.g. grocery_store_id */
    abstract protected function storeColumn(): string;

    /** e.g. grocery_category_id */
    abstract protected function categoryColumn(): string;

    /** @return list<string> */
    abstract protected function units(): array;

    abstract public function imageDirectory(): string;

    public function __construct(protected readonly Model $store)
    {
        $this->skus = $this->productModel()::query()->where($this->storeColumn(), $store->id)
            ->get(['id', 'sku'])->mapWithKeys(fn ($p) => [mb_strtolower(trim((string) $p->sku)) => $p->id])->all();
        $this->categories = $this->categoryModel()::query()->where($this->storeColumn(), $store->id)
            ->get(['id', 'name'])->mapWithKeys(fn ($c) => [mb_strtolower(trim($c->name)) => $c->id])->all();
    }

    /** Rules for the module's own extra fields; $req is `required` when creating, `sometimes` when updating. */
    protected function extraRules(string $req): array
    {
        return [];
    }

    /** @return list<string> */
    protected function boolColumns(): array
    {
        return ['is_returnable', 'is_available', 'active'];
    }

    /** @return list<string> columns where `none` empties the value */
    protected function clearableColumns(): array
    {
        return ['description', 'discount_price', 'image_url'];
    }

    /** Values a new product gets when the file leaves them blank. */
    protected function newDefaults(): array
    {
        return ['is_returnable' => false, 'is_available' => true, 'active' => true, 'sort_order' => 0];
    }

    public function exampleRows(): array
    {
        return [array_column($this->columns(), 'example')];
    }

    public function reference(): array
    {
        return [
            'Your categories' => $this->categoryModel()::query()->where($this->storeColumn(), $this->store->id)->orderBy('name')->pluck('name')->all(),
            'Units' => $this->units(),
        ];
    }

    public function group(array $lines): array
    {
        $units = [];
        $firstLine = [];
        foreach ($lines as [$lineNo, $row]) {
            $key = trim($row['sku'] ?? '');
            $unit = ['key' => $key, 'lines' => [$lineNo], 'rows' => [$row]];

            if ($key === '') {
                $unit['error'] = 'sku is empty.';
            } else {
                $lower = mb_strtolower($key);
                if (isset($firstLine[$lower])) {
                    $unit['error'] = "Duplicate SKU: also on line {$firstLine[$lower]}. Each SKU may appear once per file.";
                } else {
                    $firstLine[$lower] = $lineNo;
                }
            }
            $units[] = $unit;
        }

        return $units;
    }

    public function apply(array $unit, string $mode): array
    {
        $row = $unit['rows'][0];
        $lower = mb_strtolower($unit['key']);
        $existingId = $this->skus[$lower] ?? null;

        if ($existingId && $mode === 'create_only') {
            return ['action' => 'skipped', 'message' => 'Already exists (create-only mode).'];
        }
        if (! $existingId && $mode === 'update_only') {
            return ['action' => 'skipped', 'message' => 'No product with this SKU (update-only mode).'];
        }

        $product = $existingId ? $this->productModel()::query()->where($this->storeColumn(), $this->store->id)->findOrFail($existingId) : null;
        [$input, $clear] = $this->cells($row);
        $this->validate($input, $clear, $product);

        $categoryName = $input['category'] ?? null;
        $imageUrl = $input['image_url'] ?? null;
        $clearImage = in_array('image_url', $clear, true);
        // A link wins; otherwise a picture from the ZIP (found by image_file, or named like the SKU).
        $files = ($imageUrl === null && ! $clearImage) ? $this->archiveFiles((string) ($input['image_file'] ?? ''), [$unit['key']]) : [];
        $imageRequested = $imageUrl !== null || $clearImage || $files !== [];
        unset($input['category'], $input['image_url'], $input['image_file']);
        $clear = array_values(array_diff($clear, ['image_url']));

        $values = $input;
        foreach ($clear as $field) {
            $values[$field] = null;
        }

        if ($product) {
            if ($categoryName !== null) {
                $values[$this->categoryColumn()] = $this->categoryId($categoryName);
            }
            $product->fill($values);
            if (! $product->isDirty() && ! $imageRequested) {
                return ['action' => 'unchanged'];
            }
            $changes = [];
            foreach ($product->getDirty() as $field => $to) {
                $changes[$field] = ['from' => $product->getOriginal($field), 'to' => $to];
            }
            if ($imageRequested) {
                $changes['image'] = ['from' => $product->image ? 'current image' : 'none', 'to' => $imageUrl ?? ($files ? 'picture from ZIP: '.$files[0] : 'removed')];
                $this->queueImages($product->id, $imageUrl, $files, $unit['key']);
            }
            $product->save();

            return ['action' => 'updated', 'changes' => $changes];
        }

        $created = $this->productModel()::create($values + [
            $this->storeColumn() => $this->store->id,
            'sku' => $unit['key'],
            $this->categoryColumn() => $this->categoryId($categoryName),
        ] + $this->newDefaults());
        $this->skus[$lower] = $created->id;
        if ($imageUrl !== null || $files !== []) {
            $this->queueImages($created->id, $imageUrl, $files, $unit['key']);
        }

        return ['action' => 'created'];
    }

    /** @param list<string> $files */
    private function queueImages(int $id, ?string $url, array $files, string $key): void
    {
        foreach ($files ?: [null] as $file) {
            $this->images[] = ['id' => $id, 'url' => $file === null ? $url : null, 'key' => $key] + ($file === null ? [] : ['file' => $file]);
        }
    }

    public function pendingImages(): array
    {
        $images = $this->images;
        $this->images = [];

        return $images;
    }

    public function imageExtensions(): array
    {
        return ['jpg', 'png', 'webp', 'gif'];
    }

    public function setImage(int $id, ?string $filename, array $entry = []): ?string
    {
        $product = $this->productModel()::query()->where($this->storeColumn(), $this->store->id)->find($id);
        if (! $product) {
            return null;
        }
        $old = $product->image;
        $product->image = $filename;
        $product->save();

        return $old;
    }

    public function extraSummary(): array
    {
        return ['categories_created' => $this->categoriesCreated];
    }

    public function export(): array
    {
        $columns = array_column($this->columns(), 'name');
        $bools = $this->boolColumns();
        $names = $this->categoryModel()::query()->where($this->storeColumn(), $this->store->id)->pluck('name', 'id')->all();
        $categoryColumn = $this->categoryColumn();

        $rows = (function () use ($columns, $bools, $names, $categoryColumn) {
            foreach ($this->productModel()::query()->where($this->storeColumn(), $this->store->id)->orderBy('id')->lazyById(500) as $p) {
                yield array_map(fn ($c) => match (true) {
                    $c === 'category' => $names[$p->{$categoryColumn}] ?? '',
                    in_array($c, ['image_url', 'image_file'], true) => '', // these only ever mean "use this picture"; blank keeps the current one
                    in_array($c, $bools, true) => $p->{$c} ? 'yes' : 'no',
                    default => $p->{$c},
                }, $columns);
            }
        })();

        return [$columns, $rows];
    }

    /**
     * Cells to typed input: blank cells are left out (keep), `none` marks a clear, yes/no become booleans.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function cells(array $row): array
    {
        $input = [];
        $clear = [];
        foreach (array_column($this->columns(), 'name') as $name) {
            if ($name === 'sku') {
                continue;
            }
            $v = trim($row[$name] ?? '');
            if ($v === '') {
                continue;
            }
            if (strtolower($v) === 'none') {
                if (in_array($name, $this->clearableColumns(), true)) {
                    $clear[] = $name;
                    continue;
                }
                if (in_array($name, ['name', 'category'], true)) {
                    throw new ImportRowException(["$name cannot be cleared; type the new value or leave it blank to keep it."]);
                }
            }
            if (in_array($name, $this->boolColumns(), true)) {
                $v = match (strtolower($v)) {
                    'yes', 'y', 'true', '1' => true,
                    'no', 'n', 'false', '0' => false,
                    default => $v,
                };
            } elseif ($name === 'unit_of_measure') {
                $v = strtolower($v);
            } elseif (in_array($name, ['stock_qty', 'sort_order'], true) && is_numeric($v) && (float) $v == floor((float) $v)) {
                $v = (int) $v;
            }
            $input[$name] = $v;
        }

        return [$input, $clear];
    }

    private function validate(array $input, array $clear, ?Model $existing): void
    {
        $req = $existing === null ? 'required' : 'sometimes';

        $rules = [
            'name' => "$req|string|max:255",
            'category' => "$req|string|max:255",
            'description' => 'sometimes|string|max:20000',
            'unit_of_measure' => "$req|in:".implode(',', $this->units()),
            'unit_value' => "$req|numeric|gt:0|max:99999999",
            'price' => "$req|numeric|min:0|max:99999999",
            'discount_price' => 'sometimes|numeric|min:0|max:99999999',
            'stock_qty' => "$req|integer|min:0|max:10000000",
            'sort_order' => 'sometimes|integer|min:0|max:1000000',
            'image_url' => 'sometimes|url:http,https|max:2000',
            'image_file' => 'sometimes|string|max:1000',
        ];
        foreach ($this->boolColumns() as $bool) {
            $rules[$bool] = 'sometimes|boolean';
        }

        // Messages name the column as it appears in the file (unit_of_measure, not "unit of measure").
        $names = array_column($this->columns(), 'name');
        $validator = Validator::make($input, $rules + $this->extraRules($req), [], array_combine($names, $names));

        $validator->after(function ($v) use ($input, $clear, $existing) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $price = (float) ($input['price'] ?? $existing?->price ?? 0);
            $discount = in_array('discount_price', $clear, true) ? null : ($input['discount_price'] ?? $existing?->discount_price);
            if ($discount !== null && (float) $discount >= $price) {
                $v->errors()->add('discount_price', 'discount_price must be lower than price.');
            }
        });

        if ($validator->fails()) {
            throw new ImportRowException($validator->errors()->all());
        }
    }

    /** Find the branch's category by name, creating it when missing. Only called once the product is known to be valid. */
    private function categoryId(?string $name): int
    {
        $name = trim((string) $name);
        $lower = mb_strtolower($name);
        if (! isset($this->categories[$lower])) {
            $this->categories[$lower] = $this->categoryModel()::create([
                $this->storeColumn() => $this->store->id,
                'name' => $name,
                'active' => true,
                'sort_order' => 0,
            ])->id;
            $this->categoriesCreated++;
        }

        return $this->categories[$lower];
    }
}
