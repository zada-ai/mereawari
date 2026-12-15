<?php

namespace Tests\Feature\Courier;

use App\Services\Maps\DTO\PlaceResult;
use App\Services\Maps\DTO\PlaceSuggestion;
use App\Services\Maps\MapProviderInterface;
use App\Services\Maps\Providers\GoogleMapProvider;
use Mockery;
use Modules\Courier\Models\CourierParcelCategory;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Services\CourierQuoteService;
use Modules\Courier\Services\CourierRouteDistance;
use Modules\Courier\Services\CourierZoneResolver;

class CourierPublicPriceTest extends CourierTestCase
{
    private const ZONE = '11111111-1111-1111-1111-111111111111';

    private array $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

    private $maps;

    private ?string $zoneAnswer = self::ZONE;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\HandleInertiaRequests::class);
        $this->setting('courier-delivery-addon', '1');
        \DB::table('zones')->insert(['id' => self::ZONE, 'name' => 'Central', 'active' => true]);
        $this->seedPricing();
        \Schema::create('third_party_settings', function ($t) {
            $t->increments('id');
            $t->string('module')->nullable();
            $t->string('name')->nullable();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        $test = $this;
        $this->app->instance(CourierZoneResolver::class, new class($test) extends CourierZoneResolver {
            public function __construct(private $test) {}

            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return $this->test->zoneAnswer();
            }
        });
        $this->maps = Mockery::mock(MapProviderInterface::class);
        $this->app->instance(GoogleMapProvider::class, $this->maps);
        // The calculator must never buy a road route: any call to the directions wrapper fails the test.
        $this->app->instance(CourierRouteDistance::class, new class($this->app->make(\Modules\Courier\Services\CourierSettingsService::class)) extends CourierRouteDistance {
            public function km(array $stops): ?float
            {
                throw new \RuntimeException('the public calculator asked for a paid road route');
            }
        });
        $this->app->forgetInstance(CourierQuoteService::class);
    }

    public function zoneAnswer(): ?string
    {
        return $this->zoneAnswer;
    }

    private function pt(float $lat, float $lng): array
    {
        return ['lat' => $lat, 'lng' => $lng];
    }

    private function estimate(array $overrides = [])
    {
        return $this->postJson('/price/estimate', $overrides + ['pickup' => $this->pt(12.9, 77.6), 'dropoff' => $this->pt(12.95, 77.6)]);
    }

    // ---- estimate ---------------------------------------------------------------------------

    public function test_the_estimate_is_one_total_priced_like_a_real_quote_and_reveals_nothing_else(): void
    {
        $res = $this->estimate()->assertOk();

        $real = app(CourierQuoteService::class)->quote($this->jobPayload() + ['estimate_only' => true]);
        $this->assertEquals($real['total_price'], $res->json('estimate.total'));
        $this->assertGreaterThan(0, $res->json('estimate.distance_km'));
        $this->assertSame(['currency', 'distance_km', 'service_level', 'total'], collect(array_keys($res->json('estimate')))->sort()->values()->all());
        foreach (['driver_amount', 'platform_amount', 'base_fare', 'per_km', 'pricing_rule', 'commission'] as $secret) {
            $this->assertStringNotContainsString($secret, $res->getContent());
        }
    }

    public function test_it_uses_straight_line_distance_and_never_a_paid_route(): void
    {
        $this->setting('courier_use_routing_api', '1');
        $this->setting('courier_distance_factor', '1.5');

        $res = $this->estimate()->assertOk(); // the stand-in route wrapper throws if it is touched

        // 0.05 degrees of latitude is about 5.56 km; the road factor stretches it.
        $this->assertEqualsWithDelta(5.56 * 1.5, $res->json('estimate.distance_km'), 0.1);
    }

    public function test_category_size_and_speed_change_the_price(): void
    {
        CourierPricingRule::query()->create(['service_level' => 'express', 'base_fare' => 50, 'base_distance_km' => 2, 'per_km_fare' => 10, 'express_multiplier' => 1.5, 'min_fare' => 0, 'active' => true]);
        $gifts = CourierParcelCategory::query()->create(['code' => 'gifts', 'surcharge' => 25, 'active' => true]);
        $large = \Modules\Courier\Models\CourierSizeTier::query()->where('code', 'L')->first();

        $plain = $this->estimate()->json('estimate.total');
        $this->assertEquals($plain + 25, $this->estimate(['category_id' => $gifts->id])->json('estimate.total'));
        $this->assertEquals($plain + 40, $this->estimate(['size_tier_id' => $large->id])->json('estimate.total'));
        $this->assertGreaterThan($plain, $this->estimate(['service_level' => 'express'])->json('estimate.total'));
    }

    public function test_a_blocked_category_and_an_unknown_one_are_refused(): void
    {
        $blocked = CourierParcelCategory::query()->create(['code' => 'weapons', 'blocked' => true, 'active' => true]);

        $this->estimate(['category_id' => $blocked->id])->assertStatus(422)->assertJsonPath('error_code', 'category_not_allowed');
        $this->estimate(['category_id' => 99999])->assertStatus(422)->assertJsonPath('error_code', 'invalid_category');
    }

    public function test_a_pickup_outside_every_zone_is_refused_unless_the_admin_allows_it(): void
    {
        $this->zoneAnswer = null;

        $this->estimate()->assertStatus(422)->assertJsonPath('error_code', 'outside_service_area');

        $this->setting('courier_require_service_zone', '0');
        $this->estimate()->assertOk();
    }

    public function test_addresses_chosen_from_search_are_looked_up_once_and_remembered(): void
    {
        $this->maps->shouldReceive('placeDetails')->with('pid-A')->once()->andReturn(new PlaceResult(12.9, 77.6, 'A'));
        $this->maps->shouldReceive('placeDetails')->with('pid-B')->once()->andReturn(new PlaceResult(12.95, 77.6, 'B'));

        $body = ['pickup' => ['place_id' => 'pid-A'], 'dropoff' => ['place_id' => 'pid-B']];
        $first = $this->postJson('/price/estimate', $body)->assertOk()->json('estimate.total');
        $second = $this->postJson('/price/estimate', $body)->assertOk()->json('estimate.total');

        $this->assertEquals($first, $second);
        $this->assertEquals($this->estimate()->json('estimate.total'), $first, 'same points, same price');
    }

    public function test_an_address_that_cannot_be_found_or_a_missing_one_is_refused(): void
    {
        $this->maps->shouldReceive('placeDetails')->with('nope')->andReturn(null);

        $this->postJson('/price/estimate', ['pickup' => ['place_id' => 'nope'], 'dropoff' => $this->pt(12.95, 77.6)])
            ->assertStatus(422)->assertJsonPath('error_code', 'address_not_found');
        $this->postJson('/price/estimate', ['pickup' => ['place_id' => null, 'lat' => 12.9], 'dropoff' => $this->pt(12.95, 77.6)])
            ->assertStatus(422)->assertJsonPath('error_code', 'address_not_found');
        $this->postJson('/price/estimate', ['dropoff' => $this->pt(12.95, 77.6)])->assertStatus(422)->assertJsonValidationErrors('pickup');
        $this->postJson('/price/estimate', ['pickup' => $this->pt(500, 77.6), 'dropoff' => $this->pt(12.95, 77.6)])
            ->assertStatus(422)->assertJsonPath('error_code', 'address_not_found');
    }

    public function test_the_estimate_is_rate_limited(): void
    {
        $last = null;
        for ($i = 0; $i < 21; $i++) {
            $last = $this->estimate();
        }

        $last->assertStatus(429);
    }

    // ---- address search ---------------------------------------------------------------------

    public function test_search_returns_suggestions_and_remembers_a_query_whatever_its_case(): void
    {
        $this->maps->shouldReceive('autocomplete')->once()->andReturn([
            new PlaceSuggestion('p1', 'MG Road, Bengaluru', 'MG Road', 'Bengaluru'),
            new PlaceSuggestion('p2', 'MG Road Metro', 'MG Road Metro', 'Bengaluru', 12.97, 77.6),
        ]);

        $a = $this->getJson('/price/places?q=MG%20Road')->assertOk()->json('places');
        $b = $this->getJson('/price/places?q=mg%20road')->assertOk()->json('places'); // served from cache

        $this->assertSame($a, $b);
        $this->assertSame(['p1', 'p2'], array_column($a, 'id'));
        $this->assertSame('MG Road, Bengaluru', $a[0]['text']);
    }

    public function test_short_or_absurd_queries_never_reach_the_map_provider(): void
    {
        $this->maps->shouldReceive('autocomplete')->never();

        $this->assertSame([], $this->getJson('/price/places?q=MG')->assertOk()->json('places'));
        $this->assertSame([], $this->getJson('/price/places')->assertOk()->json('places'));
        $this->assertSame([], $this->getJson('/price/places?q='.str_repeat('a', 200))->assertOk()->json('places'));
    }

    public function test_a_provider_failure_says_so_and_is_not_cached(): void
    {
        $this->maps->shouldReceive('autocomplete')->once()->andThrow(new \RuntimeException('quota'));
        $this->getJson('/price/places?q=Indiranagar')->assertOk()->assertJson(['places' => [], 'unavailable' => true]);

        $this->maps->shouldReceive('autocomplete')->once()->andReturn([new PlaceSuggestion('p9', 'Indiranagar')]);
        $this->assertSame(['p9'], array_column($this->getJson('/price/places?q=Indiranagar')->json('places'), 'id'));
    }

    public function test_search_never_exposes_the_map_key_or_provider_internals(): void
    {
        $this->maps->shouldReceive('autocomplete')->andReturn([new PlaceSuggestion('p1', 'Somewhere', null, null)]);

        $json = $this->getJson('/price/places?q=Somewhere')->getContent();

        foreach (['key', 'token', 'raw', 'secret'] as $leak) {
            $this->assertStringNotContainsStringIgnoringCase($leak, $json);
        }
    }

    // ---- the page ---------------------------------------------------------------------------

    public function test_the_page_offers_unblocked_translated_categories_sizes_and_express_only_when_priced(): void
    {
        $gifts = CourierParcelCategory::query()->create(['code' => 'gifts', 'surcharge' => 5, 'active' => true, 'sort_order' => 1]);
        $gifts->translations()->create(['locale' => 'en', 'name' => 'Gifts']);
        $gifts->translations()->create(['locale' => 'es', 'name' => 'Regalos']);
        CourierParcelCategory::query()->create(['code' => 'weapons', 'blocked' => true, 'active' => true]);
        CourierParcelCategory::query()->create(['code' => 'old', 'active' => false]);
        $this->app->bind(\Modules\Courier\Http\Controllers\Web\CourierPublicPriceController::class, fn ($app) => new class($app->make(CourierQuoteService::class), $app->make(\Modules\Courier\Services\CourierSettingsService::class), $app->make(CourierZoneResolver::class)) extends \Modules\Courier\Http\Controllers\Web\CourierPublicPriceController {
            protected function shell(\Illuminate\Http\Request $request): array
            {
                return ['selectedLocale' => 'en'];
            }
        });

        $page = $this->get('/price?locale=es', $this->inertia)->assertOk()->json();

        $this->assertSame('pages/landingpage/price', $page['component']);
        $this->assertSame(['Regalos'], array_column($page['props']['options']['categories'], 'name'));
        $this->assertSame(['Small', 'Large'], array_column($page['props']['options']['size_tiers'], 'name'));
        $this->assertFalse($page['props']['options']['express']);
    }
}
