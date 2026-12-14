<?php

namespace Tests\Feature\Pharmacy;

use App\Support\BulkImport\BulkImportRunner;
use App\Support\BulkImport\FileReader;
use App\Support\BulkImport\TemplateBuilder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\Models\PharmacyCategory;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Services\PharmacyProductImportAdapter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Pharmacy bulk product upload. The shared rules (SKU matching, categories by name, preview, partial failure) are
 * covered in depth by the Grocery test on the same base class; this checks what Pharmacy adds: the medicine fields,
 * the prescription flag, pharmacy units, and that nothing leaks between branches.
 */
class BulkImportTest extends TestCase
{
    private PharmacyStore $store;

    private PharmacyStore $other;

    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('pharmacy_stores', function ($t) {
            $t->increments('id');
            $t->string('name');
            $t->string('slug')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('pharmacy_categories', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('pharmacy_store_id')->nullable();
            $t->string('name');
            $t->string('image')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('pharmacy_products', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('pharmacy_category_id')->nullable();
            $t->unsignedInteger('pharmacy_store_id');
            $t->string('sku')->nullable();
            $t->string('name');
            $t->string('generic_name')->nullable();
            $t->string('manufacturer')->nullable();
            $t->string('strength')->nullable();
            $t->string('dosage_form')->nullable();
            $t->string('pack_size')->nullable();
            $t->text('description')->nullable();
            $t->string('image')->nullable();
            $t->string('unit_of_measure')->nullable();
            $t->decimal('unit_value', 10, 2)->default(1);
            $t->decimal('price', 10, 2)->default(0);
            $t->decimal('discount_price', 10, 2)->nullable();
            $t->integer('stock_qty')->default(10);
            $t->boolean('requires_prescription')->default(false);
            $t->boolean('is_returnable')->default(true);
            $t->boolean('is_available')->default(true);
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->softDeletes();
            $t->timestamps();
        });

        $this->store = PharmacyStore::unguarded(fn () => PharmacyStore::create(['name' => 'Main']));
        $this->other = PharmacyStore::unguarded(fn () => PharmacyStore::create(['name' => 'Other']));
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private const HEADER = 'sku,name,category,description,generic_name,manufacturer,strength,dosage_form,pack_size,unit_of_measure,unit_value,price,discount_price,stock_qty,requires_prescription,is_returnable,is_available,active,sort_order,image_url,image_file';

    private const PARA = 'PARA,Paracetamol 500,Pain relief,For fever,Paracetamol,Acme Pharma,500 mg,Tablet,15 tablets,strip,1,30,27,100,no,no,yes,yes,0,,';

    private function file(string $content, string $ext = 'csv'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bulk').'.'.$ext;
        file_put_contents($path, $content);

        return $this->tmp[] = $path;
    }

    private function imp(string $csv, string $mode = 'upsert', bool $apply = true, ?PharmacyStore $store = null): array
    {
        $table = (new FileReader)->read($this->file($csv), 'csv');

        return (new BulkImportRunner)->run(new PharmacyProductImportAdapter($store ?? $this->store), $table, $mode, $apply);
    }

    private function csv(string ...$rows): string
    {
        return self::HEADER."\n".implode("\n", $rows)."\n";
    }

    private function product(string $sku, ?PharmacyStore $store = null): ?PharmacyProduct
    {
        return PharmacyProduct::query()->where('pharmacy_store_id', ($store ?? $this->store)->id)->where('sku', $sku)->first();
    }

    private function body(\Symfony\Component\HttpFoundation\StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return ob_get_clean();
    }

    public function test_it_creates_a_medicine_with_all_its_pharmacy_fields(): void
    {
        $r = $this->imp($this->csv(self::PARA));

        $this->assertSame(1, $r['summary']['created']);
        $p = $this->product('PARA');
        $this->assertSame('Paracetamol', $p->generic_name);
        $this->assertSame('Acme Pharma', $p->manufacturer);
        $this->assertSame('500 mg', $p->strength);
        $this->assertSame('Tablet', $p->dosage_form);
        $this->assertSame('15 tablets', $p->pack_size);
        $this->assertSame('strip', $p->unit_of_measure);
        $this->assertFalse($p->requires_prescription);
        $this->assertSame('Pain relief', PharmacyCategory::find($p->pharmacy_category_id)->name);
    }

    public function test_requires_prescription_is_read_and_defaults_to_no(): void
    {
        $this->imp($this->csv(
            'RX,Amoxicillin,Antibiotics,,,,,,,pack,1,80,,20,YES,,,,',
            'OTC,Cough drops,Cold,,,,,,,pack,1,10,,20,,,,,',
        ));

        $this->assertTrue($this->product('RX')->requires_prescription);
        $this->assertFalse($this->product('OTC')->requires_prescription);
    }

    public function test_the_prescription_flag_can_be_flipped_by_an_update_and_blank_keeps_it(): void
    {
        $this->imp($this->csv('RX,Amoxicillin,Antibiotics,,,,,,,pack,1,80,,20,yes,,,,'));
        $this->imp($this->csv('RX,,,,,,,,,,,85,,,,,,,'));
        $this->assertTrue($this->product('RX')->requires_prescription);
        $this->assertEquals(85, $this->product('RX')->price);

        $this->imp($this->csv('RX,,,,,,,,,,,,,,no,,,,'));
        $this->assertFalse($this->product('RX')->requires_prescription);
    }

    public function test_pharmacy_units_are_accepted_and_grocery_only_words_rejected_as_unknown(): void
    {
        $r = $this->imp($this->csv(
            'A,Syrup,Cold,,,,,,,bottle,1,50,,5,,,,,',
            'B,Cream,Skin,,,,,,,tube,1,60,,5,,,,,',
            'C,Thing,Skin,,,,,,,bunch,1,60,,5,,,,,',
        ));

        $this->assertSame(2, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['errors']);
        $this->assertNull($this->product('C'));
    }

    public function test_none_clears_the_optional_medicine_fields(): void
    {
        $this->imp($this->csv(self::PARA));
        $this->imp($this->csv('PARA,,,,none,none,,none,none,,,,,,,,,,'));
        $p = $this->product('PARA');

        $this->assertNull($p->generic_name);
        $this->assertNull($p->manufacturer);
        $this->assertNull($p->dosage_form);
        $this->assertNull($p->pack_size);
        $this->assertSame('500 mg', $p->strength);
    }

    public function test_none_does_not_clear_required_fields(): void
    {
        $this->imp($this->csv(self::PARA));
        $r = $this->imp($this->csv('PARA,none,,,,,,,,,,,,,,,,,'));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertSame('Paracetamol 500', $this->product('PARA')->name);
    }

    public function test_over_long_medicine_text_is_an_error_for_that_product_only(): void
    {
        $r = $this->imp($this->csv(
            'LONG,Drug,Cat,,'.str_repeat('x', 300).',,,,,pack,1,5,,5,,,,,',
            'FINE,Drug 2,Cat,,,,,,,pack,1,5,,5,,,,,',
        ));

        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['errors']);
        $this->assertStringContainsString('generic_name', $r['rows'][0]['errors'][0]);
    }

    public function test_preview_writes_nothing_and_a_branch_never_touches_another(): void
    {
        $this->imp($this->csv(self::PARA), store: $this->other);

        $preview = $this->imp($this->csv(self::PARA), apply: false);
        $this->assertSame(1, $preview['summary']['created']);
        $this->assertSame(0, PharmacyProduct::query()->where('pharmacy_store_id', $this->store->id)->count());

        $this->imp($this->csv('PARA,Mine,Pain relief,,,,,,,strip,1,99,,5,,,,,'));
        $this->assertSame('Paracetamol 500', $this->product('PARA', $this->other)->name);
        $this->assertSame('Mine', $this->product('PARA')->name);
        $this->assertSame(1, PharmacyCategory::query()->where('pharmacy_store_id', $this->other->id)->count());
    }

    public function test_every_template_has_the_pharmacy_columns_and_its_sample_imports(): void
    {
        $adapter = new PharmacyProductImportAdapter($this->store);
        $builder = new TemplateBuilder;

        $csv = $this->body($builder->template($adapter, 'csv', 'x'));
        $this->assertStringContainsString(self::HEADER, $csv);

        $xlsx = $this->file($this->body($builder->template($adapter, 'xlsx', 'x')), 'xlsx');
        $this->assertSame(['Products', 'Instructions', 'Reference'], IOFactory::load($xlsx)->getSheetNames());
        $json = $this->file($this->body($builder->template($adapter, 'json', 'x')), 'json');

        foreach ([[$xlsx, 'xlsx'], [$json, 'json']] as [$path, $ext]) {
            $r = (new BulkImportRunner)->run(new PharmacyProductImportAdapter($this->store), (new FileReader)->read($path, $ext), 'upsert', false);
            $this->assertSame(1, $r['summary']['created'], $ext);
            $this->assertSame(0, $r['summary']['errors'], $ext);
        }
        $r = $this->imp(ltrim($csv, "\xEF\xBB\xBF"), apply: false);
        $this->assertSame(0, $r['summary']['errors']);
    }

    public function test_an_exported_catalogue_reimports_as_all_unchanged_in_every_format(): void
    {
        $this->imp($this->csv(
            self::PARA,
            'RX,Amoxicillin,Antibiotics,"=cmd|x",Amoxicillin,Acme,250 mg,Capsule,10,pack,1,80,,20,yes,yes,no,yes,3',
        ));

        foreach (['csv', 'xlsx', 'json'] as $format) {
            $adapter = new PharmacyProductImportAdapter($this->store);
            $path = $this->file($this->body((new TemplateBuilder)->export($adapter, $format, 'x')), $format);
            $r = (new BulkImportRunner)->run($adapter, (new FileReader)->read($path, $format), 'upsert', true);

            $this->assertSame(2, $r['summary']['unchanged'], "format $format");
            $this->assertSame(0, $r['summary']['errors'], "format $format");
        }
        $this->assertSame('=cmd|x', $this->product('RX')->description);
        $this->assertTrue($this->product('RX')->requires_prescription);
    }

    public function test_the_export_writes_yes_and_no_not_1_and_0(): void
    {
        $this->imp($this->csv('RX,Amoxicillin,Antibiotics,,,,,,,pack,1,80,,20,yes,no,yes,yes,0'));
        $csv = $this->body((new TemplateBuilder)->export(new PharmacyProductImportAdapter($this->store), 'csv', 'x'));

        $this->assertStringContainsString(',yes,no,yes,yes,0', $csv);
    }

    public function test_picture_links_work_for_pharmacy_products_and_none_removes(): void
    {
        $adapter = new PharmacyProductImportAdapter($this->store);
        $run = fn (string $csv) => (new BulkImportRunner)->run($adapter, (new FileReader)->read($this->file($csv), 'csv'), 'upsert', true);

        $run($this->csv('A,Syrup,Cold,,,,,,,bottle,1,50,,5,,,,,,https://cdn.test/a.png'));
        $this->assertSame('https://cdn.test/a.png', $adapter->pendingImages()[0]['url']);
        $this->assertSame(1, $run($this->csv('A,,,,,,,,,,,,,,,,,,,none'))['summary']['updated']);
        $this->assertNull($adapter->pendingImages()[0]['url']);
        $this->assertSame('uploads/pharmacy/products', $adapter->imageDirectory());
    }

    public function test_a_file_without_the_sku_column_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->imp("name,price\nX,5\n");
    }
}
