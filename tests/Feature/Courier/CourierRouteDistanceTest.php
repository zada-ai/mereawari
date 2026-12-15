<?php

namespace Tests\Feature\Courier;

use Modules\Courier\Services\CourierQuoteService;
use Modules\Courier\Services\CourierRouteDistance;
use Modules\Courier\Services\CourierSettingsService;

class CourierRouteDistanceTest extends CourierTestCase
{
    private const STOPS = [
        ['latitude' => 12.9000, 'longitude' => 77.6000],
        ['latitude' => 12.9500, 'longitude' => 77.6000],
    ];

    /** A routing source we control: returns what we script and counts calls. */
    private function routes(?float $km, bool $throws = false): CourierRouteDistance
    {
        return new class(app(CourierSettingsService::class), $km, $throws) extends CourierRouteDistance {
            public int $calls = 0;

            public function __construct(CourierSettingsService $s, private ?float $km, private bool $throws)
            {
                parent::__construct($s);
            }

            protected function fetchKm(array $stops): ?float
            {
                $this->calls++;
                if ($this->throws) {
                    throw new \RuntimeException('map provider down');
                }

                return $this->km;
            }
        };
    }

    private function quotes(CourierRouteDistance $routes): CourierQuoteService
    {
        return new CourierQuoteService(app(CourierSettingsService::class), $routes);
    }

    protected function setUp(): void
    {
        parent::setUp();
        \Cache::flush();
        $this->setting('courier_distance_factor', '1.3');
    }

    public function test_real_road_distance_is_used_when_the_provider_has_one(): void
    {
        $km = $this->quotes($this->routes(9.4))->routeDistanceKm(self::STOPS);

        $this->assertEquals(9.4, $km, 'used as-is: the road factor only applies to the estimate');
    }

    public function test_the_straight_line_estimate_is_the_fallback_when_there_is_no_route(): void
    {
        $quotes = $this->quotes($this->routes(null));
        $estimate = $quotes->estimatedDistanceKm(self::STOPS);

        $this->assertEqualsWithDelta($estimate, $quotes->routeDistanceKm(self::STOPS), 0.0001);
        $this->assertGreaterThan(5.5 * 1.25, $estimate, 'straight line ~5.56 km, scaled by 1.3');
    }

    public function test_a_provider_error_never_breaks_pricing(): void
    {
        $quotes = $this->quotes($this->routes(null, throws: true));

        $this->assertEqualsWithDelta($quotes->estimatedDistanceKm(self::STOPS), $quotes->routeDistanceKm(self::STOPS), 0.0001);
    }

    public function test_a_zero_or_nonsense_distance_is_ignored(): void
    {
        $quotes = $this->quotes($this->routes(0.0));

        $this->assertEqualsWithDelta($quotes->estimatedDistanceKm(self::STOPS), $quotes->routeDistanceKm(self::STOPS), 0.0001);
    }

    public function test_the_same_route_is_only_looked_up_once(): void
    {
        $routes = $this->routes(9.4);

        $routes->km(self::STOPS);
        $routes->km(self::STOPS);
        $routes->km([['latitude' => 12.900001, 'longitude' => 77.6], ['latitude' => 12.95, 'longitude' => 77.6]]); // same to 5 d.p.

        $this->assertSame(1, $routes->calls);

        $routes->km([['latitude' => 12.9, 'longitude' => 77.6], ['latitude' => 13.0, 'longitude' => 77.6]]);
        $this->assertSame(2, $routes->calls, 'a different route is looked up');
    }

    public function test_failures_are_not_cached_so_the_next_quote_can_succeed(): void
    {
        $failing = $this->routes(null, throws: true);
        $failing->km(self::STOPS);
        $failing->km(self::STOPS);

        $this->assertSame(2, $failing->calls, 'a failed lookup must be retried');
    }

    public function test_the_routing_switch_turns_it_off_without_calling_the_provider(): void
    {
        $this->setting('courier_use_routing_api', '0');
        $routes = $this->routes(9.4);

        $this->assertNull($routes->km(self::STOPS));
        $this->assertSame(0, $routes->calls);
    }

    public function test_a_single_point_is_not_a_route(): void
    {
        $routes = $this->routes(9.4);

        $this->assertNull($routes->km([self::STOPS[0]]));
        $this->assertSame(0, $routes->calls);
    }

    public function test_the_quote_is_priced_on_the_road_distance(): void
    {
        $this->seedPricing();
        $road = new CourierQuoteService(app(CourierSettingsService::class), $this->routes(10.0));
        $estimate = new CourierQuoteService(app(CourierSettingsService::class), $this->routes(null));
        $input = ['stops' => [
            ['type' => 'pickup', 'latitude' => 12.9, 'longitude' => 77.6],
            ['type' => 'dropoff', 'latitude' => 12.95, 'longitude' => 77.6],
        ], 'parcels' => [['pickup_index' => 0, 'dropoff_index' => 1, 'weight_kg' => 1]]];

        // Estimate first: a successful road lookup is cached for this route, by design.
        $byEstimate = $estimate->quote($input);
        $byRoad = $road->quote($input);

        $this->assertEquals(10.0, $byRoad['distance_km']);
        $this->assertEqualsWithDelta(50 + (10 - 2) * 10, $byRoad['base_fare'] + $byRoad['distance_fare'], 0.01);
        $this->assertNotEquals($byRoad['total_price'], $byEstimate['total_price']);
    }
}
