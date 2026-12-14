<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceZoneResolver;

/**
 * The demo seeder must put its sellers in a zone (a seller outside every zone is invisible in the apps) and must be
 * safe to run twice.
 */
class SeedCatalogCommandTest extends EcommerceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The command creates a demo owner user (email, password, active) and gives it the store_owner role.
        Schema::table('users', function ($t) {
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('roles', function ($t) {
            $t->increments('id');
            $t->string('slug', 50)->unique();
            $t->string('name', 50);
            $t->timestamps();
        });
        Schema::create('role_user', function ($t) {
            $t->unsignedInteger('role_id');
            $t->unsignedInteger('user_id');
            $t->timestamps();
        });
        DB::table('roles')->insert(['slug' => 'store_owner', 'name' => 'Store owner']);
        $this->makeZone(self::ZONE_A);
        $this->makeZone(self::ZONE_B);
        Storage::fake('local');   // the command copies photos; never into the real storage
    }

    private function resolveTo(?string $zone): void
    {
        $this->app->instance(EcommerceZoneResolver::class, new class($zone) extends EcommerceZoneResolver {
            public function __construct(private ?string $zone)
            {
            }

            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return $this->zone;
            }
        });
    }

    public function test_demo_branches_are_placed_in_the_zone_that_contains_them(): void
    {
        $this->resolveTo(self::ZONE_A);

        $this->artisan('ecommerce:seed-catalog', ['--count' => 2, '--limit' => 3])->assertSuccessful();

        $stores = EcommerceStore::query()->where('branch_code', 'like', 'EDEMO-%')->get();
        $this->assertCount(2, $stores);
        $this->assertSame([self::ZONE_A], $stores->pluck('zone_id')->unique()->values()->all());
    }

    public function test_an_explicit_zone_wins_and_no_zone_is_called_out(): void
    {
        $this->resolveTo(null);
        $this->artisan('ecommerce:seed-catalog', ['--count' => 1, '--limit' => 2])
            ->expectsOutputToContain('will NOT show in the app')
            ->assertSuccessful();
        $this->assertNull(EcommerceStore::query()->where('branch_code', 'EDEMO-0001')->value('zone_id'));

        $this->artisan('ecommerce:seed-catalog', ['--count' => 1, '--limit' => 2, '--zone' => self::ZONE_B])->assertSuccessful();
        $this->assertSame(self::ZONE_B, EcommerceStore::query()->where('branch_code', 'EDEMO-0001')->value('zone_id'));
    }

    public function test_running_it_twice_creates_nothing_new(): void
    {
        $this->resolveTo(self::ZONE_A);
        $this->artisan('ecommerce:seed-catalog', ['--count' => 2, '--limit' => 3])->assertSuccessful();
        $stores = EcommerceStore::query()->count();
        $products = DB::table('ecommerce_products')->count();

        $this->artisan('ecommerce:seed-catalog', ['--count' => 2, '--limit' => 3])->assertSuccessful();

        $this->assertSame($stores, EcommerceStore::query()->count());
        $this->assertSame($products, DB::table('ecommerce_products')->count());
    }

    public function test_products_come_from_the_photo_folders_with_their_images_and_categories(): void
    {
        $this->resolveTo(self::ZONE_A);
        $this->artisan('ecommerce:seed-catalog', ['--count' => 4, '--limit' => 25])->assertSuccessful();

        $this->assertSame(4, EcommerceStore::query()->where('branch_code', 'like', 'EDEMO-%')->count());
        $this->assertSame(100, DB::table('ecommerce_products')->count(), '25 per collection');
        $this->assertSame(0, DB::table('ecommerce_products')->whereNull('image')->count(), 'every product has a cover photo');

        // Every photo row points at a file that was really copied, and the cover is one of them.
        foreach (DB::table('ecommerce_product_images')->pluck('path') as $path) {
            Storage::disk('local')->assertExists('uploads/ecommerce/products/'.$path);
        }
        $this->assertSame(0, DB::table('ecommerce_products as p')->whereNotExists(fn ($q) => $q->selectRaw(1)->from('ecommerce_product_images as i')->whereColumn('i.ecommerce_product_id', 'p.id')->whereColumn('i.path', 'p.image'))->count());
        $this->assertGreaterThan(DB::table('ecommerce_products')->count(), DB::table('ecommerce_product_images')->count(), 'a product\'s gallery is its folder of photos');

        // The tree has the collections under their parents, with their category photos, and the banners are in.
        $fashion = DB::table('ecommerce_categories')->where('name', 'Fashion')->whereNull('parent_id')->first();
        $this->assertNotNull($fashion->image);
        $this->assertSame((int) $fashion->id, (int) DB::table('ecommerce_categories')->where('name', "Men's Fashion")->value('parent_id'));
        $this->assertNull(DB::table('ecommerce_categories')->where('name', 'Electronics')->value('parent_id'));
        $this->assertSame(6, DB::table('ecommerce_banners')->count());

        // Names are readable and unique inside a seller; prices and stock are sane.
        $dupes = DB::table('ecommerce_products')->select('ecommerce_store_id', 'name')->groupBy('ecommerce_store_id', 'name')->havingRaw('count(*) > 1')->get()->count();
        $this->assertSame(0, $dupes);
        $this->assertSame(0, DB::table('ecommerce_products')->where('name', 'like', '%  %')->count());
        $this->assertSame(0, DB::table('ecommerce_product_variants')->where('price', '<=', 0)->count());
        $this->assertSame(0, DB::table('ecommerce_product_variants')->where('stock_qty', '<=', 0)->count());
    }

    public function test_a_second_run_creates_nothing_and_fresh_starts_over(): void
    {
        $this->resolveTo(self::ZONE_A);
        $this->artisan('ecommerce:seed-catalog', ['--count' => 2, '--limit' => 6])->assertSuccessful();
        $products = DB::table('ecommerce_products')->count();
        $images = DB::table('ecommerce_product_images')->count();

        $this->artisan('ecommerce:seed-catalog', ['--count' => 2, '--limit' => 6])->assertSuccessful();
        $this->assertSame($products, DB::table('ecommerce_products')->count());
        $this->assertSame($images, DB::table('ecommerce_product_images')->count());
        $this->assertSame(6, DB::table('ecommerce_banners')->count());

        $this->artisan('ecommerce:seed-catalog', ['--count' => 2, '--limit' => 6, '--fresh' => true])->assertSuccessful();
        $this->assertSame($products, DB::table('ecommerce_products')->count());
    }

    public function test_options_only_where_they_make_sense_and_look_alike_words_do_not_fool_the_rules(): void
    {
        $this->resolveTo(self::ZONE_A);
        $this->artisan('ecommerce:seed-catalog', ['--count' => 4])->assertSuccessful();

        $variants = fn (string $category) => DB::table('ecommerce_product_variants as v')->join('ecommerce_products as p', 'p.id', '=', 'v.ecommerce_product_id')
            ->join('ecommerce_categories as c', 'c.id', '=', 'p.ecommerce_category_id')->where('c.name', $category)->count();
        $products = fn (string $category) => DB::table('ecommerce_products as p')->join('ecommerce_categories as c', 'c.id', '=', 'p.ecommerce_category_id')->where('c.name', $category)->count();

        $this->assertGreaterThan(0, $products('Microphone'));
        $this->assertSame($products('Microphone') * 2, $variants('Microphone'), 'a microphone has a Colour choice, not clothing sizes ("microphone" contains "crop")');
        $this->assertSame($products('Laptop'), $variants('Laptop'), 'a laptop is one variant');
        $this->assertSame($products('Checked Shirt') * 4, $variants('Checked Shirt'), 'a shirt has four sizes');
        $this->assertNotNull(DB::table('ecommerce_products')->where('name', 'OnePlus Nord CE6')->value('id'), 'a folder that is already a product name keeps it');
    }
}
