<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 of the marketplace customer website: the pages are shells behind two addon switches, the shared web session
 * is enough for the customer API (no bearer token), the delivery location survives from the API into the page props,
 * and the new routes do not shadow the admin or seller-portal paths under /ecommerce.
 */
class UserWebFoundationTest extends EcommerceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeZones();
        $this->fakeShipping();
        Cache::flush();
        // The shared auth props and Inertia's global props read tables this stub schema does not have.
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
        $this->switches(addon: 1, web: 1);
    }

    private function switches(int $addon, int $web): void
    {
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => (string) $addon]);
        Setting::query()->updateOrCreate(['name' => 'ecommerce-user-web-addon'], ['value' => (string) $web]);
        Cache::flush();
    }

    private function page(string $url)
    {
        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
    }

    private function customer(string $name = 'Cara'): User
    {
        return User::query()->findOrFail(DB::table('users')->insertGetId(['name' => $name]));
    }

    public function test_home_login_and_profile_are_off_until_both_switches_are_on(): void
    {
        $this->switches(addon: 1, web: 0);
        $this->get('/ecommerce')->assertForbidden();
        $this->get('/ecommerce/login')->assertForbidden();
        $this->get('/ecommerce/profile')->assertForbidden();
        $this->get('/ecommerce/auth/csrf-token')->assertForbidden();

        $this->switches(addon: 0, web: 1);
        $this->get('/ecommerce')->assertForbidden();
    }

    public function test_home_renders_the_shell_with_a_guest(): void
    {
        $res = $this->page('/ecommerce')->assertOk();

        $this->assertSame('ecommerce/user-web/index', $res->json('component'));
        $this->assertSame('Marketplace', $res->json('props.moduleName'));
        $this->assertNull($res->json('props.savedLocation'));
        $this->assertArrayHasKey('countries', $res->json('props'));
        $this->assertArrayHasKey('footer', $res->json('props'));
    }

    public function test_the_login_page_renders_for_a_guest_and_redirects_a_signed_in_customer(): void
    {
        $this->assertSame('ecommerce/user-web/login', $this->page('/ecommerce/login')->assertOk()->json('component'));

        $this->actingAs($this->customer());
        $this->get('/ecommerce/login')->assertRedirect('/ecommerce');
    }

    public function test_profile_needs_a_signed_in_customer(): void
    {
        $this->get('/ecommerce/profile')->assertRedirect('/ecommerce/login');

        $this->actingAs($this->customer('Cara'));
        $res = $this->page('/ecommerce/profile')->assertOk();
        $this->assertSame('ecommerce/user-web/profile', $res->json('component'));
        $this->assertSame('Cara', $res->json('props.user.name'));
    }

    public function test_the_csrf_token_endpoint_answers_and_logout_returns_home(): void
    {
        $this->getJson('/ecommerce/auth/csrf-token')->assertOk()->assertJsonStructure(['csrf_token']);

        $this->actingAs($this->customer());
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)->post('/ecommerce/auth/logout')->assertRedirect('/ecommerce');
        $this->assertGuest('web');
    }

    public function test_the_web_session_alone_authenticates_the_customer_api(): void
    {
        $h = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];

        // No session: the cart refuses.
        $this->getJson('/api/v1/ecommerce/cart', $h)->assertUnauthorized();

        // The browser's session (no bearer token) is enough, which is how every website page reaches the API.
        $this->actingAs($this->customer());
        $this->getJson('/api/v1/ecommerce/cart', $h)->assertOk()->assertJsonPath('data.item_count', 0);
        $this->getJson('/api/v1/ecommerce/wishlist/ids', $h)->assertOk();
        $this->getJson('/api/v1/ecommerce/orders?status[]=on_the_way', $h)->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_a_saved_location_comes_back_as_a_page_prop(): void
    {
        $this->postJson('/api/v1/ecommerce/location', ['lat' => 12.97, 'lng' => 77.59, 'address' => 'MG Road'])->assertCreated();

        $saved = $this->page('/ecommerce')->assertOk()->json('props.savedLocation');
        $this->assertEquals(12.97, $saved['lat']);
        $this->assertSame('MG Road', $saved['address']);
    }

    public function test_the_customer_pages_do_not_shadow_the_admin_or_seller_portal_paths(): void
    {
        $names = collect(app('router')->getRoutes()->getRoutes())->map->getName()->filter()->all();
        $uris = collect(app('router')->getRoutes()->getRoutes())->mapWithKeys(fn ($r) => [$r->getName() => $r->uri()])->all();

        foreach ($names as $name) {
            if (str_starts_with($name, 'ecommerce.user-web.')) {
                $this->assertDoesNotMatchRegularExpression('#^ecommerce/(admin|store)(/|$)#', $uris[$name], $name);
            }
        }
        $this->assertSame('ecommerce/admin/dashboard', $uris['ecommerce.admin.dashboard']);
        $this->assertSame('ecommerce/store/dashboard', $uris['ecommerce.store.dashboard']);
    }

    public function test_the_launcher_registry_marks_the_marketplace_ready_behind_its_web_switch(): void
    {
        $config = config('admin_modules.ecommerce');
        $this->assertTrue($config['storefront_ready']);
        $this->assertSame('ecommerce-user-web-addon', $config['user_web_setting_key']);
        $this->assertSame('/ecommerce', $config['storefront_route']);
    }
}
