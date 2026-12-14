<?php

namespace Tests\Feature\BulkImport;

use App\Http\Controllers\Concerns\ServesBulkImport;
use App\Jobs\ProcessBulkImportJob;
use App\Models\BulkImportBatch;
use App\Support\BulkImport\BulkImportRegistry;
use App\Support\BulkImport\BulkImportRunner;
use App\Support\BulkImport\BulkImportService;
use App\Support\BulkImport\FileReader;
use App\Support\BulkImport\ImageFetcher;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Grocery\Models\GroceryCategory;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Services\GroceryProductImportAdapter;
use Tests\TestCase;

/** Stands in for a module controller: sign-in is the caller's job, the trait does the rest for one fixed branch. */
class StubImportController extends Controller
{
    use ServesBulkImport;

    public static int $storeId = 1;

    public function template(Request $r)
    {
        return $this->bulkTemplate($r, 'grocery', self::$storeId, 'stub');
    }

    public function start(Request $r)
    {
        return $this->bulkStart($r, 'grocery', self::$storeId, 7, 'store');
    }

    public function history()
    {
        return $this->bulkHistory('grocery', self::$storeId);
    }

    public function show(int $id)
    {
        return $this->bulkShow('grocery', self::$storeId, $id);
    }

    public function confirm(int $id)
    {
        return $this->bulkConfirm('grocery', self::$storeId, $id);
    }

    public function report(int $id)
    {
        return $this->bulkReport('grocery', self::$storeId, $id);
    }
}

/**
 * The upload lifecycle shared by every module: stored file, preview, one-shot confirm, queue vs inline, chunked saving
 * with progress, picture downloads, the problem report, and who may see which batch.
 */
class BatchFlowTest extends TestCase
{
    private GroceryStore $store;

    private GroceryStore $other;

    private const HEADER = 'sku,name,category,description,unit_of_measure,unit_value,price,discount_price,stock_qty,is_returnable,is_available,active,sort_order,image_url,image_file';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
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
        (require base_path('database/migrations/2026_10_29_000001_create_bulk_import_batches_table.php'))->up();
        (require base_path('database/migrations/2026_10_29_000002_add_pictures_zip_to_bulk_import_batches.php'))->up();

        $this->store = GroceryStore::unguarded(fn () => GroceryStore::create(['name' => 'Main']));
        $this->other = GroceryStore::unguarded(fn () => GroceryStore::create(['name' => 'Other']));
        BulkImportRegistry::register('grocery', fn (int $id) => new GroceryProductImportAdapter(GroceryStore::findOrFail($id)));

        // Pictures: a public-looking address for every host, and a fake web.
        $this->app->bind(ImageFetcher::class, fn () => new ImageFetcher(fn (string $host) => $host === 'intranet.test' ? ['10.0.0.5'] : ['93.184.216.34']));
    }

    private function svc(): BulkImportService
    {
        return app(BulkImportService::class);
    }

    private function upload(string $csv, string $name = 'products.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $csv);
    }

    private function csv(string ...$rows): string
    {
        return self::HEADER."\n".implode("\n", $rows)."\n";
    }

    private function row(string $sku, string $extra = '', string $file = ''): string
    {
        return "$sku,Product $sku,Aisle,,kg,1,10,,5,,,,,$extra,$file";
    }

    /** @param array<string, string> $files zip path => bytes */
    private function zipOf(array $files, bool $store = false): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pics').'.zip';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
            if ($store) {
                $zip->setCompressionName($name, \ZipArchive::CM_STORE);
            }
        }
        $zip->close();
        $upload = UploadedFile::fake()->createWithContent('pictures.zip', file_get_contents($path));
        @unlink($path);

        return $upload;
    }

    private function startWithZip(string $csv, UploadedFile $zip, string $mode = 'upsert'): BulkImportBatch
    {
        return $this->svc()->start('grocery', $this->store->id, 9, 'store', $this->upload($csv), $mode, false, $zip);
    }

    private function start(string $csv, string $mode = 'upsert', bool $stop = false, ?GroceryStore $store = null): BulkImportBatch
    {
        return $this->svc()->start('grocery', ($store ?? $this->store)->id, 9, 'store', $this->upload($csv), $mode, $stop);
    }

    private function product(string $sku): ?GroceryProduct
    {
        return GroceryProduct::query()->where('grocery_store_id', $this->store->id)->where('sku', $sku)->first();
    }

    /** A CSV above the inline-size threshold, so it goes to the queue. */
    private function bigCsv(int $products, string $prefix = 'P'): string
    {
        $rows = [];
        for ($i = 1; $i <= $products; $i++) {
            $rows[] = "$prefix$i,Product $i,Aisle ".($i % 5).','.str_repeat('x', 300).",kg,1,10,,5,,,,,";
        }

        return $this->csv(...$rows);
    }

    // ------------------------------------------------------------------ lifecycle

    public function test_a_small_file_is_checked_during_the_request_and_nothing_is_saved_yet(): void
    {
        $b = $this->start($this->csv($this->row('A'), $this->row('B')));

        $this->assertSame('previewed', $b->status);
        $this->assertSame(2, $b->summary['created']);
        $this->assertSame(0, GroceryProduct::count());
        $this->assertSame(0, GroceryCategory::count());
        $this->assertTrue(Storage::disk('local')->exists($b->file_path), 'file kept for the confirm step');
        $this->assertFalse($b->present()['has_report']);
        $this->assertSame('store', $b->actor);
        $this->assertSame(9, $b->user_id);
    }

    public function test_confirming_saves_it_drops_the_file_and_cannot_be_repeated(): void
    {
        $b = $this->start($this->csv($this->row('A'), $this->row('B')));
        $path = $b->file_path;

        $b = $this->svc()->confirm($b);

        $this->assertSame('completed', $b->status);
        $this->assertSame(2, GroceryProduct::count());
        $this->assertSame(2, $b->progress_done);
        $this->assertSame(2, $b->progress_total);
        $this->assertNull($b->file_path);
        Storage::disk('local')->assertMissing($path);

        $this->expectException(ValidationException::class);
        $this->svc()->confirm($b);
    }

    public function test_a_second_confirm_while_the_first_is_queued_is_refused(): void
    {
        $b = $this->start($this->bigCsv(250));
        Queue::fake();
        $this->svc()->process($b->id, false);
        $b->refresh();
        $this->assertSame('previewed', $b->status);

        $this->svc()->confirm($b);
        $this->assertSame('confirmed', $b->fresh()->status);
        Queue::assertPushed(ProcessBulkImportJob::class, 1);

        $this->expectException(ValidationException::class);
        $this->svc()->confirm($b->fresh());
    }

    public function test_there_is_nothing_to_confirm_when_the_file_changes_nothing(): void
    {
        $this->svc()->confirm($this->start($this->csv($this->row('A'))));
        $again = $this->start($this->csv($this->row('A')));

        $this->assertSame(1, $again->summary['unchanged']);
        $this->expectException(ValidationException::class);
        $this->svc()->confirm($again);
    }

    public function test_a_big_file_goes_to_the_queue_and_is_processed_there(): void
    {
        Queue::fake();
        $b = $this->start($this->bigCsv(450));

        $this->assertSame('queued', $b->status);
        Queue::assertPushed(ProcessBulkImportJob::class, fn ($job) => $job->batchId === $b->id && $job->apply === false && $job->connection !== 'sync');
        $this->assertSame(0, GroceryProduct::count());

        $this->svc()->process($b->id, false);
        $b->refresh();
        $this->assertSame('previewed', $b->status);
        $this->assertSame(450, $b->summary['created']);
        $this->assertLessThan(450, count($b->rows), 'only a sample of rows is stored on the batch');
        $this->assertSame(450 - count($b->rows), $b->summary['rows_hidden']);

        $this->svc()->confirm($b);
        Queue::assertPushed(ProcessBulkImportJob::class, fn ($job) => $job->apply === true && $job->connection !== 'sync');
        $this->svc()->process($b->id, true);

        $b->refresh();
        $this->assertSame('completed', $b->status);
        $this->assertSame(450, GroceryProduct::count());
        $this->assertSame(450, $b->progress_done);
    }

    public function test_a_small_file_never_waits_for_a_worker(): void
    {
        Queue::fake();
        $b = $this->start($this->csv($this->row('A')));

        Queue::assertPushed(ProcessBulkImportJob::class, fn ($job) => $job->connection === 'sync');
        $this->assertSame('queued', $b->status, 'under a fake queue the sync job is only recorded; in real life it ran inline');
    }

    public function test_two_confirms_racing_on_a_stale_copy_save_once(): void
    {
        $b = $this->start($this->csv($this->row('A')));
        $stale = BulkImportBatch::find($b->id);

        $this->svc()->confirm($b);
        $this->assertSame(1, GroceryProduct::count());

        try {
            $this->svc()->confirm($stale);
            $this->fail('the second confirm should be refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('batch', $e->errors());
        }
        $this->assertSame(1, GroceryProduct::count());
    }

    public function test_processing_a_batch_twice_does_nothing_the_second_time(): void
    {
        $b = $this->start($this->csv($this->row('A')));
        $before = $b->fresh()->only(['status', 'finished_at']);

        $this->svc()->process($b->id, false);

        $this->assertEquals($before, $b->fresh()->only(['status', 'finished_at']));
        $this->svc()->process(999999, true);
        $this->addToAssertionCount(1);
    }

    public function test_an_unreadable_file_fails_the_batch_with_a_plain_message_and_removes_the_file(): void
    {
        $b = $this->start("name,price\nSalt,5\n");

        $this->assertSame('failed', $b->status);
        $this->assertStringContainsString('"sku" column', $b->error);
        $this->assertNull($b->file_path);
    }

    public function test_a_crash_while_processing_fails_the_batch_cleanly(): void
    {
        BulkImportRegistry::register('grocery', fn () => throw new \RuntimeException('database gone'));
        $b = $this->start($this->csv($this->row('A')));

        $this->assertSame('failed', $b->status);
        $this->assertStringNotContainsString('database gone', $b->error, 'internal details are not shown');
    }

    public function test_a_killed_worker_marks_the_batch_failed_but_leaves_finished_ones_alone(): void
    {
        $running = BulkImportBatch::create(['module' => 'grocery', 'store_id' => 1, 'original_name' => 'x.csv', 'mode' => 'upsert', 'status' => 'importing']);
        $done = BulkImportBatch::create(['module' => 'grocery', 'store_id' => 1, 'original_name' => 'y.csv', 'mode' => 'upsert', 'status' => 'completed']);

        $this->svc()->markStalled($running->id, 'timed out');
        $this->svc()->markStalled($done->id, 'timed out');

        $this->assertSame('failed', $running->fresh()->status);
        $this->assertSame('completed', $done->fresh()->status);
    }

    public function test_bad_uploads_are_refused_before_anything_is_stored(): void
    {
        foreach ([
            fn () => $this->svc()->start('grocery', 1, 1, 'store', UploadedFile::fake()->createWithContent('x.exe', 'a'), 'upsert', false),
            fn () => $this->svc()->start('grocery', 1, 1, 'store', $this->upload('a'), 'sideways', false),
            fn () => $this->svc()->start('nonesuch', 1, 1, 'store', $this->upload('a'), 'upsert', false),
        ] as $call) {
            try {
                $call();
                $this->fail('expected a refusal');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, BulkImportBatch::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // ------------------------------------------------------------------ chunked saving

    public function test_saving_happens_a_chunk_at_a_time_and_reports_progress(): void
    {
        $table = (new FileReader)->read($this->tmp($this->bigCsv(450)), 'csv');
        $seen = [];

        $r = (new BulkImportRunner)->run(new GroceryProductImportAdapter($this->store), $table, 'upsert', true, false, function ($done, $total) use (&$seen) {
            $seen[] = [$done, $total, GroceryProduct::count()];
        });

        $this->assertSame([[200, 450, 200], [400, 450, 400], [450, 450, 450]], $seen, 'each chunk is committed before the next starts');
        $this->assertSame(450, $r['summary']['created']);
    }

    public function test_a_failure_part_way_keeps_the_finished_chunks_and_a_rerun_picks_up_cleanly(): void
    {
        $table = (new FileReader)->read($this->tmp($this->bigCsv(450)), 'csv');
        $boom = new class($this->store) extends GroceryProductImportAdapter
        {
            public function apply(array $unit, string $mode): array
            {
                if ($unit['key'] === 'P250') {
                    throw new \RuntimeException('disk full');
                }

                return parent::apply($unit, $mode);
            }
        };

        try {
            (new BulkImportRunner)->run($boom, $table, 'upsert', true);
            $this->fail('expected the failure');
        } catch (\RuntimeException) {
        }
        $this->assertSame(200, GroceryProduct::count(), 'the first chunk stays saved, the failing chunk is rolled back');

        $r = (new BulkImportRunner)->run(new GroceryProductImportAdapter($this->store), $table, 'upsert', true);
        $this->assertSame(250, $r['summary']['created']);
        $this->assertSame(200, $r['summary']['unchanged']);
        $this->assertSame(450, GroceryProduct::count());
    }

    public function test_stop_on_error_saves_nothing_and_says_why(): void
    {
        $b = $this->start($this->csv($this->row('A'), 'BAD,Bad,Aisle,,stone,1,10,,5,,,,,'), stop: true);
        $this->assertSame('previewed', $b->status);

        $b = $this->svc()->confirm($b);

        $this->assertSame('failed', $b->status);
        $this->assertStringContainsString('Nothing was saved', $b->error);
        $this->assertSame(0, GroceryProduct::count());
        $this->assertNull($b->file_path);
    }

    // ------------------------------------------------------------------ report

    public function test_the_problem_report_lists_errors_and_skips_and_is_safe_for_spreadsheets(): void
    {
        $this->svc()->confirm($this->start($this->csv($this->row('OLD'))));
        $b = $this->start($this->csv($this->row('OLD'), $this->row('NEW'), '=EVIL,Bad,Aisle,,stone,1,10,,5,,,,,'), 'create_only');

        $this->assertTrue($b->present()['has_report']);
        $csv = Storage::disk('local')->get($b->report_path);
        $this->assertStringContainsString('line,item,result,details', $csv);
        $this->assertStringContainsString('OLD,skipped,"Already exists', $csv);
        $this->assertStringContainsString("'=EVIL,\"not imported\"", $csv);
        $this->assertStringNotContainsString('NEW', $csv, 'good rows are not in the problem list');
    }

    // ------------------------------------------------------------------ pictures

    private function fakeWeb(): void
    {
        Http::fake([
            'cdn.test/rice.png' => fn () => Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png']), // fresh body each call, like a real server
            'cdn.test/notimage' => Http::response('<html>hello</html>', 200),
            'cdn.test/missing.png' => Http::response('', 404),
            'cdn.test/huge.png' => Http::response('x', 200, ['Content-Length' => 3_000_000]),
            'cdn.test/streamed-huge.png' => fn () => Http::response(str_repeat('x', 2_200_000), 200),
        ]);
    }

    public function test_a_picture_url_is_downloaded_after_the_import_and_stored_like_an_uploaded_one(): void
    {
        $this->fakeWeb();
        $b = $this->svc()->confirm($this->start($this->csv($this->row('A', 'https://cdn.test/rice.png'))));

        $p = $this->product('A');
        $this->assertSame('completed', $b->status);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.png$/', $p->image);
        Storage::disk('local')->assertExists('uploads/grocery/products/'.$p->image);
        $this->assertSame([], $b->warnings);
    }

    public function test_a_preview_never_downloads_anything(): void
    {
        $this->fakeWeb();
        $this->start($this->csv($this->row('A', 'https://cdn.test/rice.png')));

        Http::assertNothingSent();
    }

    public function test_a_bad_picture_is_a_warning_not_a_failure_and_appears_in_the_report(): void
    {
        $this->fakeWeb();
        $b = $this->svc()->confirm($this->start($this->csv(
            $this->row('A', 'https://cdn.test/notimage'),
            $this->row('B', 'https://cdn.test/missing.png'),
            $this->row('C', 'https://cdn.test/huge.png'),
            $this->row('D', 'https://intranet.test/logo.png'),
            $this->row('E', 'https://cdn.test/rice.png'),
        )));

        $this->assertSame('completed', $b->status);
        $this->assertSame(5, GroceryProduct::count(), 'every product is saved');
        $this->assertCount(4, $b->warnings);
        $this->assertNull($this->product('A')->image);
        $this->assertNotNull($this->product('E')->image);
        $this->assertStringContainsString('not a public website', collect($b->warnings)->firstWhere('key', 'D')['message']);
        $this->assertStringContainsString('saved, image missing', Storage::disk('local')->get($b->report_path));
    }

    public function test_a_body_over_the_cap_is_refused_even_when_the_server_does_not_say_how_big_it_is(): void
    {
        $this->fakeWeb();
        $b = $this->svc()->confirm($this->start($this->csv($this->row('A', 'https://cdn.test/streamed-huge.png'))));

        $this->assertCount(1, $b->warnings);
        $this->assertStringContainsString('larger than 2 MB', $b->warnings[0]['message']);
        $this->assertNull($this->product('A')->image);
        $this->assertNotNull($this->product('A'), 'the product itself is saved');
    }

    public function test_a_new_picture_replaces_the_old_file_and_none_removes_it(): void
    {
        $this->fakeWeb();
        $this->svc()->confirm($this->start($this->csv($this->row('A', 'https://cdn.test/rice.png'))));
        $first = $this->product('A')->image;

        $this->svc()->confirm($this->start($this->csv($this->row('A', 'https://cdn.test/rice.png'))));
        $second = $this->product('A')->image;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing('uploads/grocery/products/'.$first);
        Storage::disk('local')->assertExists('uploads/grocery/products/'.$second);

        $this->svc()->confirm($this->start($this->csv($this->row('A', 'none'))));
        $this->assertNull($this->product('A')->image);
        Storage::disk('local')->assertMissing('uploads/grocery/products/'.$second);
    }

    public function test_a_blank_picture_cell_keeps_the_picture_and_the_file_is_otherwise_unchanged(): void
    {
        $this->fakeWeb();
        $this->svc()->confirm($this->start($this->csv($this->row('A', 'https://cdn.test/rice.png'))));
        $image = $this->product('A')->image;

        $again = $this->start($this->csv($this->row('A')));

        $this->assertSame(1, $again->summary['unchanged']);
        $this->assertSame($image, $this->product('A')->image);
    }

    public function test_a_malformed_picture_link_is_a_row_error(): void
    {
        $b = $this->start($this->csv($this->row('A', 'ftp://cdn.test/x.png'), $this->row('B', 'not a url')));

        $this->assertSame(2, $b->summary['errors']);
    }

    public function test_the_fetcher_refuses_internal_addresses_odd_ports_and_redirects_into_them(): void
    {
        Http::fake([
            'public.test/redir' => Http::response('', 302, ['Location' => 'http://127.0.0.1/secret.png']),
            'public.test/loop' => Http::response('', 302, ['Location' => '/loop']),
        ]);
        $fetcher = new ImageFetcher(fn ($host) => $host === 'localhost' ? ['127.0.0.1'] : ($host === 'intranet.test' ? ['10.0.0.5'] : ['93.184.216.34']));

        foreach ([
            'http://127.0.0.1/a.png' => 'not a public',
            'http://[::1]/a.png' => 'not a public',
            'http://169.254.169.254/latest/meta-data' => 'not a public',
            'http://localhost/a.png' => 'not a public',
            'http://intranet.test/a.png' => 'not a public',
            'https://public.test:8443/a.png' => 'standard web ports',
            'file:///etc/passwd' => 'plain http',
            'http://user:pw@public.test/a.png' => 'plain http',
            'http://public.test/redir' => 'not a public',
            'http://public.test/loop' => 'too many redirects',
        ] as $url => $expected) {
            try {
                $fetcher->fetch($url);
                $this->fail("fetched $url");
            } catch (\App\Support\BulkImport\ImageFetchException $e) {
                $this->assertStringContainsString($expected, $e->getMessage(), $url);
            }
        }
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '127.0.0.1') || str_contains($r->url(), '169.254'));
    }

    // ------------------------------------------------------------------ pictures from a ZIP

    private function png(): string
    {
        return PictureArchiveTest::png();
    }

    public function test_zip_pictures_match_by_sku_are_previewed_and_attached_on_confirm(): void
    {
        $zip = $this->zipOf(['photos/a.PNG' => $this->png(), 'B.jpg' => PictureArchiveTest::jpg(), 'stray.png' => $this->png()]);
        $b = $this->startWithZip($this->csv($this->row('A'), $this->row('B'), $this->row('C')), $zip);

        $this->assertSame('previewed', $b->status);
        $this->assertSame(3, $b->summary['pictures_in_zip']);
        $this->assertSame(2, $b->summary['pictures_matched']);
        $this->assertSame(1, $b->summary['pictures_unmatched']);
        $this->assertSame(['stray.png'], $b->summary['unmatched_pictures']);
        $this->assertSame('pictures.zip', $b->zip_name);
        $this->assertSame([], Storage::disk('local')->allFiles('uploads'), 'a preview stores no pictures');
        $this->assertSame(0, GroceryProduct::count());

        $zipPath = $b->zip_path;
        Storage::disk('local')->assertExists($zipPath);
        $b = $this->svc()->confirm($b);

        $this->assertSame('completed', $b->status);
        $this->assertMatchesRegularExpression('/\.png$/', $this->product('A')->image);
        $this->assertMatchesRegularExpression('/\.jpg$/', $this->product('B')->image);
        $this->assertNull($this->product('C')->image, 'no picture for C: nothing matched');
        Storage::disk('local')->assertExists('uploads/grocery/products/'.$this->product('A')->image);
        Storage::disk('local')->assertMissing($zipPath);
        $this->assertNull($b->zip_path);
        $this->assertSame('pictures.zip', $b->zip_name, 'the name stays for the history');
    }

    public function test_the_unused_pictures_are_in_the_downloadable_report(): void
    {
        $b = $this->startWithZip($this->csv($this->row('A')), $this->zipOf(['a.png' => $this->png(), 'orphan.png' => $this->png()]));

        $this->assertTrue($b->present()['has_report']);
        $csv = Storage::disk('local')->get($b->report_path);
        $this->assertStringContainsString('orphan.png,"picture not used"', $csv);
        $this->assertStringNotContainsString('a.png', $csv);
    }

    public function test_image_file_names_the_picture_and_a_wrong_name_is_an_error(): void
    {
        $zip = $this->zipOf(['front-view.png' => $this->png(), 'A.png' => PictureArchiveTest::jpg()]);
        $b = $this->startWithZip($this->csv(
            $this->row('A', '', 'front-view.png'),
            $this->row('B', '', 'nope.png'),
        ), $zip);

        $this->assertSame(1, $b->summary['errors']);
        $this->assertSame(1, $b->summary['created']);
        $bad = collect($b->rows)->firstWhere('key', 'B');
        $this->assertStringContainsString('"nope.png" was not found', $bad['errors'][0]);

        $this->svc()->confirm($b);
        $stored = Storage::disk('local')->get('uploads/grocery/products/'.$this->product('A')->image);
        $this->assertSame($this->png(), $stored, 'image_file beat the picture that was named after the SKU');
    }

    public function test_image_file_without_a_zip_is_an_error_not_a_silent_skip(): void
    {
        $b = $this->start($this->csv($this->row('A', '', 'front.png')));

        $this->assertSame(1, $b->summary['errors']);
        $this->assertStringContainsString('no ZIP', collect($b->rows)->first()['errors'][0]);
    }

    public function test_a_picture_link_wins_over_the_zip(): void
    {
        $this->fakeWeb();
        $b = $this->svc()->confirm($this->startWithZip(
            $this->csv($this->row('A', 'https://cdn.test/rice.png')),
            $this->zipOf(['A.jpg' => PictureArchiveTest::jpg()]),
        ));

        $this->assertMatchesRegularExpression('/\.png$/', $this->product('A')->image, 'the link (a PNG) was used, not the ZIP (a JPG)');
        $this->assertSame(1, $b->summary['pictures_unmatched'], 'so the ZIP picture counts as unused');
    }

    public function test_a_zip_picture_replaces_the_current_one_and_removes_the_old_file(): void
    {
        $this->svc()->confirm($this->startWithZip($this->csv($this->row('A')), $this->zipOf(['A.png' => $this->png()])));
        $first = $this->product('A')->image;

        $this->svc()->confirm($this->startWithZip($this->csv($this->row('A')), $this->zipOf(['A.jpg' => PictureArchiveTest::jpg()])));
        $second = $this->product('A')->image;

        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing('uploads/grocery/products/'.$first);
        Storage::disk('local')->assertExists('uploads/grocery/products/'.$second);
    }

    public function test_a_row_with_no_matching_picture_keeps_its_current_picture(): void
    {
        $this->svc()->confirm($this->startWithZip($this->csv($this->row('A')), $this->zipOf(['A.png' => $this->png()])));
        $image = $this->product('A')->image;

        $b = $this->startWithZip($this->csv($this->row('A')), $this->zipOf(['other.png' => $this->png()]));

        $this->assertSame(1, $b->summary['unchanged']);
        $this->assertSame($image, $this->product('A')->image);
    }

    public function test_a_bad_file_in_the_zip_is_a_warning_and_the_product_is_still_saved(): void
    {
        $zip = $this->zipOf(['A.png' => '<?php system($_GET["c"]);', 'B.png' => str_repeat("\0", 2_200_000), 'C.png' => $this->png()]);
        $b = $this->svc()->confirm($this->startWithZip($this->csv($this->row('A'), $this->row('B'), $this->row('C')), $zip));

        $this->assertSame('completed', $b->status);
        $this->assertSame(3, GroceryProduct::count());
        $this->assertCount(2, $b->warnings);
        $this->assertNull($this->product('A')->image);
        $this->assertNull($this->product('B')->image);
        $this->assertNotNull($this->product('C')->image);
        $this->assertSame([], array_filter(Storage::disk('local')->allFiles('uploads'), fn ($f) => str_contains($f, 'A.') || str_ends_with($f, '.php')));
    }

    public function test_a_bad_zip_or_a_wrong_extension_is_refused_before_anything_is_stored(): void
    {
        foreach ([
            UploadedFile::fake()->createWithContent('pictures.zip', 'not a zip at all'),
            UploadedFile::fake()->createWithContent('pictures.rar', 'x'),
        ] as $bad) {
            try {
                $this->startWithZip($this->csv($this->row('A')), $bad);
                $this->fail('expected a refusal');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('pictures', $e->errors());
            }
        }
        $this->assertSame(0, BulkImportBatch::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_big_zip_waits_for_the_queue_even_with_a_tiny_file(): void
    {
        Queue::fake();
        $zip = $this->zipOf(['A.png' => $this->png(), 'filler.bin' => random_bytes(5_500_000)], store: true);

        $b = $this->startWithZip($this->csv($this->row('A')), $zip);

        $this->assertSame('queued', $b->status);
        Queue::assertPushed(ProcessBulkImportJob::class, fn ($job) => $job->connection !== 'sync');
    }

    public function test_a_small_zip_is_handled_during_the_request(): void
    {
        Queue::fake();
        $this->startWithZip($this->csv($this->row('A')), $this->zipOf(['A.png' => $this->png()]));

        Queue::assertPushed(ProcessBulkImportJob::class, fn ($job) => $job->connection === 'sync');
    }

    public function test_a_failed_import_and_pruning_both_remove_the_zip(): void
    {
        $stop = $this->svc()->start('grocery', $this->store->id, 9, 'store', $this->upload($this->csv($this->row('A'), 'BAD,Bad,Aisle,,stone,1,10,,5,,,,,,')), 'upsert', true, $this->zipOf(['A.png' => $this->png()]));
        $zipPath = $stop->zip_path;
        Storage::disk('local')->assertExists($zipPath);
        $this->assertSame('failed', $this->svc()->confirm($stop)->status);
        Storage::disk('local')->assertMissing($zipPath);

        $old = $this->startWithZip($this->csv($this->row('B')), $this->zipOf(['B.png' => $this->png()]));
        $oldZip = $old->zip_path;
        $old->forceFill(['created_at' => now()->subDays(40)])->save();
        $this->svc()->prune();
        Storage::disk('local')->assertMissing($oldZip);
    }

    public function test_the_http_upload_accepts_the_pictures_field(): void
    {
        Route::post('/t/import', [StubImportController::class, 'start']);
        Route::get('/t/import/batches/{id}', [StubImportController::class, 'show']);
        StubImportController::$storeId = $this->store->id;

        $id = $this->post('/t/import', [
            'file' => $this->upload($this->csv($this->row('A'))),
            'pictures' => $this->zipOf(['A.png' => $this->png()]),
            'mode' => 'upsert',
        ], ['Accept' => 'application/json'])->assertStatus(202)->assertJsonPath('summary.pictures_matched', 1)->assertJsonPath('pictures_file', 'pictures.zip')->json('id');

        $this->getJson("/t/import/batches/$id")->assertOk()->assertJsonPath('summary.pictures_in_zip', 1);
        $this->post('/t/import', ['file' => $this->upload($this->csv($this->row('B'))), 'pictures' => UploadedFile::fake()->create('x.png', 5), 'mode' => 'upsert'], ['Accept' => 'application/json'])->assertStatus(422);
    }

    // ------------------------------------------------------------------ who sees what

    public function test_history_and_batches_are_scoped_to_their_branch(): void
    {
        $mine = $this->start($this->csv($this->row('A')));
        $theirs = $this->start($this->csv($this->row('B')), store: $this->other);

        Route::get('/t/import/batches', [StubImportController::class, 'history']);
        Route::get('/t/import/batches/{id}', [StubImportController::class, 'show']);
        Route::post('/t/import/batches/{id}/confirm', [StubImportController::class, 'confirm']);
        Route::get('/t/import/batches/{id}/report', [StubImportController::class, 'report']);
        StubImportController::$storeId = $this->store->id;

        $this->getJson('/t/import/batches')->assertOk()->assertJsonCount(1, 'batches')->assertJsonPath('batches.0.id', $mine->id);
        $this->getJson("/t/import/batches/{$mine->id}")->assertOk()->assertJsonPath('summary.created', 1);
        $this->getJson("/t/import/batches/{$theirs->id}")->assertNotFound();
        $this->postJson("/t/import/batches/{$theirs->id}/confirm")->assertNotFound();
        $this->getJson("/t/import/batches/{$theirs->id}/report")->assertNotFound();
        $this->assertSame('previewed', $theirs->fresh()->status);
        $this->assertSame(0, GroceryProduct::count());
    }

    public function test_the_http_flow_upload_poll_confirm_report(): void
    {
        Route::post('/t/import', [StubImportController::class, 'start']);
        Route::get('/t/import/batches/{id}', [StubImportController::class, 'show']);
        Route::post('/t/import/batches/{id}/confirm', [StubImportController::class, 'confirm']);
        Route::get('/t/import/batches/{id}/report', [StubImportController::class, 'report']);
        Route::get('/t/import/template', [StubImportController::class, 'template']);
        StubImportController::$storeId = $this->store->id;

        $csv = $this->csv($this->row('A'), 'BAD,Bad,Aisle,,stone,1,10,,5,,,,,');
        $id = $this->post('/t/import', ['file' => $this->upload($csv), 'mode' => 'upsert'], ['Accept' => 'application/json'])
            ->assertStatus(202)->assertJsonPath('status', 'previewed')->assertJsonPath('summary.errors', 1)->assertJsonPath('has_report', true)->json('id');

        $this->get("/t/import/batches/$id/report")->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->postJson("/t/import/batches/$id/confirm")->assertStatus(202)->assertJsonPath('status', 'completed')->assertJsonPath('applied', true);
        $this->postJson("/t/import/batches/$id/confirm")->assertStatus(422);
        $this->assertNotNull($this->product('A'));

        $this->post('/t/import', ['file' => UploadedFile::fake()->createWithContent('x.exe', 'a'), 'mode' => 'upsert'], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post('/t/import', ['mode' => 'upsert'], ['Accept' => 'application/json'])->assertStatus(422);
        $this->get('/t/import/template?format=xlsx')->assertOk();
        $this->get('/t/import/template?format=pdf', ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_old_finished_uploads_are_pruned_with_their_files(): void
    {
        $old = $this->start($this->csv($this->row('A'), 'BAD,Bad,Aisle,,stone,1,10,,5,,,,,'));
        $report = $old->report_path;
        $old->forceFill(['created_at' => now()->subDays(40)])->save();
        $recent = $this->start($this->csv($this->row('B')));
        $busy = BulkImportBatch::create(['module' => 'grocery', 'store_id' => 1, 'original_name' => 'z.csv', 'mode' => 'upsert', 'status' => 'importing']);
        $busy->forceFill(['created_at' => now()->subDays(40)])->save();

        $this->assertSame(1, $this->svc()->prune());

        $this->assertNull(BulkImportBatch::find($old->id));
        Storage::disk('local')->assertMissing($report);
        $this->assertNotNull(BulkImportBatch::find($recent->id));
        $this->assertNotNull(BulkImportBatch::find($busy->id), 'a running import is never pruned');
    }

    private function tmp(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bulk').'.csv';
        file_put_contents($path, $content);

        return $path;
    }
}
