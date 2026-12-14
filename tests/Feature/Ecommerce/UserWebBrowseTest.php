<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 of the marketplace customer website (browse): the shells for home, categories, listing, product, seller and
 * wishlist; the first-response SEO block (title, canonical, Open Graph, Product JSON-LD, robots); the sitemap; and the
 * rule that only publicly listed things are described to a crawler, while everything else stays out of the index.
 */
class UserWebBrowseTest extends EcommerceTestCase
{
    private $seller;

    private $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->fakeZones();
        $this->fakeShipping();
        Schema::table('users', fn ($t) => $t->string('profile_picture')->default('https://example.test/p.png'));
        Schema::table('users', fn ($t) => $t->string('gender')->nullable());
        if (Schema::hasTable('admin_details') && ! Schema::hasColumn('admin_details', 'user_id')) {
            Schema::table('admin_details', fn ($t) => $t->unsignedInteger('user_id')->nullable());
        }
        $this->app->instance(\App\Services\Landing\LandingModuleCatalog::class, new class extends \App\Services\Landing\LandingModuleCatalog
        {
            public function forLocale(?string $locale): array
            {
                return [];
            }
        });
        Schema::create('countries', function ($t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->string('code')->nullable();
            $t->string('dial_code')->nullable();
            $t->string('flag')->nullable();
            $t->boolean('active')->default(true);
            $t->string('currency_code')->nullable();
            $t->string('currency_symbol')->nullable();
            $t->timestamps();
        });
        Schema::create('third_party_settings', function ($t) {
            $t->increments('id');
            $t->string('module')->nullable();
            $t->string('name')->nullable();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Setting::query()->updateOrCreate(['name' => 'app_name'], ['value' => 'Remart']);
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => '1']);
        Setting::query()->updateOrCreate(['name' => 'ecommerce-user-web-addon'], ['value' => '1']);
        Cache::flush();
        $this->seller = $this->makeSeller('Shop', self::ZONE_A, ['latitude' => 12.9, 'longitude' => 77.5]);
        $this->category = $this->makeCategory('Fashion');
    }

    /** The SEO block a controller hands the root view, rendered as the first response would carry it. */
    private function seoHead(\Inertia\Response $response): string
    {
        $prop = new \ReflectionProperty($response, 'viewData');
        $seo = $prop->getValue($response)['pageSeo'];

        return view('partials.page-seo', ['pageSeo' => $seo])->render();
    }

    private function product(int $id, string $slug = ''): string
    {
        return $this->seoHead(app(\Modules\Ecommerce\Http\Controllers\UserWeb\ProductPageController::class)->show($id, app(\Modules\Ecommerce\Services\EcommerceSeoService::class)));
    }

    private function browse(string $method, array $args = [], array $query = []): string
    {
        $c = app(\Modules\Ecommerce\Http\Controllers\UserWeb\BrowsePageController::class);
        $seo = app(\Modules\Ecommerce\Services\EcommerceSeoService::class);
        $request = \Illuminate\Http\Request::create('/ecommerce/x', 'GET', $query);

        return $this->seoHead(match ($method) {
            'categories' => $c->categories($seo),
            'listing' => $c->listing($request, $seo),
            'category' => $c->category($args[0], $request, $seo),
        });
    }

    public function test_a_listed_product_page_carries_its_seo_block_in_the_first_response(): void
    {
        $tee = $this->liveProduct($this->seller, $this->category->id, 'Linen Shirt', 499, ['M' => 5], ['description' => 'A cool linen shirt.']);

        $head = $this->product($tee->id);
        $this->assertStringContainsString('<meta name="robots" content="index,follow">', $head);
        $this->assertStringContainsString('<link rel="canonical" href="'.url("/ecommerce/p/{$tee->id}").'">', $head);
        $this->assertStringContainsString('property="og:title" content="Linen Shirt', $head);
        $this->assertStringContainsString('property="og:description" content="A cool linen shirt."', $head);
        $this->assertStringContainsString('"@type":"Product"', $head);
        $this->assertStringContainsString('"price":"499', $head);
        $this->assertStringContainsString('https://schema.org/InStock', $head);
    }

    public function test_an_unlisted_product_or_category_or_seller_is_a_404_not_a_page(): void
    {
        $hidden = $this->liveProduct($this->seller, $this->category->id, 'Hidden Hat', 100, ['M' => 5], ['status' => 'hidden']);
        $closed = $this->makeSeller('Closed Co', self::ZONE_A, ['approve' => false]);
        $off = $this->makeCategory('Off', ['active' => false]);

        $this->get("/ecommerce/p/{$hidden->id}")->assertNotFound();
        $this->get('/ecommerce/p/999999')->assertNotFound();
        $this->get("/ecommerce/sellers/{$closed->id}")->assertNotFound();
        $this->get("/ecommerce/c/{$off->id}")->assertNotFound();
    }

    public function test_sold_out_products_are_described_as_out_of_stock(): void
    {
        $gone = $this->liveProduct($this->seller, $this->category->id, 'Gone Tee', 100, ['M' => 0]);

        $this->assertStringContainsString('https://schema.org/OutOfStock', $this->product($gone->id));
    }

    public function test_category_and_seller_pages_are_indexable_but_filtered_lists_are_not(): void
    {
        $this->assertStringContainsString('content="index,follow"', $this->browse('category', [$this->category->id]));
        $this->assertStringContainsString('content="noindex,nofollow"', $this->browse('category', [$this->category->id], ['sort' => 'price_asc']));
        $this->assertStringContainsString('content="index,follow"', $this->seoHead(app(\Modules\Ecommerce\Http\Controllers\UserWeb\SellerPageController::class)->show($this->seller->id, app(\Modules\Ecommerce\Services\EcommerceSeoService::class))));
        $this->assertStringContainsString('content="noindex,nofollow"', $this->browse('listing', [], ['q' => 'shirt']));
        $this->assertStringContainsString('content="noindex,nofollow"', $this->browse('listing', [], ['page' => '2']));
        $this->assertStringContainsString('content="index,follow"', $this->browse('listing'));
    }

    public function test_home_is_indexable_while_private_pages_are_not(): void
    {
        $seo = app(\Modules\Ecommerce\Services\EcommerceSeoService::class);
        $this->assertStringContainsString('content="index,follow"', $this->seoHead(app(\Modules\Ecommerce\Http\Controllers\UserWeb\HomeController::class)->index($seo)));
        $this->assertStringContainsString('content="noindex,nofollow"', $this->browse('categories'));
        $this->assertStringContainsString('content="noindex,nofollow"', $this->seoHead(app(\Modules\Ecommerce\Http\Controllers\UserWeb\WishlistPageController::class)->index()));
        $this->assertStringContainsString('content="noindex,nofollow"', $this->seoHead(app(\Modules\Ecommerce\Http\Controllers\UserWeb\CustomerAuthPageController::class)->showLogin()));
    }

    public function test_shell_pages_pass_their_ids_to_the_page(): void
    {
        $tee = $this->liveProduct($this->seller, $this->category->id, 'Shirt', 100, ['M' => 5]);
        $v = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $inertia = fn ($url) => $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => $v])->assertOk();

        $this->assertSame('ecommerce/user-web/product/show', $inertia("/ecommerce/p/{$tee->id}")->json('component'));
        $this->assertSame($tee->id, $inertia("/ecommerce/p/{$tee->id}")->json('props.productId'));
        $this->assertSame($this->seller->id, $inertia("/ecommerce/sellers/{$this->seller->id}")->json('props.sellerId'));
        $this->assertSame($this->category->id, $inertia("/ecommerce/c/{$this->category->id}")->json('props.categoryId'));
        $this->assertSame('ecommerce/user-web/products/index', $inertia('/ecommerce/search?q=x')->json('component'));
        $this->assertSame('ecommerce/user-web/categories/index', $inertia('/ecommerce/categories')->json('component'));
        $this->assertSame('ecommerce/user-web/wishlist/index', $inertia('/ecommerce/wishlist')->json('component'));
        $this->assertSame('₹', $inertia('/ecommerce')->json('props.currency'));
    }

    public function test_the_sitemap_lists_only_what_is_publicly_listed(): void
    {
        $shown = $this->liveProduct($this->seller, $this->category->id, 'Shown', 100, ['M' => 5]);
        $hidden = $this->liveProduct($this->seller, $this->category->id, 'Hidden', 100, ['M' => 5], ['status' => 'hidden']);
        $closed = $this->makeSeller('Closed Co', self::ZONE_A, ['approve' => false]);
        $theirs = $this->liveProduct($closed, $this->category->id, 'Theirs', 100, ['M' => 5]);

        $xml = $this->get('/ecommerce/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent();

        $this->assertStringContainsString(url('/ecommerce'), $xml);
        $this->assertStringContainsString(url("/ecommerce/p/{$shown->id}"), $xml);
        $this->assertStringContainsString(url("/ecommerce/c/{$this->category->id}"), $xml);
        $this->assertStringContainsString(url("/ecommerce/sellers/{$this->seller->id}"), $xml);
        $this->assertStringNotContainsString(url("/ecommerce/p/{$hidden->id}").'<', $xml);
        $this->assertStringNotContainsString(url("/ecommerce/p/{$theirs->id}").'<', $xml);
        $this->assertStringNotContainsString(url("/ecommerce/sellers/{$closed->id}").'<', $xml);
    }

    public function test_the_browse_pages_and_sitemap_follow_the_web_switch(): void
    {
        $tee = $this->liveProduct($this->seller, $this->category->id, 'Shirt', 100, ['M' => 5]);
        Setting::query()->where('name', 'ecommerce-user-web-addon')->update(['value' => '0']);
        Cache::flush();

        foreach (['/ecommerce/categories', '/ecommerce/products', "/ecommerce/p/{$tee->id}", "/ecommerce/c/{$this->category->id}", "/ecommerce/sellers/{$this->seller->id}", '/ecommerce/wishlist', '/ecommerce/sitemap.xml'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_markup_in_a_product_name_cannot_break_out_of_the_seo_block(): void
    {
        $evil = $this->liveProduct($this->seller, $this->category->id, 'Tee "><script>alert(1)</script>', 100, ['M' => 5], ['description' => '</script><script>alert(2)</script>']);

        $head = $this->product($evil->id);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $head);
        $this->assertStringNotContainsString('</script><script>alert(2)', $head);
        $this->assertSame(1, substr_count($head, '<script type="application/ld+json">'));
        $this->assertSame(1, substr_count($head, '</script>'));
    }
}
