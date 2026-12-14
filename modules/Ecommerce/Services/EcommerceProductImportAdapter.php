<?php

namespace Modules\Ecommerce\Services;

use App\Support\BulkImport\ImportAdapter;
use App\Support\BulkImport\ImportRowException;
use App\Support\BulkImport\UsesPictureArchive;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\EcommerceBrand;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceStore;

/**
 * @group Ecommerce-Service-ProductImport
 *
 * Bulk create/update of one seller's products from a file, one row per VARIANT. Rows that belong to one product share a
 * `product_ref` (a label that only matters inside the file); a simple product is one row. SKUs are unique per seller, so
 * they also tell an existing product from a new one: rows whose SKUs already exist update that product, unknown SKUs on
 * such a product add variants to it, and a group with no known SKU creates a product.
 *
 * Every product goes through EcommerceProductService, so the rules are exactly the product form's. That service replaces
 * a product's options, variants and specs as a whole, so an update starts from the product as it is now and applies only
 * the cells the file fills: a blank cell keeps the value, `none` clears an optional one, variants the file does not
 * mention are kept (use variant_active = no to hide one), and new option values are added to the product's options.
 * Product-level columns are read from the first row that fills them; other rows may repeat the same value but not differ.
 *
 * Pictures: image_urls (links separated by |) are only used for a product that has no pictures yet, so uploading the same
 * file again never piles up duplicates; after that, pictures are managed in the product editor.
 */
class EcommerceProductImportAdapter implements ImportAdapter
{
    use UsesPictureArchive;

    private const SLOTS = 3;

    private const MAX_PICTURES = 8;

    private const PRODUCT_COLUMNS = ['name', 'category', 'brand', 'description', 'status', 'specs', 'image_urls', 'image_file', 'weight_grams', 'length_cm', 'width_cm', 'height_cm', 'is_returnable', 'sort_order'];

    /** @var array<string, array{variant: int, product: int}> lower(sku) => ids */
    private array $skus = [];

    /** @var array<string, int> normalised category path => id */
    private array $categoryPaths = [];

    /** @var array<string, list<int>> lower(category name) => ids */
    private array $categoryNames = [];

    /** @var array<int, string> id => path label */
    private array $categoryLabels = [];

    /** @var array<string, int> lower(brand name) => id */
    private array $brands = [];

    /** @var array<int, string> id => brand name */
    private array $brandNames = [];

    /** @var list<array{id: int, url: string|null, key: string, index?: int}> */
    private array $images = [];

    public function __construct(private readonly EcommerceStore $store, private readonly EcommerceProductService $service)
    {
        foreach (EcommerceProductVariant::query()->where('ecommerce_store_id', $store->id)->get(['id', 'sku', 'ecommerce_product_id']) as $v) {
            $this->skus[mb_strtolower(trim($v->sku))] = ['variant' => $v->id, 'product' => $v->ecommerce_product_id];
        }
        foreach ($service->categoryOptions() as $c) {
            $this->categoryLabels[$c['id']] = $c['label'];
            $this->categoryPaths[$this->path($c['label'])] = $c['id'];
            $this->categoryNames[mb_strtolower(trim($c['name']))][] = $c['id'];
        }
        foreach (EcommerceBrand::query()->get(['id', 'name']) as $b) {
            $this->brands[mb_strtolower(trim($b->name))] = $b->id;
            $this->brandNames[$b->id] = $b->name;
        }
    }

    public function columns(): array
    {
        $yn = ['yes', 'no'];

        return [
            ['name' => 'sku', 'required' => true, 'type' => 'text', 'description' => 'Your unique code for this variant (one row per variant). An existing SKU updates that variant. A new SKU adds a variant when it shares a product_ref with a row whose SKU already exists; otherwise it starts a new product.', 'example' => 'TEE-RED-S'],
            ['name' => 'product_ref', 'required' => false, 'type' => 'text', 'description' => 'Rows with the same product_ref are variants of one product. Leave blank for a simple product (one row). The label only matters inside this file.', 'example' => 'tee'],
            ['name' => 'name', 'required' => false, 'type' => 'text', 'description' => 'Product name. Fill it on the product\'s first row. Required for a new product.', 'example' => 'Cotton T-shirt'],
            ['name' => 'category', 'required' => false, 'type' => 'text', 'description' => 'Category path such as "Men > Shirts", or just the name when it is unique, or the category id. See the Reference sheet. Required for a new product.', 'example' => 'Men > Shirts'],
            ['name' => 'brand', 'required' => false, 'type' => 'text', 'description' => 'Brand name exactly as in the Reference sheet. Type none to remove it.', 'example' => 'Acme'],
            ['name' => 'description', 'required' => false, 'type' => 'text', 'description' => 'Product description. Type none to clear it.', 'example' => 'Soft everyday tee'],
            ['name' => 'status', 'required' => false, 'type' => 'list', 'allowed' => EcommerceProduct::STATUSES, 'description' => 'draft (not visible), active (for sale) or hidden. New products default to draft, so check them before publishing; active needs at least one active variant.', 'example' => 'draft'],
            ['name' => 'specs', 'required' => false, 'type' => 'text', 'description' => 'Specifications as Name=Value pairs separated by |, for example Material=Cotton | Fit=Regular. Replaces the existing list. Type none to clear it.', 'example' => 'Material=Cotton | Fit=Regular'],
            ['name' => 'image_urls', 'required' => false, 'type' => 'links', 'description' => 'Up to '.self::MAX_PICTURES.' picture links (JPG, PNG or WebP, 2 MB each) separated by |, downloaded when you import. Only used for a product that has no pictures yet; the first becomes the cover.', 'example' => ''],
            ['name' => 'image_file', 'required' => false, 'type' => 'text', 'description' => 'Picture file names inside the ZIP of pictures uploaded with this file, separated by | (for example tee-front.jpg | tee-back.jpg). Leave blank to use pictures named after a variant SKU: TEE-S-RED.jpg, then TEE-S-RED_2.jpg, TEE-S-RED_3.jpg. Same rule as image_urls: only for a product with no pictures yet.', 'example' => ''],
            ['name' => 'weight_grams', 'required' => false, 'type' => 'whole number', 'description' => 'Packed weight in grams. Type none to clear it.', 'example' => 200],
            ['name' => 'length_cm', 'required' => false, 'type' => 'number', 'description' => 'Packed length in cm. Type none to clear it.', 'example' => 30],
            ['name' => 'width_cm', 'required' => false, 'type' => 'number', 'description' => 'Packed width in cm. Type none to clear it.', 'example' => 25],
            ['name' => 'height_cm', 'required' => false, 'type' => 'number', 'description' => 'Packed height in cm. Type none to clear it.', 'example' => 3],
            ['name' => 'is_returnable', 'required' => false, 'type' => 'yes/no', 'allowed' => $yn, 'description' => 'Can customers return it? Blank follows the category setting. Type none to go back to that.', 'example' => 'yes'],
            ['name' => 'sort_order', 'required' => false, 'type' => 'whole number', 'description' => 'Position in listings, lowest first. Default 0.', 'example' => 0],
            ['name' => 'option_1_name', 'required' => false, 'type' => 'text', 'description' => 'Variant rows. Name of the first choice (Size, Color...), the same on every row of the product. Up to '.self::SLOTS.' options.', 'example' => 'Size'],
            ['name' => 'option_1_value', 'required' => false, 'type' => 'text', 'description' => 'This variant\'s value for option 1.', 'example' => 'S'],
            ['name' => 'option_2_name', 'required' => false, 'type' => 'text', 'description' => 'Name of the second choice.', 'example' => 'Color'],
            ['name' => 'option_2_value', 'required' => false, 'type' => 'text', 'description' => 'This variant\'s value for option 2.', 'example' => 'Red'],
            ['name' => 'option_3_name', 'required' => false, 'type' => 'text', 'description' => 'Name of the third choice.', 'example' => ''],
            ['name' => 'option_3_value', 'required' => false, 'type' => 'text', 'description' => 'This variant\'s value for option 3.', 'example' => ''],
            ['name' => 'price', 'required' => false, 'type' => 'number', 'description' => 'Selling price of this variant. Required for a new variant.', 'example' => 499],
            ['name' => 'compare_at_price', 'required' => false, 'type' => 'number', 'description' => 'Struck-through "was" price, not lower than price. Type none to remove it.', 'example' => 599],
            ['name' => 'stock_qty', 'required' => false, 'type' => 'whole number', 'description' => 'Units in stock (never below what open orders hold). Required for a new variant.', 'example' => 25],
            ['name' => 'variant_weight_grams', 'required' => false, 'type' => 'whole number', 'description' => 'Weight of this variant if different from the product. Type none to clear it.', 'example' => ''],
            ['name' => 'variant_active', 'required' => false, 'type' => 'yes/no', 'allowed' => $yn, 'description' => 'Can this variant be bought? New variants default to yes.', 'example' => 'yes'],
        ];
    }

    public function exampleRows(): array
    {
        $rows = [
            ['sku' => 'TEE-RED-S', 'product_ref' => 'tee', 'name' => 'Cotton T-shirt', 'category' => 'Men > Shirts', 'brand' => 'Acme', 'description' => 'Soft everyday tee', 'status' => 'draft', 'specs' => 'Material=Cotton | Fit=Regular', 'weight_grams' => 200, 'option_1_name' => 'Size', 'option_1_value' => 'S', 'option_2_name' => 'Color', 'option_2_value' => 'Red', 'price' => 499, 'compare_at_price' => 599, 'stock_qty' => 25, 'variant_active' => 'yes'],
            ['sku' => 'TEE-RED-M', 'product_ref' => 'tee', 'option_1_name' => 'Size', 'option_1_value' => 'M', 'option_2_name' => 'Color', 'option_2_value' => 'Red', 'price' => 499, 'stock_qty' => 30],
            ['sku' => 'MUG-001', 'name' => 'Ceramic mug', 'category' => 'Men > Shirts', 'status' => 'draft', 'price' => 199, 'stock_qty' => 100],
        ];
        $names = array_column($this->columns(), 'name');

        return array_map(fn ($r) => array_map(fn ($n) => $r[$n] ?? '', $names), $rows);
    }

    public function reference(): array
    {
        return [
            'Categories (use these paths)' => array_values($this->categoryLabels),
            'Brands' => array_values($this->brandNames),
            'Status' => EcommerceProduct::STATUSES,
        ];
    }

    public function group(array $lines): array
    {
        $units = [];
        $seen = [];
        foreach ($lines as [$lineNo, $row]) {
            $sku = trim($row['sku'] ?? '');
            if ($sku === '') {
                $units[] = ['key' => trim($row['product_ref'] ?? ''), 'lines' => [$lineNo], 'rows' => [$row], 'error' => 'sku is empty.'];
                continue;
            }
            $ref = trim($row['product_ref'] ?? '');
            $groupKey = $ref !== '' ? 'ref:'.mb_strtolower($ref) : 'row:'.$lineNo;
            $units[$groupKey] ??= ['key' => $ref !== '' ? $ref : $sku, 'lines' => [], 'rows' => []];

            $lower = mb_strtolower($sku);
            if (isset($seen[$lower])) {
                $units[$groupKey]['error'] ??= "Line $lineNo: SKU \"$sku\" already appears on line {$seen[$lower]}; each SKU may appear once per file.";
            } else {
                $seen[$lower] = $lineNo;
            }
            $units[$groupKey]['lines'][] = $lineNo;
            $units[$groupKey]['rows'][] = ['_line' => $lineNo] + $row;
        }

        return array_values($units);
    }

    public function apply(array $unit, string $mode): array
    {
        $rows = $unit['rows'];
        $errors = [];

        // Which existing product, if any, do these SKUs belong to?
        $productIds = [];
        foreach ($rows as $row) {
            $hit = $this->skus[mb_strtolower(trim($row['sku']))] ?? null;
            if ($hit) {
                $productIds[$hit['product']] = true;
            }
        }
        if (count($productIds) > 1) {
            throw new ImportRowException(['These SKUs belong to different existing products, so they cannot be rows of one product: put each product\'s variants in its own product_ref.']);
        }
        $existing = $productIds ? $this->service->load(EcommerceProduct::query()->where('ecommerce_store_id', $this->store->id)->findOrFail(array_key_first($productIds))) : null;

        if ($existing && $mode === 'create_only') {
            return ['action' => 'skipped', 'message' => 'Already exists (create-only mode).'];
        }
        if (! $existing && $mode === 'update_only') {
            return ['action' => 'skipped', 'message' => 'No product with these SKUs (update-only mode).'];
        }

        $base = $existing ? $this->payloadOf($existing) : null;
        $variantLines = [];
        $pictures = [];
        $payload = $this->build($rows, $base, $existing, $errors, $variantLines, $pictures);
        if ($errors) {
            throw new ImportRowException($errors);
        }

        // Pictures: links first, otherwise whatever the ZIP holds for this product's SKUs.
        $pictures = array_map(fn ($p) => is_string($p) ? ['url' => $p] : $p, $pictures);
        if ($pictures === []) {
            $pictures = array_map(fn ($f) => ['file' => $f], $this->zipPictures($rows));
        }

        $hasPictures = $existing && $existing->images->isNotEmpty();
        $wantPictures = $pictures !== [] && ! $hasPictures;
        $ignoredNote = 'Pictures ignored: this product already has pictures (change them in the product editor).';

        if ($existing && $this->signature($payload) === $this->signature($base)) {
            if (! $wantPictures) {
                return $pictures && $hasPictures ? ['action' => 'unchanged', 'message' => $ignoredNote] : ['action' => 'unchanged'];
            }
            // Nothing else changes, but the product still needs its pictures.
            $this->queuePictures($existing->id, $pictures, $unit['key']);

            return ['action' => 'updated', 'changes' => ['images' => ['from' => 'none', 'to' => count($pictures).' picture(s)']]];
        }

        try {
            $data = $this->service->validate($payload, $this->store, $existing);
        } catch (ValidationException $e) {
            throw new ImportRowException($this->friendly($e, $variantLines));
        }

        $product = $this->service->save($this->store, $data, $existing);
        $this->skusAfterSave($product);

        $result = $existing ? ['action' => 'updated', 'changes' => $this->changes($base, $payload)] : ['action' => 'created'];

        if ($wantPictures) {
            $this->queuePictures($product->id, $pictures, $unit['key']);
            if ($existing) {
                $result['changes']['images'] = ['from' => 'none', 'to' => count($pictures).' picture(s)'];
            }
        } elseif ($pictures && $hasPictures) {
            $result['message'] = $ignoredNote;
        }

        return $result;
    }

    /** @param list<string> $urls */
    private function queuePictures(int $productId, array $pictures, string $key): void
    {
        foreach ($pictures as $i => $picture) {
            $this->images[] = ['id' => $productId, 'url' => $picture['url'] ?? null, 'key' => $key, 'index' => $i] + (isset($picture['file']) ? ['file' => $picture['file']] : []);
        }
    }

    /**
     * Pictures from the ZIP for one product: the ones image_file names, or else those named after its SKUs
     * (SKU, SKU_2, SKU_3...). A name that is itself another SKU of this seller is left for that SKU.
     *
     * @return list<string>
     */
    private function zipPictures(array $rows): array
    {
        $explicit = '';
        foreach ($rows as $row) {
            if (trim($row['image_file'] ?? '') !== '') {
                $explicit = $row['image_file'];
                break;
            }
        }
        if ($explicit !== '') {
            return $this->archiveFiles($explicit, [], self::MAX_PICTURES);
        }
        if (! $this->archive) {
            return [];
        }

        $files = [];
        foreach ($rows as $row) {
            $sku = trim($row['sku']);
            for ($n = 1; $n <= self::MAX_PICTURES && count($files) < self::MAX_PICTURES; $n++) {
                $name = $n === 1 ? $sku : $sku.'_'.$n;
                if (($n > 1 && isset($this->skus[mb_strtolower($name)])) || ! $this->archive->has($name)) {
                    break;
                }
                $files[] = $this->archive->find($name);
            }
        }

        return array_values(array_unique($files));
    }

    public function extraSummary(): array
    {
        return [];
    }

    public function pendingImages(): array
    {
        $images = $this->images;
        $this->images = [];

        return $images;
    }

    public function imageDirectory(): string
    {
        return 'uploads/ecommerce/products';
    }

    public function imageExtensions(): array
    {
        return ['jpg', 'png', 'webp'];
    }

    public function setImage(int $id, ?string $filename, array $entry = []): ?string
    {
        $product = EcommerceProduct::query()->where('ecommerce_store_id', $this->store->id)->find($id);
        if (! $product || $filename === null) {
            return null;
        }
        $product->images()->create([
            'ecommerce_product_variant_id' => null,
            'path' => $filename,
            'sort_order' => ((int) ($entry['index'] ?? 0)) + 1,
        ]);
        if (! $product->image) {
            $product->update(['image' => $filename]);
        }

        return null;
    }

    public function export(): array
    {
        $names = array_column($this->columns(), 'name');
        $yn = fn ($v) => $v === null ? '' : ($v ? 'yes' : 'no');

        $rows = (function () use ($names, $yn) {
            $query = EcommerceProduct::query()->where('ecommerce_store_id', $this->store->id)->orderBy('id');
            foreach ($query->lazyById(100) as $product) {
                $p = $this->service->present($this->service->load($product));
                $specs = implode(' | ', array_map(fn ($s) => $s['name'].'='.$s['value'], $p['specs']));
                foreach ($p['variants'] as $i => $v) {
                    $cells = [
                        'sku' => $v['sku'], 'product_ref' => 'P'.$p['id'],
                        'price' => $v['price'], 'compare_at_price' => $v['compare_at_price'], 'stock_qty' => $v['stock_qty'],
                        'variant_weight_grams' => $v['weight_grams'], 'variant_active' => $yn($v['is_active']),
                    ];
                    foreach ($p['options'] as $k => $option) {
                        $cells['option_'.($k + 1).'_name'] = $option['name'];
                        $cells['option_'.($k + 1).'_value'] = $v['options'][$k] ?? '';
                    }
                    if ($i === 0) {
                        $cells += [
                            'name' => $p['name'], 'category' => $this->categoryLabels[$p['category_id']] ?? '', 'brand' => $p['brand'],
                            'description' => $p['description'], 'status' => $p['status'], 'specs' => $specs,
                            'weight_grams' => $p['weight_grams'], 'length_cm' => $p['length_cm'], 'width_cm' => $p['width_cm'],
                            'height_cm' => $p['height_cm'], 'is_returnable' => $yn($p['is_returnable']), 'sort_order' => $p['sort_order'],
                        ];
                    }
                    yield array_map(fn ($n) => $cells[$n] ?? '', $names);
                }
            }
        })();

        return [$names, $rows];
    }

    // ------------------------------------------------------------------ building the payload

    /**
     * The product as the service wants it: the existing one (when updating) with the file's cells laid over it.
     *
     * @param  list<array<string, string>>  $rows
     * @param  array<int, string>  $variantLines  filled with payload variant index => file line, for readable errors
     * @param  list<string>  $pictures  filled with the picture links to fetch
     * @return array<string, mixed>
     */
    private function build(array $rows, ?array $base, ?EcommerceProduct $existing, array &$errors, array &$variantLines, array &$pictures): array
    {
        $p = $base ?? [
            'category_id' => null, 'brand_id' => null, 'name' => null, 'description' => null, 'status' => EcommerceProduct::STATUS_DRAFT,
            'weight_grams' => null, 'length_cm' => null, 'width_cm' => null, 'height_cm' => null, 'is_returnable' => null,
            'sort_order' => 0, 'specs' => [], 'options' => [], 'variants' => [],
        ];

        // Product-level columns: first filled cell wins, a later row may not disagree.
        $cells = [];
        $at = [];
        foreach (self::PRODUCT_COLUMNS as $col) {
            foreach ($rows as $row) {
                $v = trim($row[$col] ?? '');
                if ($v === '') {
                    continue;
                }
                if (! isset($cells[$col])) {
                    $cells[$col] = $v;
                    $at[$col] = $row['_line'];
                } elseif (mb_strtolower($cells[$col]) !== mb_strtolower($v)) {
                    $errors[] = "Line {$row['_line']}: $col differs from line {$at[$col]}. Product-level columns are filled once per product.";
                }
            }
        }

        foreach ($cells as $col => $v) {
            $none = strtolower($v) === 'none';
            switch ($col) {
                case 'name':
                    if ($none) {
                        $errors[] = 'name cannot be cleared.';
                    } else {
                        $p['name'] = $v;
                    }
                    break;
                case 'category':
                    if ($none) {
                        $errors[] = 'category cannot be cleared.';
                    } elseif (($id = $this->categoryId($v, $errors)) !== null) {
                        $p['category_id'] = $id;
                    }
                    break;
                case 'brand':
                    if ($none) {
                        $p['brand_id'] = null;
                    } elseif (isset($this->brands[mb_strtolower($v)])) {
                        $p['brand_id'] = $this->brands[mb_strtolower($v)];
                    } else {
                        $errors[] = "Unknown brand \"$v\". Use a brand name from the Reference sheet.";
                    }
                    break;
                case 'description':
                    $p['description'] = $none ? null : $v;
                    break;
                case 'status':
                    if (in_array(strtolower($v), EcommerceProduct::STATUSES, true)) {
                        $p['status'] = strtolower($v);
                    } else {
                        $errors[] = 'status must be draft, active or hidden.';
                    }
                    break;
                case 'specs':
                    $p['specs'] = $none ? [] : $this->specs($v, $errors);
                    break;
                case 'image_urls':
                    if ($none) {
                        $errors[] = 'image_urls cannot be cleared here; change pictures in the product editor.';
                    } else {
                        $pictures = $this->pictureLinks($v, $errors);
                    }
                    break;
                case 'weight_grams':
                case 'length_cm':
                case 'width_cm':
                case 'height_cm':
                    $p[$col] = $none ? null : $this->whole($v, $col === 'weight_grams');
                    break;
                case 'is_returnable':
                    if ($none) {
                        $p['is_returnable'] = null;
                    } elseif (($b = $this->bool($v)) === null) {
                        $errors[] = 'is_returnable must be yes or no.';
                    } else {
                        $p['is_returnable'] = $b;
                    }
                    break;
                case 'sort_order':
                    $p['sort_order'] = $this->whole($v, true);
                    break;
            }
        }

        if (! $existing) {
            foreach (['name' => 'name', 'category_id' => 'category'] as $key => $label) {
                if ($p[$key] === null || $p[$key] === '') {
                    $errors[] = "$label is required for a new product (fill it on its first row).";
                }
            }
        }

        // Options named in the file.
        $errorsBeforeOptions = count($errors);
        $fileOptions = [];
        foreach ($rows as $row) {
            for ($k = 1; $k <= self::SLOTS; $k++) {
                $n = trim($row["option_{$k}_name"] ?? '');
                $val = trim($row["option_{$k}_value"] ?? '');
                if (($n === '') !== ($val === '')) {
                    $errors[] = "Line {$row['_line']}: option_{$k}_name and option_{$k}_value go together.";
                    continue;
                }
                if ($n === '') {
                    continue;
                }
                if (isset($fileOptions[$k]) && mb_strtolower($fileOptions[$k]) !== mb_strtolower($n)) {
                    $errors[] = "Line {$row['_line']}: option_{$k}_name is \"$n\" but \"{$fileOptions[$k]}\" on an earlier row.";
                } else {
                    $fileOptions[$k] ??= $n;
                }
            }
        }
        ksort($fileOptions);
        if ($fileOptions && array_keys($fileOptions) !== range(1, count($fileOptions))) {
            $errors[] = 'Fill the options in order: option 1, then 2, then 3.';
        }

        $existingOptions = $p['options'];
        if ($fileOptions) {
            if ($existing && count($existingOptions) === 0) {
                $errors[] = 'This product has no options yet; add option choices to it in the product editor first.';
            } elseif ($existing && array_map('mb_strtolower', array_column($existingOptions, 'name')) !== array_map('mb_strtolower', array_values($fileOptions))) {
                $errors[] = 'The options in the file ('.implode(', ', $fileOptions).') are not the product\'s options ('.implode(', ', array_column($existingOptions, 'name')).'); change option names in the product editor.';
            }
        }
        if (count($errors) > $errorsBeforeOptions) {
            return $p; // the variants cannot be read sensibly until the options make sense
        }

        // Variants.
        $slotCount = count($fileOptions);
        $options = $existingOptions ?: array_map(fn ($name) => ['name' => $name, 'values' => []], array_values($fileOptions));
        $indexBySku = [];
        foreach ($p['variants'] as $i => $v) {
            $indexBySku[mb_strtolower($v['sku'])] = $i;
        }

        foreach ($rows as $row) {
            $line = $row['_line'];
            $sku = trim($row['sku']);
            $combo = null;
            if ($slotCount > 0) {
                $given = [];
                for ($k = 1; $k <= $slotCount; $k++) {
                    $given[] = trim($row["option_{$k}_value"] ?? '');
                }
                if (count(array_filter($given, fn ($g) => $g !== '')) === $slotCount) {
                    $combo = $given;
                } elseif (count(array_filter($given, fn ($g) => $g !== '')) > 0) {
                    $errors[] = "Line $line: give a value for every option, or none.";
                    continue;
                }
            }

            $idx = $indexBySku[mb_strtolower($sku)] ?? null;
            $isNew = $idx === null;
            if ($isNew) {
                $idx = count($p['variants']);
                $p['variants'][$idx] = ['sku' => $sku, 'price' => null, 'compare_at_price' => null, 'stock_qty' => null, 'weight_grams' => null, 'is_active' => true, 'options' => []];
                $indexBySku[mb_strtolower($sku)] = $idx;
                if ($options && $combo === null) {
                    $errors[] = "Line $line: the new variant \"$sku\" needs a value for every option.";
                }
            }
            $variantLines[$idx] = $line;
            $v = &$p['variants'][$idx];

            foreach (['price' => 'price', 'compare_at_price' => 'compare_at_price', 'stock_qty' => 'stock_qty', 'variant_weight_grams' => 'weight_grams'] as $col => $field) {
                $cell = trim($row[$col] ?? '');
                if ($cell === '') {
                    continue;
                }
                if (strtolower($cell) === 'none') {
                    if (in_array($col, ['compare_at_price', 'variant_weight_grams'], true)) {
                        $v[$field] = null;
                    } else {
                        $errors[] = "Line $line: $col cannot be cleared.";
                    }
                    continue;
                }
                $v[$field] = $this->whole($cell, in_array($col, ['stock_qty', 'variant_weight_grams'], true));
            }
            $active = trim($row['variant_active'] ?? '');
            if ($active !== '') {
                if (($b = $this->bool($active)) === null) {
                    $errors[] = "Line $line: variant_active must be yes or no.";
                } else {
                    $v['is_active'] = $b;
                }
            }
            if ($isNew) {
                foreach (['price', 'stock_qty'] as $need) {
                    if ($v[$need] === null) {
                        $errors[] = "Line $line: $need is required for the new variant \"$sku\".";
                    }
                }
            }
            if ($combo !== null) {
                $v['options'] = $combo;
                foreach ($combo as $k => $value) {
                    $known = array_map('mb_strtolower', $options[$k]['values']);
                    if (! in_array(mb_strtolower($value), $known, true)) {
                        $options[$k]['values'][] = $value;
                    }
                }
            }
            unset($v);
        }
        $p['options'] = $options;

        return $p;
    }

    /** The product as the service's payload (what a save would send back unchanged). */
    private function payloadOf(EcommerceProduct $product): array
    {
        $d = $this->service->present($product);

        return [
            'category_id' => $d['category_id'], 'brand_id' => $d['brand_id'], 'name' => $d['name'], 'description' => $d['description'],
            'status' => $d['status'], 'weight_grams' => $d['weight_grams'], 'length_cm' => $d['length_cm'], 'width_cm' => $d['width_cm'],
            'height_cm' => $d['height_cm'], 'is_returnable' => $d['is_returnable'], 'sort_order' => $d['sort_order'],
            'specs' => $d['specs'],
            'options' => array_map(fn ($o) => ['name' => $o['name'], 'values' => $o['values']], $d['options']),
            'variants' => array_map(fn ($v) => [
                'id' => $v['id'], 'sku' => $v['sku'], 'price' => $v['price'], 'compare_at_price' => $v['compare_at_price'],
                'stock_qty' => $v['stock_qty'], 'weight_grams' => $v['weight_grams'], 'is_active' => (bool) $v['is_active'], 'options' => $v['options'],
            ], $d['variants']),
        ];
    }

    /** A comparable form of a payload: equal signatures mean saving would change nothing. */
    private function signature(array $p): string
    {
        $num = fn ($v) => $v === null || $v === '' ? null : round((float) $v, 2);
        $variants = array_map(fn ($v) => [
            mb_strtolower($v['sku']), $num($v['price']), $num($v['compare_at_price'] ?? null), (int) $v['stock_qty'],
            $num($v['weight_grams'] ?? null), (bool) ($v['is_active'] ?? true), array_map('mb_strtolower', $v['options'] ?? []),
        ], $p['variants']);
        usort($variants, fn ($a, $b) => strcmp($a[0], $b[0]));

        return json_encode([
            (int) $p['category_id'], $p['brand_id'] ? (int) $p['brand_id'] : null, $p['name'], $p['description'] ?: null, $p['status'],
            $num($p['weight_grams']), $num($p['length_cm']), $num($p['width_cm']), $num($p['height_cm']),
            $p['is_returnable'] === null ? null : (bool) $p['is_returnable'], (int) $p['sort_order'],
            array_map(fn ($s) => [$s['name'], $s['value']], $p['specs']),
            array_map(fn ($o) => [mb_strtolower($o['name']), array_map('mb_strtolower', $o['values'])], $p['options']),
            $variants,
        ]);
    }

    /** @return array<string, array{from: mixed, to: mixed}> what an update changes, for the preview */
    private function changes(array $before, array $after): array
    {
        $changes = [];
        $show = fn ($v) => $v === null || $v === '' ? null : (is_bool($v) ? ($v ? 'yes' : 'no') : $v);
        foreach (['name', 'description', 'status', 'weight_grams', 'length_cm', 'width_cm', 'height_cm', 'is_returnable', 'sort_order'] as $f) {
            if ($show($before[$f]) != $show($after[$f])) {
                $changes[$f] = ['from' => $show($before[$f]), 'to' => $show($after[$f])];
            }
        }
        if ($before['category_id'] != $after['category_id']) {
            $changes['category'] = ['from' => $this->categoryLabels[$before['category_id']] ?? null, 'to' => $this->categoryLabels[$after['category_id']] ?? null];
        }
        if ($before['brand_id'] != $after['brand_id']) {
            $changes['brand'] = ['from' => $this->brandNames[$before['brand_id']] ?? null, 'to' => $this->brandNames[$after['brand_id']] ?? null];
        }
        $specs = fn ($p) => implode(' | ', array_map(fn ($s) => $s['name'].'='.$s['value'], $p['specs']));
        if ($specs($before) !== $specs($after)) {
            $changes['specs'] = ['from' => $specs($before) ?: null, 'to' => $specs($after) ?: null];
        }
        $opts = fn ($p) => implode('; ', array_map(fn ($o) => $o['name'].': '.implode(', ', $o['values']), $p['options']));
        if ($opts($before) !== $opts($after)) {
            $changes['options'] = ['from' => $opts($before) ?: null, 'to' => $opts($after) ?: null];
        }

        $old = [];
        foreach ($before['variants'] as $v) {
            $old[mb_strtolower($v['sku'])] = $v;
        }
        $count = 0;
        foreach ($after['variants'] as $v) {
            $was = $old[mb_strtolower($v['sku'])] ?? null;
            if ($count >= 12) {
                $changes['more'] = ['from' => null, 'to' => 'and more variant changes'];
                break;
            }
            if (! $was) {
                $changes[$v['sku']] = ['from' => null, 'to' => 'new variant'];
                $count++;
                continue;
            }
            foreach (['price', 'compare_at_price', 'stock_qty', 'weight_grams', 'is_active', 'options'] as $f) {
                $a = $was[$f] ?? null;
                $b = $v[$f] ?? null;
                if ($f === 'options' ? array_map('mb_strtolower', $a ?: []) != array_map('mb_strtolower', $b ?: []) : $show(is_numeric($a) ? (float) $a : $a) != $show(is_numeric($b) ? (float) $b : $b)) {
                    $changes[$v['sku'].' '.$f] = ['from' => is_array($a) ? implode('/', $a) : $show($a), 'to' => is_array($b) ? implode('/', $b) : $show($b)];
                    $count++;
                }
            }
        }

        return $changes;
    }

    // ------------------------------------------------------------------ small parsers

    private function skusAfterSave(EcommerceProduct $product): void
    {
        foreach ($product->variants as $v) {
            $this->skus[mb_strtolower(trim($v->sku))] = ['variant' => $v->id, 'product' => $product->id];
        }
    }

    /** @param list<string> $errors */
    private function categoryId(string $v, array &$errors): ?int
    {
        if (ctype_digit($v) && isset($this->categoryLabels[(int) $v])) {
            return (int) $v;
        }
        if (isset($this->categoryPaths[$this->path($v)])) {
            return $this->categoryPaths[$this->path($v)];
        }
        $byName = $this->categoryNames[mb_strtolower($v)] ?? [];
        if (count($byName) === 1) {
            return $byName[0];
        }
        if (count($byName) > 1) {
            $errors[] = "Category \"$v\" matches several categories (".implode('; ', array_map(fn ($id) => $this->categoryLabels[$id], array_slice($byName, 0, 3))).'); write the full path.';

            return null;
        }
        $errors[] = "Unknown category \"$v\". Use a path from the Reference sheet.";

        return null;
    }

    private function path(string $label): string
    {
        $parts = preg_split('/\s*(?:>|›|»|\/)\s*/u', $label) ?: [$label];

        return mb_strtolower(implode(' › ', array_map('trim', $parts)));
    }

    /** @return list<array{name: string, value: string}> */
    private function specs(string $v, array &$errors): array
    {
        $out = [];
        foreach (explode('|', $v) as $pair) {
            $pair = trim($pair);
            if ($pair === '') {
                continue;
            }
            if (! str_contains($pair, '=')) {
                $errors[] = "specs must look like Name=Value | Name=Value (\"$pair\" has no =).";

                return [];
            }
            [$name, $value] = array_map('trim', explode('=', $pair, 2));
            $out[] = ['name' => $name, 'value' => $value];
        }

        return $out;
    }

    /** @return list<string> */
    private function pictureLinks(string $v, array &$errors): array
    {
        $links = array_values(array_filter(array_map('trim', explode('|', $v))));
        if (count($links) > self::MAX_PICTURES) {
            $errors[] = 'At most '.self::MAX_PICTURES.' picture links per product.';
        }
        foreach ($links as $link) {
            if (strlen($link) > 2000 || ! filter_var($link, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $link)) {
                $errors[] = "\"$link\" is not a web link (http or https).";
            }
        }

        return $links;
    }

    /** Numbers stay as typed; a whole number written like 12.0 becomes 12 when the field is a whole-number field. */
    private function whole(string $v, bool $integer): mixed
    {
        return $integer && is_numeric($v) && (float) $v == floor((float) $v) ? (int) $v : $v;
    }

    private function bool(string $v): ?bool
    {
        return match (strtolower(trim($v))) {
            'yes', 'y', 'true', '1' => true,
            'no', 'n', 'false', '0' => false,
            default => null,
        };
    }

    /**
     * The service's validation messages, in the seller's words: the line of the row a variant came from instead of
     * "variants.2.price", and the file's column names.
     *
     * @param  array<int, string>  $variantLines
     * @return list<string>
     */
    private function friendly(ValidationException $e, array $variantLines): array
    {
        $out = [];
        foreach ($e->errors() as $key => $messages) {
            foreach ($messages as $message) {
                $prefix = '';
                if (preg_match('/^variants\.(\d+)\.([a-z_]+)/', $key, $m)) {
                    $prefix = isset($variantLines[(int) $m[1]]) ? "Line {$variantLines[(int) $m[1]]}: " : '';
                    $message = str_replace("variants.{$m[1]}.{$m[2]}", $m[2] === 'weight_grams' ? 'variant_weight_grams' : $m[2], $message);
                    $message = preg_replace('/variants\.\d+\.options\.\d+/', 'option value', $message);
                }
                $message = str_replace(['category id', 'brand id', 'weight grams'], ['category', 'brand', 'weight_grams'], $message);
                $out[] = $prefix.$message;
            }
        }

        return array_values(array_unique($out));
    }
}
