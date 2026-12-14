<?php

namespace Tests\Feature\Home;

use App\Services\HomeHubsService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * "Popular nearby" on Home: stores from every switched-on delivery service merged into one rail, in the order each
 * service ranks them, with the shortest delivery time reported for the header pill. Each service's own discovery
 * service is replaced by a stand-in here, so this checks the merging and the switches, not the stores' SQL.
 */
class HomeHubsTest extends TestCase
{
    /** @var array<string, int> service => number of times it was asked */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Schema::create('settings', function ($t) {
            $t->increments('id');
            $t->string('name')->unique();
            $t->string('category')->nullable();
            $t->text('value')->nullable();
            $t->string('field')->nullable();
            $t->text('option_value')->nullable();
            $t->string('group_name')->nullable();
            $t->timestamps();
        });
    }

    private function switchOn(string ...$services): void
    {
        foreach ($services as $s) {
            DB::table('settings')->updateOrInsert(['name' => HomeHubsService::SOURCES[$s]['setting']], ['value' => '1']);
        }
        Cache::flush();
    }

    /** @param list<array<string, mixed>> $stores */
    private function stand_in(string $service, array $stores, ?\Throwable $fail = null): void
    {
        $this->app->instance(HomeHubsService::SOURCES[$service]['class'], new class($this, $service, $stores, $fail) {
            public function __construct(private object $test, private string $service, private array $stores, private ?\Throwable $fail)
            {
            }

            public function paginate(array $params): LengthAwarePaginator
            {
                $this->test->record($this->service, $params);
                if ($this->fail) {
                    throw $this->fail;
                }

                return new LengthAwarePaginator(collect($this->stores)->map(fn ($s) => (object) $s), count($this->stores), 4);
            }
        });
    }

    public function record(string $service, array $params): void
    {
        $this->asked[$service] = ($this->asked[$service] ?? 0) + 1;
        $this->assertSame('popular', $params['sort']);
        $this->assertSame(HomeHubsService::STATS_PER_SERVICE, $params['per_page']);
    }

    private function store(int $id, string $name, float $km = 1.0, int $mins = 20, float $rating = 4.5): array
    {
        return ['id' => $id, 'name' => $name, 'logo_url' => null, 'rating' => $rating, 'distance_km' => $km, 'estimated_delivery_mins' => $mins, 'has_active_offers' => false];
    }

    private function nearby(int $limit = 6): array
    {
        return app(HomeHubsService::class)->nearby(11.05, 76.99, $limit);
    }

    public function test_the_rail_mixes_the_services_in_rank_order(): void
    {
        $this->switchOn('food', 'grocery', 'pharmacy');
        $this->stand_in('food', [$this->store(1, 'F1'), $this->store(2, 'F2')]);
        $this->stand_in('grocery', [$this->store(11, 'G1'), $this->store(12, 'G2')]);
        $this->stand_in('pharmacy', [$this->store(21, 'P1')]);

        $r = $this->nearby();

        $this->assertSame(['F1', 'G1', 'P1', 'F2', 'G2'], array_column($r['hubs'], 'name'));
        $this->assertSame(['food', 'grocery', 'pharmacy', 'food', 'grocery'], array_column($r['hubs'], 'service'));
        $this->assertSame(['food', 'grocery', 'pharmacy'], $r['services']);
    }

    public function test_each_store_carries_its_cover_picture_and_a_short_list_of_tags(): void
    {
        $this->switchOn('food', 'grocery', 'pharmacy');
        $this->stand_in('food', [$this->store(1, 'F1') + ['banner_url' => 'https://x/f1.jpg', 'cuisine_names' => 'Burgers, American, Desserts, Pizza']]);
        $this->stand_in('grocery', [$this->store(11, 'G1') + ['tag_names' => ' Supermarket ,, Fresh Organic ']]);
        $this->stand_in('pharmacy', [$this->store(21, 'P1')]);

        $hubs = $this->nearby()['hubs'];

        $this->assertSame('https://x/f1.jpg', $hubs[0]['cover_url']);
        $this->assertSame(['Burgers', 'American', 'Desserts'], $hubs[0]['tags'], 'at most three, trimmed');
        $this->assertNull($hubs[1]['cover_url']);
        $this->assertSame(['Supermarket', 'Fresh Organic'], $hubs[1]['tags'], 'blanks are dropped');
        $this->assertNull($hubs[2]['cover_url']);
        $this->assertSame([], $hubs[2]['tags']);
    }

    public function test_a_service_that_is_switched_off_is_not_even_asked(): void
    {
        $this->switchOn('food');                         // grocery and pharmacy stay off
        $this->stand_in('food', [$this->store(1, 'F1')]);
        $this->stand_in('grocery', [$this->store(11, 'G1')]);
        $this->stand_in('pharmacy', [$this->store(21, 'P1')]);

        $r = $this->nearby();

        $this->assertSame(['F1'], array_column($r['hubs'], 'name'));
        $this->assertSame(['food' => 1], $this->asked);
    }

    public function test_one_failing_service_leaves_the_others(): void
    {
        $this->switchOn('food', 'grocery');
        $this->stand_in('food', [], new \RuntimeException('db down'));
        $this->stand_in('grocery', [$this->store(11, 'G1')]);

        $r = $this->nearby();

        $this->assertSame(['G1'], array_column($r['hubs'], 'name'));
        $this->assertSame(['grocery'], $r['services']);
    }

    public function test_the_limit_applies_and_the_nearest_time_looks_at_every_store_not_just_the_shown_ones(): void
    {
        $this->switchOn('food', 'grocery');
        $this->stand_in('food', [$this->store(1, 'F1', mins: 40), $this->store(2, 'F2', mins: 35)]);
        $this->stand_in('grocery', [$this->store(11, 'G1', mins: 50), $this->store(12, 'G2', mins: 9)]);

        $r = $this->nearby(2);

        $this->assertSame(['F1', 'G1'], array_column($r['hubs'], 'name'));
        $this->assertSame(9, $r['nearest_eta_mins']);     // G2 is not in the rail but is the closest
    }

    public function test_nothing_nearby_gives_an_empty_rail_and_no_time(): void
    {
        $this->switchOn('food');
        $this->stand_in('food', []);

        $r = $this->nearby();

        $this->assertSame([], $r['hubs']);
        $this->assertNull($r['nearest_eta_mins']);
    }

    public function test_the_payload_has_what_the_app_needs_and_limit_is_clamped(): void
    {
        $this->switchOn('food');
        $this->stand_in('food', [$this->store(1, 'F1', km: 1.2, mins: 18, rating: 4.46)]);

        $hub = $this->nearby(999)['hubs'][0];

        $this->assertSame(['service', 'id', 'name', 'logo_url', 'cover_url', 'tags', 'rating', 'distance_km', 'eta_mins', 'has_offers'], array_keys($hub));
        $this->assertSame(4.5, $hub['rating']);
        $this->assertSame(1.2, $hub['distance_km']);
        $this->assertSame(18, $hub['eta_mins']);
        $this->assertCount(1, $this->nearby(0)['hubs']);   // 0 is raised to 1
    }

    public function test_the_endpoint_validates_the_location_and_answers_with_the_rail(): void
    {
        $this->getJson('/api/v1/home/hubs')->assertStatus(422);
        $this->getJson('/api/v1/home/hubs?lat=95&lng=10')->assertStatus(422);
        $this->getJson('/api/v1/home/hubs?lat=11&lng=76&limit=50')->assertStatus(422);

        $this->switchOn('food');
        $this->stand_in('food', [$this->store(1, 'F1', mins: 18)]);

        $this->getJson('/api/v1/home/hubs?lat=11.05&lng=76.99')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.name', 'F1')
            ->assertJsonPath('meta.nearest_eta_mins', 18)
            ->assertJsonPath('meta.services', ['food']);
    }

    public function test_each_service_reports_its_quickest_and_slowest_delivery_across_all_nearby_stores(): void
    {
        $this->switchOn('food', 'grocery', 'pharmacy');
        // Six food stores: only four reach the rail, but the range must cover all six.
        $this->stand_in('food', [
            $this->store(1, 'F1', mins: 30), $this->store(2, 'F2', mins: 25), $this->store(3, 'F3', mins: 28),
            $this->store(4, 'F4', mins: 27), $this->store(5, 'F5', mins: 15), $this->store(6, 'F6', mins: 55),
        ]);
        $this->stand_in('grocery', [$this->store(11, 'G1', mins: 20)]);
        $this->stand_in('pharmacy', [$this->store(21, 'P1', mins: 0)]);   // no usable time

        $r = $this->nearby();

        $this->assertSame(['min_mins' => 15, 'max_mins' => 55], $r['eta_ranges']['food']);
        $this->assertSame(['min_mins' => 20, 'max_mins' => 20], $r['eta_ranges']['grocery']);
        $this->assertArrayNotHasKey('pharmacy', $r['eta_ranges']);
        $this->assertSame(15, $r['nearest_eta_mins']);
        $this->assertCount(4, array_filter($r['hubs'], fn ($h) => $h['service'] === 'food'));
    }

    public function test_the_endpoint_exposes_the_ranges_and_an_empty_object_when_there_are_none(): void
    {
        $this->switchOn('food');
        $this->stand_in('food', [$this->store(1, 'F1', mins: 20), $this->store(2, 'F2', mins: 30)]);

        $this->getJson('/api/v1/home/hubs?lat=11.05&lng=76.99')
            ->assertOk()
            ->assertJsonPath('meta.eta_ranges.food.min_mins', 20)
            ->assertJsonPath('meta.eta_ranges.food.max_mins', 30);

        $this->stand_in('food', []);
        // With no usable times it must stay a JSON object, not an empty array, for the app to read as a map.
        $this->assertStringContainsString('"eta_ranges":{}', $this->getJson('/api/v1/home/hubs?lat=11.05&lng=76.99')->getContent());
    }
}
