<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Services\EcommerceBulkImportService;

/**
 * Seller bulk price/stock update from a CSV: matched by SKU, all or nothing, never below what open orders hold, never
 * another seller's variants, and an exported file can be edited and sent back.
 */
class BulkImportTest extends EcommerceReturnTestCase
{
    private function svc(): EcommerceBulkImportService
    {
        return app(EcommerceBulkImportService::class);
    }

    private function tee(): EcommerceProductVariant
    {
        return EcommerceProductVariant::query()->where('sku', 'like', 'TEE%')->firstOrFail()->fresh();
    }

    private function odd(): EcommerceProductVariant
    {
        return EcommerceProductVariant::query()->where('sku', 'like', 'ODD%')->firstOrFail()->fresh();
    }

    private function imp(string $csv, bool $apply = true): array
    {
        return $this->svc()->run($this->seller, $csv, $apply);
    }

    private function code(string $csv): ?string
    {
        try {
            $this->imp($csv);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $e->errors()['file'][0] ?? null;
        }

        return null;
    }

    private function asSeller(): void
    {
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->seller->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        $this->app->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($this->seller->user_id));
    }

    // ------------------------------------------------------------------ the rules

    public function test_a_dry_run_reports_what_would_change_and_writes_nothing(): void
    {
        $tee = $this->tee();
        $r = $this->imp("sku,price,stock_qty\n{$tee->sku},149.50,77\n", false);

        $this->assertTrue($r['dry_run']);
        $this->assertFalse($r['applied']);
        $this->assertSame(['rows' => 1, 'changed' => 1, 'unchanged' => 0, 'errors' => 0], $r['summary']);
        $this->assertEquals(['price' => ['from' => $tee->price, 'to' => '149.50'], 'stock_qty' => ['from' => $tee->stock_qty, 'to' => 77]], $r['rows'][0]['changes']);
        $this->assertEquals($tee->price, $this->tee()->price);
        $this->assertSame($tee->stock_qty, $this->tee()->stock_qty);
    }

    public function test_apply_writes_price_compare_at_and_stock_and_leaves_blank_cells_alone(): void
    {
        $tee = $this->tee();
        $odd = $this->odd();
        $r = $this->imp("sku,price,compare_at_price,stock_qty\n{$tee->sku},149.50,199,77\n{$odd->sku},,,\n");

        $this->assertTrue($r['applied']);
        $this->assertSame(['rows' => 2, 'changed' => 1, 'unchanged' => 1, 'errors' => 0], $r['summary']);
        $t = $this->tee();
        $this->assertEquals(149.5, (float) $t->price);
        $this->assertEquals(199, (float) $t->compare_at_price);
        $this->assertSame(77, $t->stock_qty);
        $this->assertEquals((float) $odd->price, (float) $this->odd()->price);
        $this->assertSame($odd->stock_qty, $this->odd()->stock_qty);
    }

    public function test_none_clears_the_compare_at_price(): void
    {
        $tee = $this->tee();
        $this->imp("sku,compare_at_price\n{$tee->sku},500\n");
        $this->assertNotNull($this->tee()->compare_at_price);

        $this->imp("sku,compare_at_price\n{$tee->sku},none\n");
        $this->assertNull($this->tee()->compare_at_price);
    }

    public function test_one_bad_row_means_nothing_is_written_and_every_bad_row_is_listed(): void
    {
        $tee = $this->tee();
        $odd = $this->odd();
        $before = [$tee->price, $tee->stock_qty, $odd->stock_qty];

        $r = $this->imp("sku,price,stock_qty\n{$tee->sku},120,60\n{$odd->sku},abc,5\nNOPE-1,10,1\n");

        $this->assertFalse($r['applied']);
        $this->assertFalse($r['dry_run']);
        $this->assertSame(2, $r['summary']['errors']);
        $this->assertSame(['changed', 'error', 'error'], array_column($r['rows'], 'status'));
        $this->assertSame([3, 4], array_column(array_filter($r['rows'], fn ($x) => $x['status'] === 'error'), 'line'));
        $this->assertEquals($before, [$this->tee()->price, $this->tee()->stock_qty, $this->odd()->stock_qty]);
    }

    public function test_stock_cannot_go_below_what_open_orders_hold(): void
    {
        $this->place('cod', 2);                       // holds 2 units of the tee
        $tee = $this->tee();
        $this->assertSame(2, $tee->reserved_qty);

        $r = $this->imp("sku,stock_qty\n{$tee->sku},1\n");
        $this->assertSame('error', $r['rows'][0]['status']);
        $this->assertStringContainsString('held by open orders', $r['rows'][0]['errors'][0]);
        $this->assertSame($tee->stock_qty, $this->tee()->stock_qty);

        $this->assertTrue($this->imp("sku,stock_qty\n{$tee->sku},2\n")['applied']);
    }

    public function test_row_level_checks(): void
    {
        $tee = $this->tee();
        $odd = $this->odd();
        $cases = [
            "sku,price\n{$tee->sku},-5\n" => 'price must be',
            "sku,price\n{$tee->sku},10.999\n" => 'at most 2 decimals',
            "sku,stock_qty\n{$tee->sku},3.5\n" => 'whole number',
            "sku,stock_qty\n{$tee->sku},-1\n" => 'whole number',
            "sku,stock_qty\n{$tee->sku},99999999\n" => 'whole number',
            "sku,price,compare_at_price\n{$tee->sku},100,90\n" => 'not be lower than the price',
            "sku,price\n,10\n" => 'sku is empty',
        ];
        foreach ($cases as $csv => $needle) {
            $r = $this->imp($csv);
            $this->assertFalse($r['applied'], $csv);
            $this->assertStringContainsString($needle, implode(' ', $r['rows'][0]['errors']), $csv);
        }

        // a duplicate sku in one file
        $r = $this->imp("sku,price\n{$tee->sku},10\n{$tee->sku},11\n{$odd->sku},5\n");
        $this->assertStringContainsString('appears twice', $r['rows'][1]['errors'][0]);
        $this->assertFalse($r['applied']);

        // compare-at is checked against the price that will be in force, not the old one
        $this->assertTrue($this->imp("sku,price,compare_at_price\n{$tee->sku},50,60\n")['applied']);
        $this->assertSame('error', $this->imp("sku,price\n{$tee->sku},70\n")['rows'][0]['status']);
    }

    public function test_another_sellers_variants_are_not_found(): void
    {
        $other = $this->makeSeller('Other Shop');
        $foreign = $this->liveProduct($other, 1, 'Mug', 20, ['One' => 4])->variants()->firstOrFail();

        $r = $this->imp("sku,price\n{$foreign->sku},1\n");

        $this->assertSame('error', $r['rows'][0]['status']);
        $this->assertStringContainsString('no variant with this sku', $r['rows'][0]['errors'][0]);
        $this->assertEquals(20, (float) $foreign->fresh()->price);
    }

    public function test_the_file_as_a_whole_is_checked(): void
    {
        $tee = $this->tee();
        $this->assertStringContainsString('empty', (string) $this->code(''));
        $this->assertStringContainsString('"sku"', (string) $this->code("name,price\nTee,1\n"));
        $this->assertStringContainsString('at least one column', (string) $this->code("sku,product\n{$tee->sku},Tee\n"));
        $this->assertStringContainsString('no rows', (string) $this->code("sku,price\n"));
        $this->assertStringContainsString('UTF-8', (string) $this->code("sku,price\n\xFF\xFE,1\n"));
        $this->assertStringContainsString('Too many rows', (string) $this->code("sku,price\n".str_repeat("X,1\n", EcommerceBulkImportService::MAX_ROWS + 1)));
        $this->assertStringContainsString('too large', (string) $this->code("sku,price\n".str_repeat('x', EcommerceBulkImportService::MAX_BYTES)));
    }

    public function test_a_spreadsheet_file_with_a_bom_and_odd_header_case_still_reads(): void
    {
        $tee = $this->tee();
        $r = $this->imp("\xEF\xBB\xBF SKU , Price \r\n{$tee->sku}, 88 \r\n");

        $this->assertTrue($r['applied']);
        $this->assertEquals(88, (float) $this->tee()->price);
    }

    public function test_an_exported_file_goes_back_in_with_no_changes_and_formula_text_survives(): void
    {
        $this->liveProduct($this->seller, 1, '=cmd|calc', 12, ['One' => 3]);
        // a sku that itself starts like a formula must survive the trip through a spreadsheet-safe export
        DB::table('ecommerce_product_variants')->where('id', $this->odd()->id)->update(['sku' => '-ODD-9']);
        $this->asSeller();

        $csv = $this->get('/api/v1/ecommerce/store/catalog/export')->assertOk()->streamedContent();

        $this->assertStringContainsString("'=cmd|calc", $csv);            // neutralised for a spreadsheet
        $this->assertStringContainsString("'-ODD-9", $csv);
        $this->assertStringContainsString('sku,product,variant,price,compare_at_price,stock_qty,reserved_qty', $csv);
        $r = $this->imp($csv);
        $this->assertTrue($r['applied']);
        $this->assertSame(0, $r['summary']['changed']);
        $this->assertSame(0, $r['summary']['errors']);
    }

    public function test_export_holds_only_my_own_catalogue(): void
    {
        $other = $this->makeSeller('Other Shop');
        $this->liveProduct($other, 1, 'Mug', 20, ['One' => 4]);
        $this->asSeller();

        $csv = $this->get('/api/v1/ecommerce/store/catalog/export')->assertOk()->streamedContent();

        $this->assertStringContainsString('TEE', $csv);
        $this->assertStringNotContainsString('MUG', $csv);
    }

    // ------------------------------------------------------------------ over HTTP

    public function test_the_endpoint_previews_then_applies(): void
    {
        $tee = $this->tee();
        $this->asSeller();
        $file = fn () => UploadedFile::fake()->createWithContent('stock.csv', "sku,stock_qty\n{$tee->sku},41\n");

        $preview = $this->post('/api/v1/ecommerce/store/catalog/import', ['file' => $file()], ['Accept' => 'application/json'])->assertOk();
        $this->assertTrue($preview->json('data.dry_run'));
        $this->assertSame($tee->stock_qty, $this->tee()->stock_qty);

        $done = $this->post('/api/v1/ecommerce/store/catalog/import', ['file' => $file(), 'apply' => true], ['Accept' => 'application/json'])->assertOk();
        $this->assertTrue($done->json('data.applied'));
        $this->assertSame(41, $this->tee()->stock_qty);
    }

    public function test_an_unreadable_file_is_a_422_with_a_reason(): void
    {
        $this->asSeller();
        $res = $this->post('/api/v1/ecommerce/store/catalog/import', ['file' => UploadedFile::fake()->createWithContent('x.csv', "name,price\nTee,1\n")], ['Accept' => 'application/json']);

        $res->assertStatus(422);
        $this->assertStringContainsString('"sku"', $res->json('errors.file.0'));
    }

    public function test_customers_and_order_staff_cannot_import_or_export(): void
    {
        $file = UploadedFile::fake()->createWithContent('x.csv', "sku,price\nA,1\n");
        Sanctum::actingAs($this->user);
        $this->post('/api/v1/ecommerce/store/catalog/import', ['file' => $file, 'apply' => true], ['Accept' => 'application/json'])->assertForbidden();
        $this->get('/api/v1/ecommerce/store/catalog/export')->assertForbidden();

        $this->asSeller();
        $owner = EcommerceStoreOwner::query()->where('user_id', $this->seller->user_id)->firstOrFail();
        $staffUser = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Olly', 'mobile' => '8'.random_int(1000000, 9999999)]));
        $staffId = DB::table('ecommerce_store_staff')->insertGetId(['ecommerce_store_owner_id' => $owner->id, 'user_id' => $staffUser->id, 'role' => 'orders_staff', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ecommerce_store_staff_branches')->insert(['ecommerce_store_staff_id' => $staffId, 'ecommerce_store_id' => $this->seller->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->app->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        Sanctum::actingAs($staffUser);
        $this->post('/api/v1/ecommerce/store/catalog/import', ['file' => UploadedFile::fake()->createWithContent('x.csv', "sku,price\nA,1\n"), 'apply' => true], ['Accept' => 'application/json'])->assertForbidden();
        $this->get('/api/v1/ecommerce/store/catalog/export')->assertForbidden();
    }

    // ------------------------------------------------------------------ the earnings statement

    public function test_the_statement_csv_is_the_sellers_own_lines_in_range(): void
    {
        $this->delivered();
        $other = $this->makeSeller('Other Shop');
        DB::table('ecommerce_seller_ledger')->insert([
            'ecommerce_store_id' => $other->id, 'type' => 'sale', 'amount' => 999, 'note' => 'THEIRS', 'idempotency_key' => 'x-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->asSeller();

        $csv = $this->get('/api/v1/ecommerce/store/earnings/export')->assertOk()->streamedContent();

        $this->assertStringContainsString('date,type,note,amount,status,available_from', $csv);
        $this->assertStringContainsString('sale', $csv);
        $this->assertStringNotContainsString('THEIRS', $csv);
        $this->get('/api/v1/ecommerce/store/earnings/export?from=2020-01-01&to=2020-01-02')->assertOk();
        $this->getJson('/api/v1/ecommerce/store/earnings/export?from=2020-01-01&to=2026-01-01')->assertStatus(422);
        $this->assertStringNotContainsString('sale', $this->get('/api/v1/ecommerce/store/earnings/export?from=2020-01-01&to=2020-01-02')->streamedContent());
    }
}
