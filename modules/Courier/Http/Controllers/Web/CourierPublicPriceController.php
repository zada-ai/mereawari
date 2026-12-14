<?php

namespace Modules\Courier\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Maps\MapProviderFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Http\Controllers\Web\Concerns\WrapsLandingPage;
use Modules\Courier\Models\CourierParcelCategory;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Models\CourierSizeTier;
use Modules\Courier\Services\CourierQuoteService;
use Modules\Courier\Services\CourierSettingsService;
use Modules\Courier\Services\CourierZoneResolver;

/**
 * @group Courier-Web-Public-Price
 *
 * The landing site's "what will it cost?" calculator: no account, no booking. It answers with one
 * estimated total, never the driver/platform split or pricing rules, and it never spends on the
 * map provider's directions API (distance is straight line x the road factor).
 *
 * Address search goes through the server so the map key never reaches the browser; it is throttled
 * and cached.
 */
class CourierPublicPriceController extends Controller
{
    use WrapsLandingPage;

    public function __construct(
        private readonly CourierQuoteService $quotes,
        private readonly CourierSettingsService $settings,
        private readonly CourierZoneResolver $zones,
    ) {
    }

    public function show(Request $request): Response
    {
        return Inertia::render('pages/landingpage/price', [
            'options' => [
                'categories' => CourierParcelCategory::query()->with('translations')->where('active', true)->where('blocked', false)
                    ->orderBy('sort_order')->orderBy('id')->get()
                    ->map(fn (CourierParcelCategory $c) => ['id' => $c->id] + $c->translated($request->input('locale', session('selectedLocale'))))->values(),
                'size_tiers' => CourierSizeTier::query()->where('active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name']),
                'express' => CourierPricingRule::query()->where('active', true)->where('service_level', 'express')->exists(),
            ],
        ] + $this->shell($request));
    }

    /** Address suggestions as the visitor types. */
    public function places(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 3 || mb_strlen($q) > 120) {
            return response()->json(['places' => []]);
        }

        $places = Cache::remember('courier:places:'.md5(mb_strtolower($q)), now()->addMinutes(30), function () use ($q) {
            try {
                return collect(MapProviderFactory::active()->autocomplete($q))->take(6)->map(fn ($s) => [
                    'id' => $s->id,
                    'text' => $s->description,
                    'lat' => $s->lat,
                    'lng' => $s->lng,
                ])->values()->all();
            } catch (\Throwable $e) {
                report($e);

                return null; // not cached: the next keystroke may well work
            }
        });

        return $places === null
            ? response()->json(['places' => [], 'unavailable' => true])
            : response()->json(['places' => $places]);
    }

    public function estimate(Request $request): JsonResponse
    {
        $point = ['nullable', 'numeric'];
        $data = $request->validate([
            'pickup' => ['required', 'array'],
            'pickup.lat' => $point, 'pickup.lng' => $point, 'pickup.place_id' => ['nullable', 'string', 'max:300'],
            'dropoff' => ['required', 'array'],
            'dropoff.lat' => $point, 'dropoff.lng' => $point, 'dropoff.place_id' => ['nullable', 'string', 'max:300'],
            'category_id' => ['nullable', 'integer'],
            'size_tier_id' => ['nullable', 'integer'],
            'service_level' => ['nullable', 'in:standard,express'],
        ]);

        try {
            $pickup = $this->resolve($data['pickup']);
            $dropoff = $this->resolve($data['dropoff']);

            $zoneId = $this->zones->zoneIdFor($pickup['lat'], $pickup['lng']);
            if (! $zoneId && $this->settings->bool('courier_require_service_zone', true)) {
                throw new CourierException('outside_service_area', 'Sorry, we do not deliver from that pickup location yet.');
            }

            $quote = $this->quotes->quote([
                'stops' => [
                    ['type' => 'pickup', 'latitude' => $pickup['lat'], 'longitude' => $pickup['lng']],
                    ['type' => 'dropoff', 'latitude' => $dropoff['lat'], 'longitude' => $dropoff['lng']],
                ],
                'parcels' => [array_filter([
                    'pickup_index' => 0, 'dropoff_index' => 1,
                    'category_id' => $data['category_id'] ?? null, 'size_tier_id' => $data['size_tier_id'] ?? null,
                ])],
                'zone_id' => $zoneId,
                'service_level' => $data['service_level'] ?? 'standard',
                'estimate_only' => true,
            ]);
        } catch (CourierException $e) {
            return response()->json(['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }

        // One figure only: nothing that reveals how the fare is split or which rule priced it.
        return response()->json(['success' => true, 'estimate' => [
            'total' => $quote['total_price'],
            'distance_km' => round((float) $quote['distance_km'], 1),
            'service_level' => $quote['service_level'],
            'currency' => $this->currencyFor($zoneId),
        ]]);
    }

    /**
     * A point is either coordinates or a place id from the search. Place ids are looked up through the
     * provider (cached for a day).
     *
     * @return array{lat: float, lng: float}
     *
     * @throws CourierException
     */
    private function resolve(array $point): array
    {
        if (isset($point['lat'], $point['lng']) && $point['lat'] !== null && $point['lng'] !== null) {
            $lat = (float) $point['lat'];
            $lng = (float) $point['lng'];
            if (abs($lat) <= 90 && abs($lng) <= 180) {
                return ['lat' => $lat, 'lng' => $lng];
            }
        }

        if (! empty($point['place_id'])) {
            $found = Cache::remember('courier:place:'.md5((string) $point['place_id']), now()->addDay(), function () use ($point) {
                try {
                    $place = MapProviderFactory::active()->placeDetails((string) $point['place_id']);
                } catch (\Throwable $e) {
                    report($e);

                    return null;
                }

                return ($place && $place->lat !== null && $place->lng !== null) ? ['lat' => (float) $place->lat, 'lng' => (float) $place->lng] : null;
            });
            if ($found) {
                return $found;
            }
        }

        throw new CourierException('address_not_found', 'We could not find that address. Pick one from the suggestions.', 422);
    }

    private function currencyFor(?string $zoneId): ?string
    {
        if (! $zoneId) {
            return null;
        }

        try {
            return \App\Models\Admin\Zone::query()->find($zoneId)?->serviceLocation?->currency_symbol;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
