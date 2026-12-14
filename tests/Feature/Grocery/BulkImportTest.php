<?php

namespace Tests\Feature\Grocery;

use App\Support\BulkImport\BulkImportRunner;
use App\Support\BulkImport\FileReader;
use App\Support\BulkImport\TemplateBuilder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Grocery\Models\GroceryCategory;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Services\GroceryProductImportAdapter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Grocery bulk product upload: one reader for CSV/XLSX/JSON, products matched by SKU inside one branch, categories
 * created by name, a preview that is exactly what a real run does, bad products skipped without losing good ones.
 */
class BulkImportTest extends TestCase
{
    private GroceryStore $store;

    private GroceryStore $other;

    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('grocery_stores', function ($t) {
            $t->increments('id');
            $t->string('name');
            $t->string('slug')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('grocery_categories', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('grocery_store_id')->nullable();
            $t->string('name');
            $t->string('image')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('grocery_products', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('grocery_category_id')->nullable();
            $t->unsignedInteger('grocery_store_id');
            $t->string('sku')->nullable();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('image')->nullable();
            $t->string('unit_of_measure')->nullable();
            $t->decimal('unit_value', 10, 2)->default(1);
            $t->decimal('price', 10, 2)->default(0);
            $t->decimal('discount_price', 10, 2)->nullable();
            $t->integer('stock_qty')->default(10);
            $t->boolean('is_returnable')->default(true);
            $t->boolean('is_available')->default(true);
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->softDeletes();
            $t->timestamps();
        });

        $this->store = GroceryStore::unguarded(fn () => GroceryStore::create(['name' => 'Main']));
        $this->other = GroceryStore::unguarded(fn () => GroceryStore::create(['name' => 'Other']));
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private const HEADER = 'sku,name,category,description,unit_of_measure,unit_value,price,discount_price,stock_qty,is_returnable,is_available,active,sort_order,image_url,image_file';

    private function file(string $content, string $ext = 'csv'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bulk').'.'.$ext;
        file_put_contents($path, $content);

        return $this->tmp[] = $path;
    }

    /** Run CSV text through the real reader and runner for $store. */
    private function imp(string $csv, string $mode = 'upsert', bool $apply = true, bool $stop = false, ?GroceryStore $store = null): array
    {
        $table = (new FileReader)->read($this->file($csv), 'csv');

        return (new BulkImportRunner)->run(new GroceryProductImportAdapter($store ?? $this->store), $table, $mode, $apply, $stop);
    }

    private function product(string $sku, ?GroceryStore $store = null): ?GroceryProduct
    {
        return GroceryProduct::query()->where('grocery_store_id', ($store ?? $this->store)->id)->where('sku', $sku)->first();
    }

    private function csv(string ...$rows): string
    {
        return self::HEADER."\n".implode("\n", $rows)."\n";
    }

    private const RICE = 'RICE,Basmati Rice,Grains,Long grain,kg,5,450,420,40,no,yes,yes,0,,';

    // ------------------------------------------------------------------ create

    public function test_it_creates_products_and_the_category_they_name(): void
    {
        $r = $this->imp($this->csv(self::RICE));

        $this->assertTrue($r['applied']);
        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['categories_created']);
        $p = $this->product('RICE');
        $this->assertSame('Basmati Rice', $p->name);
        $this->assertEquals(420, $p->discount_price);
        $this->assertSame(40, $p->stock_qty);
        $this->assertFalse($p->is_returnable);
        $this->assertSame($this->store->id, GroceryCategory::find($p->grocery_category_id)->grocery_store_id);
    }

    public function test_category_names_match_ignoring_case_and_spaces_and_are_created_once(): void
    {
        GroceryCategory::create(['grocery_store_id' => $this->store->id, 'name' => 'Dairy']);
        $r = $this->imp($this->csv(
            'A,Milk,  dairy ,,l,1,50,,10,,,,',
            'B,Curd,DAIRY,,pcs,1,30,,10,,,,',
            'C,Tea,Beverages,,pack,1,200,,10,,,,',
            'D,Coffee,beverages,,pack,1,300,,10,,,,',
        ));

        $this->assertSame(4, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['categories_created']);
        $this->assertSame(2, GroceryCategory::query()->where('grocery_store_id', $this->store->id)->count());
        $this->assertSame($this->product('C')->grocery_category_id, $this->product('D')->grocery_category_id);
    }

    public function test_new_products_get_the_form_defaults(): void
    {
        $this->imp($this->csv('X,Salt,Pantry,,kg,1,20,,5,,,,'));
        $p = $this->product('X');

        $this->assertTrue($p->is_available);
        $this->assertTrue($p->active);
        $this->assertFalse($p->is_returnable);
        $this->assertSame(0, $p->sort_order);
    }

    public function test_a_preview_writes_nothing_not_even_categories(): void
    {
        $r = $this->imp($this->csv(self::RICE), apply: false);

        $this->assertTrue($r['dry_run']);
        $this->assertFalse($r['applied']);
        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['categories_created']);
        $this->assertSame(0, GroceryProduct::count());
        $this->assertSame(0, GroceryCategory::count());
    }

    // ------------------------------------------------------------------ update

    public function test_an_update_changes_only_filled_cells_and_reports_the_change(): void
    {
        $this->imp($this->csv(self::RICE));
        $r = $this->imp($this->csv('RICE,,,,,,500,,,,,,'));

        $this->assertSame(1, $r['summary']['updated']);
        $this->assertEquals(['from' => 450, 'to' => '500'], collect($r['rows'][0]['changes']['price'])->all());
        $p = $this->product('RICE');
        $this->assertEquals(500, $p->price);
        $this->assertSame('Basmati Rice', $p->name);
        $this->assertSame(40, $p->stock_qty);
    }

    public function test_a_row_that_changes_nothing_is_unchanged(): void
    {
        $this->imp($this->csv(self::RICE));
        $r = $this->imp($this->csv(self::RICE));

        $this->assertSame(1, $r['summary']['unchanged']);
        $this->assertSame(0, $r['summary']['updated']);
    }

    public function test_none_clears_description_and_discount(): void
    {
        $this->imp($this->csv(self::RICE));
        $this->imp($this->csv('RICE,,,none,,,,none,,,,,'));
        $p = $this->product('RICE');

        $this->assertNull($p->description);
        $this->assertNull($p->discount_price);
    }

    public function test_none_is_refused_for_name_and_category_instead_of_renaming_the_product(): void
    {
        $this->imp($this->csv(self::RICE));
        $r = $this->imp($this->csv('RICE,none,none,,,,,,,,,,'));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertSame('Basmati Rice', $this->product('RICE')->name);
        $this->assertSame('Grains', GroceryCategory::find($this->product('RICE')->grocery_category_id)->name);
        $this->assertSame(1, GroceryCategory::count());
    }

    public function test_a_new_discount_is_checked_against_the_price_already_saved(): void
    {
        $this->imp($this->csv(self::RICE));
        $r = $this->imp($this->csv('RICE,,,,,,,450,,,,,'));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertStringContainsString('lower than price', $r['rows'][0]['errors'][0]);
        $this->assertEquals(420, $this->product('RICE')->discount_price);
    }

    public function test_an_update_can_move_a_product_to_another_category_by_name(): void
    {
        $this->imp($this->csv(self::RICE));
        $this->imp($this->csv('RICE,,Staples,,,,,,,,,,'));

        $this->assertSame('Staples', GroceryCategory::find($this->product('RICE')->grocery_category_id)->name);
    }

    // ------------------------------------------------------------------ modes

    public function test_create_only_skips_existing_and_update_only_skips_missing(): void
    {
        $this->imp($this->csv(self::RICE));

        $create = $this->imp($this->csv('RICE,,,,,,999,,,,,,', 'NEW,Salt,Pantry,,kg,1,20,,5,,,,'), 'create_only');
        $this->assertSame(1, $create['summary']['skipped']);
        $this->assertSame(1, $create['summary']['created']);
        $this->assertEquals(450, $this->product('RICE')->price);

        $update = $this->imp($this->csv('RICE,,,,,,460,,,,,,', 'GHOST,Air,Pantry,,kg,1,20,,5,,,,'), 'update_only');
        $this->assertSame(1, $update['summary']['skipped']);
        $this->assertSame(1, $update['summary']['updated']);
        $this->assertNull($this->product('GHOST'));
    }

    public function test_sku_matching_ignores_case(): void
    {
        $this->imp($this->csv(self::RICE));
        $r = $this->imp($this->csv('rice,,,,,,470,,,,,,'));

        $this->assertSame(1, $r['summary']['updated']);
        $this->assertSame(1, GroceryProduct::count());
    }

    // ------------------------------------------------------------------ errors

    public function test_bad_products_are_skipped_and_good_ones_still_saved(): void
    {
        $r = $this->imp($this->csv(
            'OK1,Salt,Pantry,,kg,1,20,,5,,,,',
            'BAD,Sugar,Pantry,,stone,1,20,,5,,,,',
            'OK2,Flour,Pantry,,kg,1,30,,5,,,,',
        ));

        $this->assertSame(2, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['errors']);
        $this->assertTrue($r['applied']);
        $this->assertNotNull($this->product('OK1'));
        $this->assertNotNull($this->product('OK2'));
        $this->assertNull($this->product('BAD'));
        $bad = collect($r['rows'])->firstWhere('key', 'BAD');
        $this->assertSame(3, $bad['line']);
        $this->assertStringContainsString('unit_of_measure', $bad['errors'][0]);
    }

    public function test_a_failed_product_leaves_no_category_behind(): void
    {
        $r = $this->imp($this->csv('BAD,Sugar,Ghost Category,,stone,1,20,,5,,,,'));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertSame(0, GroceryCategory::count());
        $this->assertSame(0, $r['summary']['categories_created']);
    }

    public function test_stop_on_error_writes_nothing_at_all(): void
    {
        $r = $this->imp($this->csv(
            'OK1,Salt,Pantry,,kg,1,20,,5,,,,',
            'BAD,Sugar,Pantry,,kg,-1,20,,5,,,,',
        ), stop: true);

        $this->assertFalse($r['applied']);
        $this->assertSame(0, GroceryProduct::count());
        $this->assertSame(0, GroceryCategory::count());
    }

    public function test_every_required_field_is_enforced_when_creating(): void
    {
        $r = $this->imp($this->csv('NEW,,,,,,,,,,,,'));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertGreaterThanOrEqual(5, count($r['rows'][0]['errors']));
        $this->assertSame(0, GroceryProduct::count());
    }

    public function test_the_same_sku_twice_in_a_file_is_reported_on_the_second_line_only(): void
    {
        $r = $this->imp($this->csv('A,Salt,Pantry,,kg,1,20,,5,,,,', 'a,Salt 2,Pantry,,kg,1,25,,5,,,,'));

        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['errors']);
        $this->assertStringContainsString('line 2', $r['rows'][1]['errors'][0]);
        $this->assertEquals(20, $this->product('A')->price);
    }

    public function test_yes_no_words_and_bad_booleans(): void
    {
        $this->imp($this->csv('A,Salt,Pantry,,kg,1,20,,5,YES,No,TRUE,'));
        $p = $this->product('A');
        $this->assertTrue($p->is_returnable);
        $this->assertFalse($p->is_available);
        $this->assertTrue($p->active);

        $r = $this->imp($this->csv('B,Salt,Pantry,,kg,1,20,,5,maybe,,,'));
        $this->assertSame(1, $r['summary']['errors']);
    }

    // ------------------------------------------------------------------ isolation

    public function test_another_branchs_products_and_categories_are_never_touched(): void
    {
        $this->imp($this->csv(self::RICE), store: $this->other);

        $r = $this->imp($this->csv('RICE,Branch Rice,Grains,,kg,2,99,,3,,,,'), store: $this->store);

        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['categories_created']);
        $this->assertSame('Basmati Rice', $this->product('RICE', $this->other)->name);
        $this->assertSame('Branch Rice', $this->product('RICE', $this->store)->name);
        $this->assertSame(1, GroceryCategory::query()->where('grocery_store_id', $this->other->id)->count());
    }

    // ------------------------------------------------------------------ files

    public function test_csv_xlsx_and_json_of_the_same_data_give_the_same_rows(): void
    {
        $header = explode(',', self::HEADER);
        $row = explode(',', self::RICE);

        $reader = new FileReader;
        $csv = $reader->read($this->file(self::HEADER."\n".self::RICE."\n"), 'csv');

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        foreach ($header as $i => $h) {
            $sheet->setCellValue([$i + 1, 1], $h);
        }
        foreach ($row as $i => $v) {
            // numbers typed as numbers, like a real spreadsheet
            $sheet->setCellValue([$i + 1, 2], is_numeric($v) ? $v + 0 : $v);
        }
        $xlsxPath = $this->file('', 'xlsx');
        (new Xlsx($book))->save($xlsxPath);
        $xlsx = $reader->read($xlsxPath, 'xlsx');

        $json = $reader->read($this->file(json_encode(['products' => [array_combine($header, array_map(fn ($v) => is_numeric($v) ? $v + 0 : $v, $row))]]), 'json'), 'json');

        $this->assertSame($csv['lines'][0][1], $xlsx['lines'][0][1]);
        $this->assertSame($csv['lines'][0][1], $json['lines'][0][1]);
        $this->assertSame('csv', $csv['format']);
        $this->assertSame('xlsx', $xlsx['format']);
        $this->assertSame('json', $json['format']);
    }

    public function test_an_xlsx_upload_imports_end_to_end(): void
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        foreach (explode(',', self::HEADER) as $i => $h) {
            $sheet->setCellValue([$i + 1, 1], $h);
        }
        foreach (explode(',', self::RICE) as $i => $v) {
            $sheet->setCellValue([$i + 1, 2], is_numeric($v) ? $v + 0 : $v);
        }
        $path = $this->file('', 'xlsx');
        (new Xlsx($book))->save($path);

        $r = (new BulkImportRunner)->run(new GroceryProductImportAdapter($this->store), (new FileReader)->read($path, 'xlsx'), 'upsert', true);

        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(40, $this->product('RICE')->stock_qty);
    }

    public function test_a_renamed_file_is_read_as_what_it_is_or_refused(): void
    {
        $reader = new FileReader;

        $this->expectException(ValidationException::class);
        $reader->read($this->file(self::HEADER."\n".self::RICE), 'xlsx');
    }

    public function test_unknown_extensions_empty_files_and_too_many_rows_are_refused(): void
    {
        $reader = new FileReader;
        foreach ([
            fn () => $reader->read($this->file('x', 'exe'), 'exe'),
            fn () => $reader->read($this->file('', 'csv'), 'csv'),
            fn () => $reader->read($this->file($this->csv('a,b,c', 'd,e,f', 'g,h,i')), 'csv', 2),
        ] as $call) {
            try {
                $call();
                $this->fail('expected a refusal');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('file', $e->errors());
            }
        }
    }

    public function test_semicolon_csv_from_regional_excel_is_read(): void
    {
        $r = $this->imp(str_replace(',', ';', $this->csv('A,Salt,Pantry,,kg,1,20,,5,,,,')));

        $this->assertSame(1, $r['summary']['created']);
    }

    public function test_a_file_without_the_sku_column_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->imp("name,price\nSalt,20\n");
    }

    // ------------------------------------------------------------------ pictures

    public function test_picture_links_are_collected_not_fetched_and_none_asks_for_removal(): void
    {
        $adapter = new GroceryProductImportAdapter($this->store);
        $run = fn (string $csv, bool $apply = true) => (new BulkImportRunner)->run($adapter, (new FileReader)->read($this->file($csv), 'csv'), 'upsert', $apply);

        $run($this->csv('A,Salt,Pantry,,kg,1,20,,5,,,,,https://cdn.test/a.png'));
        $pending = $adapter->pendingImages();
        $this->assertSame([['id' => $this->product('A')->id, 'url' => 'https://cdn.test/a.png', 'key' => 'A']], $pending);
        $this->assertSame([], $adapter->pendingImages(), 'handed over once');
        $this->assertNull($this->product('A')->image, 'nothing is downloaded by the adapter');

        $r = $run($this->csv('A,,,,,,,,,,,,,none'));
        $this->assertSame(1, $r['summary']['updated']);
        $this->assertSame(['id' => $this->product('A')->id, 'url' => null, 'key' => 'A'], $adapter->pendingImages()[0]);

        $r = $run($this->csv('A,,,,,,,,,,,,,'));
        $this->assertSame(1, $r['summary']['unchanged']);
        $this->assertSame([], $adapter->pendingImages());
    }

    public function test_the_export_leaves_image_url_blank_so_a_reupload_never_refetches(): void
    {
        $this->imp($this->csv('A,Salt,Pantry,,kg,1,20,,5,,,,,'));
        GroceryProduct::query()->update(['image' => 'abc.png']);

        $csv = $this->body((new TemplateBuilder)->export(new GroceryProductImportAdapter($this->store), 'csv', 'x'));

        $this->assertStringNotContainsString('abc.png', $csv);
        $this->assertStringNotContainsString('http', $csv);
        $r = $this->imp(ltrim($csv, "\xEF\xBB\xBF"));
        $this->assertSame(1, $r['summary']['unchanged']);
    }

    // ------------------------------------------------------------------ templates and export

    private function body(\Symfony\Component\HttpFoundation\StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return ob_get_clean();
    }

    public function test_the_csv_template_lists_every_column_and_a_sample_that_imports(): void
    {
        $adapter = new GroceryProductImportAdapter($this->store);
        $csv = $this->body((new TemplateBuilder)->template($adapter, 'csv', 'x'));

        $this->assertStringContainsString(self::HEADER, $csv);
        $r = $this->imp(ltrim($csv, "\xEF\xBB\xBF"));
        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(0, $r['summary']['errors']);
    }

    public function test_the_xlsx_template_has_data_instructions_and_reference_sheets_and_imports(): void
    {
        $adapter = new GroceryProductImportAdapter($this->store);
        $path = $this->file($this->body((new TemplateBuilder)->template($adapter, 'xlsx', 'x')), 'xlsx');

        $book = IOFactory::load($path);
        $this->assertSame(['Products', 'Instructions', 'Reference'], $book->getSheetNames());
        $this->assertStringContainsString('sku', $this->body((new TemplateBuilder)->template($adapter, 'json', 'x')));

        $r = (new BulkImportRunner)->run($adapter, (new FileReader)->read($path, 'xlsx'), 'upsert', true);
        $this->assertSame(1, $r['summary']['created']);
    }

    public function test_the_json_template_imports(): void
    {
        $adapter = new GroceryProductImportAdapter($this->store);
        $path = $this->file($this->body((new TemplateBuilder)->template($adapter, 'json', 'x')), 'json');

        $r = (new BulkImportRunner)->run($adapter, (new FileReader)->read($path, 'json'), 'upsert', true);
        $this->assertSame(1, $r['summary']['created']);
    }

    public function test_an_exported_catalogue_reimports_as_all_unchanged_in_every_format(): void
    {
        $this->imp($this->csv(self::RICE, 'B,"=HYPERLINK(""http://x"")",Pantry,"+1 deal",pcs,2.5,10,,3,yes,no,yes,4'));

        foreach (['csv', 'xlsx', 'json'] as $format) {
            $adapter = new GroceryProductImportAdapter($this->store);
            $path = $this->file($this->body((new TemplateBuilder)->export($adapter, $format, 'x')), $format);
            $r = (new BulkImportRunner)->run($adapter, (new FileReader)->read($path, $format), 'upsert', true);

            $this->assertSame(2, $r['summary']['unchanged'], "format $format");
            $this->assertSame(0, $r['summary']['errors'], "format $format");
        }
        $this->assertSame('=HYPERLINK("http://x")', $this->product('B')->name);
    }

    public function test_formula_like_text_is_marked_safe_in_a_csv_export(): void
    {
        $this->imp($this->csv('B,"=HYPERLINK(""http://x"")",Pantry,,pcs,2,10,,3,,,,'));
        $csv = $this->body((new TemplateBuilder)->export(new GroceryProductImportAdapter($this->store), 'csv', 'x'));

        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }
}
