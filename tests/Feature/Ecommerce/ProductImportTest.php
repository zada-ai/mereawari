<?php

namespace Tests\Feature\Ecommerce;

use App\Support\BulkImport\BulkImportRegistry;
use App\Support\BulkImport\BulkImportRunner;
use App\Support\BulkImport\BulkImportService;
use App\Support\BulkImport\ImageFetcher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use App\Support\BulkImport\FileReader;
use App\Support\BulkImport\TemplateBuilder;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceProductImportAdapter;
use Modules\Ecommerce\Services\EcommerceProductService;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * E-commerce bulk product upload: one row per variant, rows grouped by product_ref, existing products recognised by
 * their SKUs, everything validated and saved by the product service so the rules are the product form's.
 */
class ProductImportTest extends EcommerceTestCase
{
    private EcommerceStore $seller;

    private EcommerceStore $rival;

    private EcommerceCategory $shirts;

    private array $tmp = [];

    private const HEADER = 'sku,product_ref,name,category,brand,description,status,specs,image_urls,image_file,weight_grams,length_cm,width_cm,height_cm,is_returnable,sort_order,option_1_name,option_1_value,option_2_name,option_2_value,option_3_name,option_3_value,price,compare_at_price,stock_qty,variant_weight_grams,variant_active';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = $this->makeSeller('Acme Threads');
        $this->rival = $this->makeSeller('Rival Co');
        $men = $this->makeCategory('Men');
        $this->shirts = $this->makeCategory('Shirts', ['parent_id' => $men->id]);
        $this->makeCategory('Shirts', ['parent_id' => $this->makeCategory('Women')->id]);
        $this->makeCategory('Mugs');
        $this->makeBrand('Acme');
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    /** One CSV row from named cells; unspecified columns are blank. */
    private function r(array $cells): string
    {
        return implode(',', array_map(function ($c) use ($cells) {
            $v = (string) ($cells[$c] ?? '');

            return preg_match('/[",\n]/', $v) ? '"'.str_replace('"', '""', $v).'"' : $v;
        }, explode(',', self::HEADER)));
    }

    private function csv(string ...$rows): string
    {
        return self::HEADER."\n".implode("\n", $rows)."\n";
    }

    private function file(string $content, string $ext = 'csv'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bulk').'.'.$ext;
        file_put_contents($path, $content);

        return $this->tmp[] = $path;
    }

    private function adapter(?EcommerceStore $store = null): EcommerceProductImportAdapter
    {
        return new EcommerceProductImportAdapter($store ?? $this->seller, app(EcommerceProductService::class));
    }

    private function imp(string $csv, string $mode = 'upsert', bool $apply = true, ?EcommerceStore $store = null, ?EcommerceProductImportAdapter $adapter = null): array
    {
        $table = (new FileReader)->read($this->file($csv), 'csv');

        return (new BulkImportRunner)->run($adapter ?? $this->adapter($store), $table, $mode, $apply);
    }

    private function body(\Symfony\Component\HttpFoundation\StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return ob_get_clean();
    }

    private function product(string $sku, ?EcommerceStore $store = null): ?EcommerceProduct
    {
        $v = EcommerceProductVariant::query()->where('ecommerce_store_id', ($store ?? $this->seller)->id)->where('sku', $sku)->first();

        return $v ? app(EcommerceProductService::class)->load($v->product) : null;
    }

    private function variant(string $sku): EcommerceProductVariant
    {
        return EcommerceProductVariant::query()->where('ecommerce_store_id', $this->seller->id)->where('sku', $sku)->firstOrFail();
    }

    /** A T-shirt: Size S/M x Colour Red, three rows. */
    private function tee(array $first = [], string $ref = 'tee'): array
    {
        return [
            $this->r($first + ['sku' => 'TEE-S-RED', 'product_ref' => $ref, 'name' => 'Classic Tee', 'category' => 'Men > Shirts', 'brand' => 'Acme', 'description' => 'Soft', 'specs' => 'Material=Cotton | Fit=Regular', 'weight_grams' => '200', 'option_1_name' => 'Size', 'option_1_value' => 'S', 'option_2_name' => 'Color', 'option_2_value' => 'Red', 'price' => '499', 'compare_at_price' => '599', 'stock_qty' => '25']),
            $this->r(['sku' => 'TEE-M-RED', 'product_ref' => $ref, 'option_1_name' => 'Size', 'option_1_value' => 'M', 'option_2_name' => 'Color', 'option_2_value' => 'Red', 'price' => '499', 'stock_qty' => '30']),
            $this->r(['sku' => 'TEE-M-BLU', 'product_ref' => $ref, 'option_1_name' => 'Size', 'option_1_value' => 'M', 'option_2_name' => 'Color', 'option_2_value' => 'Blue', 'price' => '519', 'stock_qty' => '5']),
        ];
    }

    // ------------------------------------------------------------------ create

    public function test_rows_with_one_product_ref_become_one_product_with_an_option_matrix(): void
    {
        $r = $this->imp($this->csv(...$this->tee()));

        $this->assertTrue($r['applied']);
        $this->assertSame(1, $r['summary']['products']);
        $this->assertSame(1, $r['summary']['created']);
        $p = $this->product('TEE-S-RED');
        $this->assertSame('Classic Tee', $p->name);
        $this->assertSame('draft', $p->status, 'new products start as drafts');
        $this->assertSame($this->shirts->id, $p->ecommerce_category_id, 'the path picked the right Shirts category');
        $this->assertSame('Acme', $p->brand->name);
        $this->assertTrue($p->has_variants);
        $this->assertSame(['Size' => ['S', 'M'], 'Color' => ['Red', 'Blue']], $p->options->mapWithKeys(fn ($o) => [$o->name => $o->values->pluck('value')->all()])->all());
        $this->assertSame(3, $p->variants->count());
        $this->assertEquals(519, $this->variant('TEE-M-BLU')->price);
        $this->assertEquals(599, $this->variant('TEE-S-RED')->compare_at_price);
        $this->assertSame(['Material' => 'Cotton', 'Fit' => 'Regular'], $p->productAttributes->pluck('attribute_value', 'attribute_name')->all());
        $this->assertSame('S / Red', $this->variant('TEE-S-RED')->optionLabel());
    }

    public function test_a_row_without_a_product_ref_is_a_simple_product(): void
    {
        $r = $this->imp($this->csv(
            $this->r(['sku' => 'MUG-1', 'name' => 'Mug', 'category' => 'Mugs', 'price' => '199', 'stock_qty' => '100']),
            $this->r(['sku' => 'MUG-2', 'name' => 'Big Mug', 'category' => 'Mugs', 'price' => '249', 'stock_qty' => '10']),
        ));

        $this->assertSame(2, $r['summary']['created']);
        $this->assertFalse($this->product('MUG-1')->has_variants);
        $this->assertNotSame($this->product('MUG-1')->id, $this->product('MUG-2')->id);
    }

    public function test_categories_resolve_by_path_separators_by_unique_name_and_by_id(): void
    {
        foreach (['Men › Shirts', 'men/shirts', 'MEN>SHIRTS', 'Mugs', (string) $this->shirts->id] as $i => $category) {
            $r = $this->imp($this->csv($this->r(['sku' => "C$i", 'name' => "P$i", 'category' => $category, 'price' => '5', 'stock_qty' => '1'])));
            $this->assertSame(1, $r['summary']['created'], $category);
        }
        $this->assertSame($this->shirts->id, $this->product('C0')->ecommerce_category_id);
        $this->assertSame($this->shirts->id, $this->product('C1')->ecommerce_category_id);
        $this->assertSame($this->shirts->id, $this->product('C4')->ecommerce_category_id);
    }

    public function test_an_ambiguous_or_unknown_category_brand_or_status_is_a_clear_error(): void
    {
        foreach ([
            ['category' => 'Shirts', 'has' => 'several categories'],
            ['category' => 'Nonesuch', 'has' => 'Unknown category'],
            ['category' => 'Mugs', 'brand' => 'Ghost Brand', 'has' => 'Unknown brand'],
            ['category' => 'Mugs', 'status' => 'live', 'has' => 'status must be'],
        ] as $i => $case) {
            $has = $case['has'];
            unset($case['has']);
            $r = $this->imp($this->csv($this->r($case + ['sku' => "E$i", 'name' => 'X', 'price' => '5', 'stock_qty' => '1'])));
            $this->assertSame(1, $r['summary']['errors'], $has);
            $this->assertStringContainsString($has, implode(' ', $r['rows'][0]['errors']));
            $this->assertNull($this->product("E$i"));
        }
    }

    public function test_a_new_product_needs_a_name_category_and_each_new_variant_a_price_and_stock(): void
    {
        $r = $this->imp($this->csv($this->r(['sku' => 'N1'])));

        $this->assertSame(1, $r['summary']['errors']);
        $errors = implode(' ', $r['rows'][0]['errors']);
        foreach (['name is required', 'category is required', 'price is required', 'stock_qty is required'] as $needle) {
            $this->assertStringContainsString($needle, $errors);
        }
    }

    public function test_status_active_publishes_and_needs_an_active_variant(): void
    {
        $ok = $this->imp($this->csv($this->r(['sku' => 'A1', 'name' => 'Live', 'category' => 'Mugs', 'status' => 'active', 'price' => '5', 'stock_qty' => '1'])));
        $this->assertSame('active', $this->product('A1')->status);

        $bad = $this->imp($this->csv($this->r(['sku' => 'A2', 'name' => 'Dead', 'category' => 'Mugs', 'status' => 'active', 'price' => '5', 'stock_qty' => '1', 'variant_active' => 'no'])));
        $this->assertSame(1, $bad['summary']['errors']);
        $this->assertStringContainsString('at least one variant', implode(' ', $bad['rows'][0]['errors']));
    }

    // ------------------------------------------------------------------ product-level and file rules

    public function test_product_level_columns_may_repeat_but_never_disagree(): void
    {
        $rows = $this->tee();
        $rows[1] = $this->r(['sku' => 'TEE-M-RED', 'product_ref' => 'tee', 'name' => 'classic tee', 'option_1_name' => 'Size', 'option_1_value' => 'M', 'option_2_name' => 'Color', 'option_2_value' => 'Red', 'price' => '499', 'stock_qty' => '30']);
        $this->assertSame(1, $this->imp($this->csv(...$rows))['summary']['created'], 'a repeat with different case is fine');

        $rows = $this->tee([], 'tee2');
        $rows[0] = str_replace('TEE-S-RED', 'T2-S-RED', $rows[0]);
        $rows[1] = $this->r(['sku' => 'T2-M-RED', 'product_ref' => 'tee2', 'name' => 'Other Name', 'option_1_name' => 'Size', 'option_1_value' => 'M', 'option_2_name' => 'Color', 'option_2_value' => 'Red', 'price' => '499', 'stock_qty' => '30']);
        $rows[2] = $this->r(['sku' => 'T2-M-BLU', 'product_ref' => 'tee2', 'option_1_name' => 'Size', 'option_1_value' => 'M', 'option_2_name' => 'Color', 'option_2_value' => 'Blue', 'price' => '1', 'stock_qty' => '1']);
        $r = $this->imp($this->csv(...$rows));
        $this->assertSame(1, $r['summary']['errors']);
        $this->assertStringContainsString('name differs from line 2', implode(' ', $r['rows'][0]['errors']));
        $this->assertNull($this->product('T2-S-RED'));
    }

    public function test_option_cells_must_be_complete_consistent_and_in_order(): void
    {
        $cases = [
            'half an option' => [$this->r(['sku' => 'O1', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1', 'option_1_name' => 'Size'])],
            'names disagree' => [
                $this->r(['sku' => 'O2', 'product_ref' => 'p', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1', 'option_1_name' => 'Size', 'option_1_value' => 'S']),
                $this->r(['sku' => 'O3', 'product_ref' => 'p', 'price' => '1', 'stock_qty' => '1', 'option_1_name' => 'Colour', 'option_1_value' => 'M']),
            ],
            'option 2 without 1' => [$this->r(['sku' => 'O4', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1', 'option_2_name' => 'Size', 'option_2_value' => 'S'])],
            'variant without values' => [
                $this->r(['sku' => 'O5', 'product_ref' => 'q', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1', 'option_1_name' => 'Size', 'option_1_value' => 'S']),
                $this->r(['sku' => 'O6', 'product_ref' => 'q', 'price' => '1', 'stock_qty' => '1']),
            ],
            'same combination twice' => [
                $this->r(['sku' => 'O7', 'product_ref' => 'r', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1', 'option_1_name' => 'Size', 'option_1_value' => 'S']),
                $this->r(['sku' => 'O8', 'product_ref' => 'r', 'price' => '1', 'stock_qty' => '1', 'option_1_name' => 'Size', 'option_1_value' => 's']),
            ],
        ];
        foreach ($cases as $label => $rows) {
            $r = $this->imp($this->csv(...$rows));
            $this->assertSame(1, $r['summary']['errors'], $label);
            $this->assertSame(0, EcommerceProduct::count(), $label);
        }
    }

    public function test_the_same_sku_twice_in_a_file_is_refused_for_the_second_product(): void
    {
        $r = $this->imp($this->csv(
            $this->r(['sku' => 'DUP', 'name' => 'First', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1']),
            $this->r(['sku' => 'dup', 'name' => 'Second', 'category' => 'Mugs', 'price' => '2', 'stock_qty' => '1']),
        ));

        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['errors']);
        $this->assertStringContainsString('line 2', $r['rows'][1]['errors'][0]);
        $this->assertSame('First', $this->product('DUP')->name);
    }

    public function test_specs_and_picture_links_are_checked(): void
    {
        $r = $this->imp($this->csv(
            $this->r(['sku' => 'S1', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1', 'specs' => 'no equals sign here']),
            $this->r(['sku' => 'S2', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1', 'image_urls' => 'ftp://x/y.png']),
            $this->r(['sku' => 'S3', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1', 'image_urls' => implode('|', array_map(fn ($i) => "https://cdn.test/$i.png", range(1, 9)))]),
        ));

        $this->assertSame(3, $r['summary']['errors']);
    }

    // ------------------------------------------------------------------ update

    public function test_a_sku_only_row_updates_price_and_stock_and_keeps_everything_else(): void
    {
        $this->imp($this->csv(...$this->tee()));
        $r = $this->imp($this->csv($this->r(['sku' => 'TEE-M-RED', 'price' => '450', 'stock_qty' => '12'])));

        $this->assertSame(1, $r['summary']['updated']);
        $this->assertArrayHasKey('TEE-M-RED price', $r['rows'][0]['changes']);
        $this->assertEquals(450, $this->variant('TEE-M-RED')->price);
        $this->assertSame(12, $this->variant('TEE-M-RED')->stock_qty);
        $p = $this->product('TEE-M-RED');
        $this->assertSame(3, $p->variants->count(), 'variants the file does not mention are kept');
        $this->assertEquals(599, $this->variant('TEE-S-RED')->compare_at_price);
        $this->assertSame('Classic Tee', $p->name);
        $this->assertSame(2, $p->productAttributes->count());
        $this->assertSame('Acme', $p->brand->name);
    }

    public function test_an_update_keeps_variant_ids_so_order_history_survives(): void
    {
        $this->imp($this->csv(...$this->tee()));
        $ids = EcommerceProductVariant::orderBy('id')->pluck('id', 'sku')->all();

        $this->imp($this->csv($this->r(['sku' => 'TEE-S-RED', 'product_ref' => 'tee', 'name' => 'Renamed Tee'])));

        $this->assertSame($ids, EcommerceProductVariant::orderBy('id')->pluck('id', 'sku')->all());
        $this->assertSame('Renamed Tee', $this->product('TEE-S-RED')->name);
    }

    public function test_a_new_sku_on_an_existing_product_adds_a_variant_and_a_new_option_value(): void
    {
        $this->imp($this->csv(...$this->tee()));
        // The existing SKU in the same product_ref is what ties the new row to the product.
        $r = $this->imp($this->csv($this->r(['sku' => 'TEE-S-RED', 'product_ref' => 'tee']), $this->r(['sku' => 'TEE-L-RED', 'product_ref' => 'tee', 'option_1_name' => 'Size', 'option_1_value' => 'L', 'option_2_name' => 'Color', 'option_2_value' => 'Red', 'price' => '499', 'stock_qty' => '7'])));

        $this->assertSame(1, $r['summary']['updated']);
        $this->assertSame('new variant', $r['rows'][0]['changes']['TEE-L-RED']['to']);
        $this->assertSame(1, $r['summary']['products']);
        $p = $this->product('TEE-S-RED');
        $this->assertSame(4, $p->variants->count());
        $this->assertSame(['S', 'M', 'L'], $p->options->firstWhere('name', 'Size')->values->pluck('value')->all());
        $this->assertSame('L / Red', $this->variant('TEE-L-RED')->optionLabel());
    }

    public function test_option_structure_changes_are_refused_with_a_pointer_to_the_editor(): void
    {
        $this->imp($this->csv(...$this->tee()));

        $renamed = $this->imp($this->csv($this->r(['sku' => 'TEE-L-RED', 'product_ref' => 'tee', 'option_1_name' => 'Length', 'option_1_value' => 'L', 'option_2_name' => 'Color', 'option_2_value' => 'Red', 'price' => '1', 'stock_qty' => '1']), $this->r(['sku' => 'TEE-S-RED', 'product_ref' => 'tee'])));
        $this->assertSame(1, $renamed['summary']['errors']);
        $this->assertStringContainsString('product editor', implode(' ', $renamed['rows'][0]['errors']));

        $noValues = $this->imp($this->csv($this->r(['sku' => 'TEE-XL-RED', 'product_ref' => 'tee2', 'price' => '1', 'stock_qty' => '1']), $this->r(['sku' => 'TEE-S-RED', 'product_ref' => 'tee2'])));
        $this->assertSame(1, $noValues['summary']['errors']);
        $this->assertSame(3, $this->product('TEE-S-RED')->variants->count());

        $this->imp($this->csv($this->r(['sku' => 'MUG-1', 'name' => 'Mug', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1'])));
        $addOptions = $this->imp($this->csv($this->r(['sku' => 'MUG-1', 'option_1_name' => 'Size', 'option_1_value' => 'S'])));
        $this->assertSame(1, $addOptions['summary']['errors']);
        $this->assertFalse($this->product('MUG-1')->has_variants);
    }

    public function test_skus_of_two_different_existing_products_cannot_share_a_product_ref(): void
    {
        $this->imp($this->csv(
            $this->r(['sku' => 'A', 'name' => 'A', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1']),
            $this->r(['sku' => 'B', 'name' => 'B', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1']),
        ));

        $r = $this->imp($this->csv($this->r(['sku' => 'A', 'product_ref' => 'x', 'price' => '2']), $this->r(['sku' => 'B', 'product_ref' => 'x', 'price' => '2'])));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertStringContainsString('different existing products', $r['rows'][0]['errors'][0]);
        $this->assertEquals(1, $this->variant('A')->price);
    }

    public function test_blank_keeps_and_none_clears_optional_fields(): void
    {
        $this->imp($this->csv(...$this->tee(['weight_grams' => '200', 'length_cm' => '30'])));

        $this->imp($this->csv($this->r(['sku' => 'TEE-S-RED', 'name' => '', 'description' => 'none', 'brand' => 'none', 'specs' => 'none', 'weight_grams' => 'none', 'compare_at_price' => 'none'])));

        $p = $this->product('TEE-S-RED');
        $this->assertNull($p->description);
        $this->assertNull($p->ecommerce_brand_id);
        $this->assertSame(0, $p->productAttributes->count());
        $this->assertNull($p->weight_grams);
        $this->assertEquals(30, $p->length_cm, 'untouched');
        $this->assertNull($this->variant('TEE-S-RED')->compare_at_price);
    }

    public function test_required_values_cannot_be_cleared(): void
    {
        $this->imp($this->csv(...$this->tee()));

        foreach (['name', 'category', 'price', 'stock_qty'] as $field) {
            $r = $this->imp($this->csv($this->r(['sku' => 'TEE-S-RED', $field => 'none'])));
            $this->assertSame(1, $r['summary']['errors'], $field);
            $this->assertStringContainsString('cannot be cleared', implode(' ', $r['rows'][0]['errors']), $field);
        }
        $this->assertSame('Classic Tee', $this->product('TEE-S-RED')->name);
        $this->assertSame($this->shirts->id, $this->product('TEE-S-RED')->ecommerce_category_id);
        $this->assertEquals(499, $this->variant('TEE-S-RED')->price);
        $this->assertSame(25, $this->variant('TEE-S-RED')->stock_qty);
    }

    public function test_variant_active_no_hides_a_variant_without_deleting_it(): void
    {
        $this->imp($this->csv(...$this->tee()));
        $this->imp($this->csv($this->r(['sku' => 'TEE-M-BLU', 'variant_active' => 'no'])));

        $this->assertFalse((bool) $this->variant('TEE-M-BLU')->is_active);
        $this->assertSame(3, $this->product('TEE-S-RED')->variants->count());
    }

    public function test_stock_cannot_go_below_what_open_orders_hold(): void
    {
        $this->imp($this->csv(...$this->tee()));
        EcommerceProductVariant::query()->where('sku', 'TEE-S-RED')->update(['reserved_qty' => 10]);

        $r = $this->imp($this->csv($this->r(['sku' => 'TEE-S-RED', 'stock_qty' => '3'])));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertStringContainsString('Line 2', $r['rows'][0]['errors'][0]);
        $this->assertStringContainsString('10 unit(s) are held', $r['rows'][0]['errors'][0]);
        $this->assertSame(25, $this->variant('TEE-S-RED')->stock_qty);
    }

    public function test_service_errors_name_the_line_and_the_file_column(): void
    {
        $variant = fn (string $sku, string $size, array $more = []) => $this->r($more + ['sku' => $sku, 'product_ref' => 'w', 'option_1_name' => 'Size', 'option_1_value' => $size, 'stock_qty' => '1']);

        $negative = $this->imp($this->csv(
            $variant('W1', 'S', ['name' => 'X', 'category' => 'Mugs', 'price' => '100']),
            $variant('W2', 'M', ['price' => '-5']),
        ));
        $this->assertSame(1, $negative['summary']['errors']);
        $this->assertStringContainsString('Line 3:', $negative['rows'][0]['errors'][0]);
        $this->assertStringContainsString('price', $negative['rows'][0]['errors'][0]);
        $this->assertStringNotContainsString('variants.', $negative['rows'][0]['errors'][0]);

        $compare = $this->imp($this->csv(
            $variant('W3', 'S', ['name' => 'X', 'category' => 'Mugs', 'price' => '100', 'compare_at_price' => '50']),
            $variant('W4', 'M', ['price' => '10']),
        ));
        $this->assertStringContainsString('Line 2:', $compare['rows'][0]['errors'][0]);
        $this->assertStringContainsString('Compare-at price', $compare['rows'][0]['errors'][0]);
    }

    public function test_it_is_the_seller_who_owns_the_sku_that_matters(): void
    {
        $this->imp($this->csv($this->r(['sku' => 'SHARED', 'name' => 'Mine', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1'])));

        $r = $this->imp($this->csv($this->r(['sku' => 'SHARED', 'name' => 'Theirs', 'category' => 'Mugs', 'price' => '9', 'stock_qty' => '2'])), store: $this->rival);

        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame('Mine', $this->product('SHARED')->name);
        $this->assertSame('Theirs', $this->product('SHARED', $this->rival)->name);
        $this->assertSame(2, EcommerceProduct::count());
    }

    // ------------------------------------------------------------------ modes, preview, no-op

    public function test_modes(): void
    {
        $this->imp($this->csv($this->r(['sku' => 'OLD', 'name' => 'Old', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1'])));

        $create = $this->imp($this->csv($this->r(['sku' => 'OLD', 'price' => '99']), $this->r(['sku' => 'NEW', 'name' => 'New', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1'])), 'create_only');
        $this->assertSame(1, $create['summary']['skipped']);
        $this->assertSame(1, $create['summary']['created']);
        $this->assertEquals(1, $this->variant('OLD')->price);

        $update = $this->imp($this->csv($this->r(['sku' => 'OLD', 'price' => '2']), $this->r(['sku' => 'GHOST', 'name' => 'G', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1'])), 'update_only');
        $this->assertSame(1, $update['summary']['skipped']);
        $this->assertSame(1, $update['summary']['updated']);
        $this->assertNull($this->product('GHOST'));
    }

    public function test_a_preview_writes_nothing(): void
    {
        $r = $this->imp($this->csv(...$this->tee()), apply: false);

        $this->assertTrue($r['dry_run']);
        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(0, EcommerceProduct::count());
        $this->assertSame(0, EcommerceProductVariant::count());
    }

    public function test_the_same_file_again_changes_nothing_and_keeps_every_id(): void
    {
        $this->imp($this->csv(...$this->tee()));
        $ids = EcommerceProductVariant::orderBy('id')->pluck('id')->all();

        $r = $this->imp($this->csv(...$this->tee()));

        $this->assertSame(1, $r['summary']['unchanged']);
        $this->assertSame($ids, EcommerceProductVariant::orderBy('id')->pluck('id')->all());
    }

    public function test_a_bad_product_is_skipped_and_good_ones_still_save(): void
    {
        $r = $this->imp($this->csv(
            $this->r(['sku' => 'G1', 'name' => 'Good', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1']),
            $this->r(['sku' => 'B1', 'name' => 'Bad', 'category' => 'Nowhere', 'price' => '1', 'stock_qty' => '1']),
            $this->r(['sku' => 'G2', 'name' => 'Good 2', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1']),
        ));

        $this->assertSame(2, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['errors']);
        $this->assertNull($this->product('B1'));
    }

    // ------------------------------------------------------------------ pictures

    public function test_picture_links_are_collected_for_a_product_without_pictures_in_order(): void
    {
        $adapter = $this->adapter();
        $this->imp($this->csv($this->r(['sku' => 'P1', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1', 'image_urls' => 'https://cdn.test/a.png | https://cdn.test/b.jpg'])), adapter: $adapter);

        $pending = $adapter->pendingImages();
        $this->assertSame(['https://cdn.test/a.png', 'https://cdn.test/b.jpg'], array_column($pending, 'url'));
        $this->assertSame([0, 1], array_column($pending, 'index'));
        $this->assertSame($this->product('P1')->id, $pending[0]['id']);
        $this->assertSame(['jpg', 'png', 'webp'], $adapter->imageExtensions());
    }

    public function test_setting_images_builds_the_gallery_and_the_cover_without_a_duplicate_cover(): void
    {
        $adapter = $this->adapter();
        $this->imp($this->csv($this->r(['sku' => 'P1', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1'])), adapter: $adapter);
        $id = $this->product('P1')->id;

        $adapter->setImage($id, 'one.png', ['index' => 0]);
        $adapter->setImage($id, 'two.png', ['index' => 1]);

        $p = EcommerceProduct::find($id);
        $this->assertSame('one.png', $p->image);
        $this->assertSame(['one.png', 'two.png'], $p->images()->orderBy('sort_order')->pluck('path')->all());
    }

    public function test_pictures_are_ignored_for_a_product_that_already_has_them(): void
    {
        $this->imp($this->csv($this->r(['sku' => 'P1', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1'])));
        $this->adapter()->setImage($this->product('P1')->id, 'have.png', ['index' => 0]);

        $adapter = $this->adapter();
        $r = $this->imp($this->csv($this->r(['sku' => 'P1', 'image_urls' => 'https://cdn.test/new.png'])), adapter: $adapter);

        $this->assertSame(1, $r['summary']['unchanged']);
        $this->assertStringContainsString('already has pictures', $r['rows'][0]['message']);
        $this->assertSame([], $adapter->pendingImages());
    }

    public function test_pictures_alone_are_enough_to_update_a_product_that_has_none(): void
    {
        $this->imp($this->csv($this->r(['sku' => 'P1', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1'])));

        $adapter = $this->adapter();
        $r = $this->imp($this->csv($this->r(['sku' => 'P1', 'image_urls' => 'https://cdn.test/a.png'])), adapter: $adapter);

        $this->assertSame(1, $r['summary']['updated']);
        $this->assertSame('none', $r['rows'][0]['changes']['images']['from']);
        $this->assertCount(1, $adapter->pendingImages());
    }

    // ------------------------------------------------------------------ through the whole pipeline

    public function test_the_module_is_registered_and_a_full_upload_preview_confirm_and_picture_download_works(): void
    {
        Storage::fake('local');
        (require base_path('database/migrations/2026_10_29_000001_create_bulk_import_batches_table.php'))->up();
        (require base_path('database/migrations/2026_10_29_000002_add_pictures_zip_to_bulk_import_batches.php'))->up();
        $this->assertTrue(BulkImportRegistry::has('ecommerce'), 'the module registers its importer when it boots');
        $this->app->bind(ImageFetcher::class, fn () => new ImageFetcher(fn () => ['93.184.216.34']));
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        Http::fake([
            'cdn.test/a.png' => fn () => Http::response($png, 200),
            'cdn.test/b.png' => fn () => Http::response($png, 200),
            'cdn.test/c.gif' => fn () => Http::response($gif, 200),
        ]);

        $csv = $this->csv(...$this->tee(['image_urls' => 'https://cdn.test/a.png | https://cdn.test/c.gif | https://cdn.test/b.png']));
        $svc = app(BulkImportService::class);
        $batch = $svc->start('ecommerce', $this->seller->id, 1, 'store', UploadedFile::fake()->createWithContent('products.csv', $csv), 'upsert', false);

        $this->assertSame('previewed', $batch->status);
        $this->assertSame(0, EcommerceProduct::count());
        Http::assertNothingSent();

        $batch = $svc->confirm($batch);

        $this->assertSame('completed', $batch->status);
        $p = $this->product('TEE-S-RED');
        $this->assertSame(2, $p->images->count(), 'the GIF is refused, the two real pictures are kept');
        $this->assertSame($p->images->sortBy('sort_order')->first()->path, $p->image, 'the first picture is the cover');
        foreach ($p->images as $image) {
            Storage::disk('local')->assertExists('uploads/ecommerce/products/'.$image->path);
        }
        $this->assertCount(1, $batch->warnings);
        $this->assertStringContainsString('PNG', $batch->warnings[0]['message']);
        $this->assertTrue($batch->present()['has_report']);
    }


    /** An open ZIP of pictures holding files with these names. */
    private function pictureZip(array $names): \App\Support\BulkImport\PictureArchive
    {
        $path = tempnam(sys_get_temp_dir(), 'pics').'.zip';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($names as $name) {
            $zip->addFromString($name, \Tests\Feature\BulkImport\PictureArchiveTest::png());
        }
        $zip->close();
        $this->tmp[] = $path;

        return \App\Support\BulkImport\PictureArchive::open($path);
    }

    public function test_zip_pictures_are_named_after_a_variant_sku_with_numbered_extras(): void
    {
        $adapter = $this->adapter();
        $adapter->usePictures($this->pictureZip(['TEE-S-RED.jpg', 'tee-s-red_2.png', 'TEE-S-RED_3.png', 'TEE-S-RED_5.png', 'TEE-M-RED.png', 'unrelated.png']));

        $this->imp($this->csv(...$this->tee()), adapter: $adapter);

        $pending = $adapter->pendingImages();
        $this->assertSame(['TEE-S-RED.jpg', 'tee-s-red_2.png', 'TEE-S-RED_3.png', 'TEE-M-RED.png'], array_column($pending, 'file'), 'S-RED, its _2 and _3 (no _4, so _5 is not taken), then M-RED');
        $this->assertSame([0, 1, 2, 3], array_column($pending, 'index'));
        $this->assertSame([null], array_unique(array_column($pending, 'url')));
    }

    public function test_a_numbered_picture_that_is_another_skus_own_name_is_left_for_that_sku(): void
    {
        $this->imp($this->csv(
            $this->r(['sku' => 'CAP', 'name' => 'Cap', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1']),
            $this->r(['sku' => 'CAP_2', 'name' => 'Cap Two', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1']),
        ));
        $adapter = $this->adapter();
        $adapter->usePictures($this->pictureZip(['CAP.png', 'CAP_2.png']));

        $this->imp($this->csv($this->r(['sku' => 'CAP', 'price' => '2']), $this->r(['sku' => 'CAP_2', 'price' => '2'])), adapter: $adapter);

        $files = collect($adapter->pendingImages())->mapWithKeys(fn ($e) => [$e['key'] => $e['file']])->all();
        $this->assertSame(['CAP' => 'CAP.png', 'CAP_2' => 'CAP_2.png'], $files);
    }

    public function test_image_file_lists_exact_pictures_and_a_missing_one_is_an_error(): void
    {
        $adapter = $this->adapter();
        $adapter->usePictures($this->pictureZip(['front.png', 'back.png', 'TEE-S-RED.png']));

        $r = $this->imp($this->csv(...$this->tee(['image_file' => 'back.png | front.png'])), adapter: $adapter);
        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(['back.png', 'front.png'], array_column($adapter->pendingImages(), 'file'), 'the listed pictures in the listed order, not the SKU-named one');

        $bad = $this->imp($this->csv(...$this->tee(['image_file' => 'front.png | missing.png', 'sku' => 'X1'])), adapter: $adapter);
        $this->assertSame(1, $bad['summary']['errors']);
        $this->assertStringContainsString('"missing.png" was not found', implode(' ', $bad['rows'][0]['errors']));
    }

    public function test_zip_pictures_follow_the_same_no_duplicates_rule_as_links(): void
    {
        $this->imp($this->csv($this->r(['sku' => 'P1', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1'])));
        $this->adapter()->setImage($this->product('P1')->id, 'have.png', ['index' => 0]);

        $adapter = $this->adapter();
        $adapter->usePictures($this->pictureZip(['P1.png']));
        $r = $this->imp($this->csv($this->r(['sku' => 'P1'])), adapter: $adapter);

        $this->assertSame(1, $r['summary']['unchanged']);
        $this->assertSame([], $adapter->pendingImages());
    }

    public function test_a_picture_link_wins_over_the_zip_for_a_product(): void
    {
        $adapter = $this->adapter();
        $adapter->usePictures($this->pictureZip(['P1.png']));

        $this->imp($this->csv($this->r(['sku' => 'P1', 'name' => 'X', 'category' => 'Mugs', 'price' => '1', 'stock_qty' => '1', 'image_urls' => 'https://cdn.test/a.png'])), adapter: $adapter);

        $pending = $adapter->pendingImages();
        $this->assertSame(['https://cdn.test/a.png'], array_column($pending, 'url'));
        $this->assertArrayNotHasKey('file', $pending[0]);
    }

    // ------------------------------------------------------------------ templates and export

    public function test_every_template_imports_and_the_xlsx_has_its_help_and_reference_sheets(): void
    {
        $builder = new TemplateBuilder;
        $csv = ltrim($this->body($builder->template($this->adapter(), 'csv', 'x')), "\xEF\xBB\xBF");
        $this->assertStringStartsWith(self::HEADER, $csv);
        $xlsx = $this->file($this->body($builder->template($this->adapter(), 'xlsx', 'x')), 'xlsx');
        $json = $this->file($this->body($builder->template($this->adapter(), 'json', 'x')), 'json');

        $book = IOFactory::load($xlsx);
        $this->assertSame(['Products', 'Instructions', 'Reference'], $book->getSheetNames());
        $reference = $book->getSheetByName('Reference')->toArray();
        $this->assertContains('Men › Shirts', array_column($reference, 0));
        $this->assertContains('Acme', array_column($reference, 1));

        foreach (['csv' => $this->file($csv), 'xlsx' => $xlsx, 'json' => $json] as $format => $path) {
            $table = (new FileReader)->read($path, $format);
            $r = (new BulkImportRunner)->run($this->adapter(), $table, 'upsert', false);
            $this->assertSame(0, $r['summary']['errors'], $format.': '.json_encode($r['rows']));
            $this->assertSame(2, $r['summary']['created'], $format);
        }
    }

    public function test_an_exported_catalogue_reimports_as_all_unchanged_in_every_format(): void
    {
        $this->imp($this->csv(...$this->tee(), ...[$this->r(['sku' => 'MUG-1', 'name' => '=Mug', 'category' => 'Mugs', 'description' => '+deal', 'status' => 'active', 'price' => '199', 'stock_qty' => '100', 'is_returnable' => 'no', 'length_cm' => '10.5'])]));

        foreach (['csv', 'xlsx', 'json'] as $format) {
            $adapter = $this->adapter();
            $path = $this->file($this->body((new TemplateBuilder)->export($adapter, $format, 'x')), $format);
            $r = (new BulkImportRunner)->run($adapter, (new FileReader)->read($path, $format), 'upsert', true);

            $this->assertSame(0, $r['summary']['errors'], $format.': '.json_encode($r['rows']));
            $this->assertSame(2, $r['summary']['unchanged'], "format $format");
        }
        $this->assertSame('=Mug', $this->product('MUG-1')->name);
        $this->assertSame(3, $this->product('TEE-S-RED')->variants->count());
    }

    public function test_the_export_puts_product_columns_on_the_first_row_only_and_leaves_pictures_blank(): void
    {
        $this->imp($this->csv(...$this->tee()));
        EcommerceProduct::query()->update(['image' => 'cover.png']);

        $csv = ltrim($this->body((new TemplateBuilder)->export($this->adapter(), 'csv', 'x')), "\xEF\xBB\xBF");
        $rows = array_map('str_getcsv', array_filter(explode("\n", $csv)));
        $header = array_shift($rows);
        $name = array_search('name', $header);

        $this->assertSame(['Classic Tee', '', ''], array_column($rows, $name));
        $this->assertSame(['Men › Shirts', '', ''], array_column($rows, array_search('category', $header)));
        $this->assertStringNotContainsString('cover.png', $csv);
        $this->assertSame(array_unique(array_column($rows, 1)), [array_column($rows, 1)[0]], 'one product_ref across the product');
    }
}
