<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * @group Service-Home-Hubs
 *
 * "Popular nearby" for the customer app's Home: the best-rated, most-ordered open stores around a point, merged
 * from every delivery service that is installed and switched on (food, grocery, pharmacy), one rail instead of
 * three. Each service ranks its own stores with its own discovery service, so the zone, radius, open-hours and
 * approval rules stay exactly the ones that service already applies; this class only merges the answers.
 *
 * It also reports the shortest delivery time among everything nearby, which the app shows as the header pill.
 * A service that is off, missing or failing simply contributes nothing.
 */
class HomeHubsService
{
    /** How many top stores of each service are shown on the rail. */
    public const PER_SERVICE = 4;

    /** How many stores are asked of each service, so the delivery-time range covers everything nearby. */
    public const STATS_PER_SERVICE = 12;

    public const MAX_LIMIT = 12;

    /** How many cuisines / tags the store card shows. */
    public const MAX_TAGS = 3;

    /**
     * service key => [discovery service class, add-on setting key (config key, default), config key].
     *
     * @var array<string, array{class: class-string, setting: string, config: string}>
     */
    public const SOURCES = [
        'food' => ['class' => 'Modules\\FoodDelivery\\Services\\StoreDiscoveryService', 'setting' => 'food-delivery-addon', 'config' => 'food-delivery.setting_key'],
        'grocery' => ['class' => 'Modules\\Grocery\\Services\\StoreDiscoveryService', 'setting' => 'grocery-delivery-addon', 'config' => 'grocery.setting_key'],
        'pharmacy' => ['class' => 'Modules\\Pharmacy\\Services\\StoreDiscoveryService', 'setting' => 'pharmacy-delivery-addon', 'config' => 'pharmacy.setting_key'],
    ];

    /**
     * @return array{hubs: list<array<string, mixed>>, nearest_eta_mins: int|null, services: list<string>, eta_ranges: array<string, array{min_mins: int, max_mins: int}>}
     */
    public function nearby(float $lat, float $lng, int $limit = 6): array
    {
        $limit = min(max($limit, 1), self::MAX_LIMIT);

        /** @var array<string, list<array<string, mixed>>> $byService */
        $byService = [];
        /** @var array<string, array{min_mins: int, max_mins: int}> $ranges */
        $ranges = [];
        foreach (self::SOURCES as $service => $source) {
            $found = $this->fromService($service, $source, $lat, $lng);
            if ($found['hubs'] !== []) {
                $byService[$service] = $found['hubs'];
            }
            if ($found['range'] !== null) {
                $ranges[$service] = $found['range'];
            }
        }

        // Round-robin by rank so the rail mixes the services instead of showing one service's stores first.
        $merged = [];
        for ($rank = 0; count($merged) < $limit; $rank++) {
            $added = false;
            foreach ($byService as $hubs) {
                if (isset($hubs[$rank]) && count($merged) < $limit) {
                    $merged[] = $hubs[$rank];
                    $added = true;
                }
            }
            if (! $added) {
                break;
            }
        }

        $mins = array_column($ranges, 'min_mins');

        return [
            'hubs' => $merged,
            'nearest_eta_mins' => $mins === [] ? null : (int) min($mins),
            'services' => array_keys($byService),
            'eta_ranges' => $ranges,
        ];
    }

    /** "Burgers, American, Desserts" as a short list for the card's tag line. */
    private function tags(?string $names): array
    {
        return array_slice(array_values(array_filter(array_map('trim', explode(',', (string) $names)), fn ($t) => $t !== '')), 0, self::MAX_TAGS);
    }

    /**
     * @param  array{class: class-string, setting: string, config: string}  $source
     * @return array{hubs: list<array<string, mixed>>, range: array{min_mins: int, max_mins: int}|null}
     */
    private function fromService(string $service, array $source, float $lat, float $lng): array
    {
        if (! class_exists($source['class']) || (int) get_settings(config($source['config'], $source['setting'])) !== 1) {
            return ['hubs' => [], 'range' => null];
        }

        try {
            $stores = app($source['class'])->paginate(['lat' => $lat, 'lng' => $lng, 'per_page' => self::STATS_PER_SERVICE, 'sort' => 'popular'])->getCollection();
        } catch (Throwable $e) {
            Log::warning('home hubs: service failed', ['service' => $service, 'error' => $e->getMessage()]);

            return ['hubs' => [], 'range' => null];
        }

        $etas = $stores->map(fn ($s) => isset($s->estimated_delivery_mins) ? (int) $s->estimated_delivery_mins : 0)->filter(fn ($m) => $m > 0);

        // Only the shown stores need their cuisines / tags (the rest just feed the delivery-time range).
        $shown = $stores->take(self::PER_SERVICE);
        $shown->each(function ($s) use ($service) {
            if ($s instanceof \Illuminate\Database\Eloquent\Model) {
                $s->loadMissing($service === 'food' ? 'cuisines' : 'tags');
            }
        });

        $hubs = $shown->map(fn ($s) => [
            'service' => $service,
            'id' => (int) $s->id,
            'name' => (string) $s->name,
            'logo_url' => $s->logo_url ?? null,
            'cover_url' => $s->banner_url ?? null,
            'tags' => $this->tags($s->cuisine_names ?? $s->tag_names ?? ''),
            'rating' => $s->rating !== null ? round((float) $s->rating, 1) : null,
            'distance_km' => isset($s->distance_km) ? (float) $s->distance_km : null,
            'eta_mins' => isset($s->estimated_delivery_mins) ? (int) $s->estimated_delivery_mins : null,
            'has_offers' => (bool) ($s->has_active_offers ?? false),
        ])->values()->all();

        return [
            'hubs' => $hubs,
            'range' => $etas->isEmpty() ? null : ['min_mins' => (int) $etas->min(), 'max_mins' => (int) $etas->max()],
        ];
    }
}
