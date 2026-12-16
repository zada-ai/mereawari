<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Admin\Zone;
use MatanYadaev\EloquentSpatial\Objects\MultiPolygon;
use MatanYadaev\EloquentSpatial\Objects\Polygon;
use MatanYadaev\EloquentSpatial\Objects\LineString;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;
use App\Base\Libraries\QueryFilter\QueryFilterContract;
use App\Base\Filters\Admin\ZoneFilter;
use App\Models\Admin\Setting;
// use MatanYadaev\EloquentSpatial\Objects\MultiPolygon;



class ZoneController extends Controller
{
    //

    public function index()
    {
        $settings = Setting::where('category', 'peak_zone_settings')->get()->pluck('value', 'name')->toArray();
        return inertia('pages/zone/index', ['app_for' => env('APP_FOR'), 'settings' => $settings]);
    }
    public function updateZoneFeature(Request $request)
    {
        $validated = $request->validate([
            'enable_peak_zone_feature' => 'required|boolean',
        ]);

        Setting::updateOrCreate(
            ['name' => 'enable_peak_zone_feature', 'category' => 'peak_zone_settings'],
            ['value' => $validated['enable_peak_zone_feature']]
        );

        return response()->json(['success' => true]);
    }
    public function fetch(QueryFilterContract $queryFilter)
    {
        $query = Zone::query();

        $results = $queryFilter->builder($query)->customFilter(new ZoneFilter)->paginate();
        //   dd($results);
        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }
    public function create()
    {
        bump_memory_for_maps();

        $googleMapKey =  get_map_settings('google_map_key'); // Retrieve the Google Map API key
        $settings = Setting::where('category', 'peak_zone_settings')->get()->pluck('value', 'name')->toArray();

        $map_type = get_map_settings('map_type');
        $existing_coordinates = Zone::flattenExistingCoordinates();

        // dd($existingZones,$existing_coordinates);
        if ($map_type == "open_street_map") {
            return inertia('pages/zone/open-create', [
                'enable_maximum_distance_feature' => get_settings('enable_maximum_distance_feature') == 1,
                'default_lat' => get_settings('default_latitude'),
                'default_lng' => get_settings('default_longitude'),
                'existingZones' => $existing_coordinates,
                'settings' => $settings
            ]);
        } else {
            return inertia('pages/zone/create', [
                'enable_maximum_distance_feature' => get_settings('enable_maximum_distance_feature') == 1,
                'default_lat' => get_settings('default_latitude'),
                'default_lng' => get_settings('default_longitude'),
                'googleMapKey' => $googleMapKey, // Pass the Google Map API key to the Vue component
                'existingZones' => $existing_coordinates,
                'settings' => $settings
            ]);
        }
    }
    public function store(Request $request)
    {
        if (env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized'
            ], 403);
        }
        // dd($request->all());
        $validated = $request->validate(['languageFields' => 'required|array']);
        $created_params = $request->only([
            'service_location_id',
            'unit',
            'maximum_outstation_distance',
            'maximum_distance',
            'peak_zone_radius',
            'peak_zone_duration',
            'peak_zone_history_duration',
            'peak_zone_ride_count',
            'distance_price_percentage',
        ]);
        $created_params['unit'] = (int) $request->unit;
        $set = [];
        if ($request->coordinates == null) {
            throw ValidationException::withMessages(['name' => __('Please Complete the shape before submit')]);
        }

        // Decode the coordinates JSON string
        $decodedCoordinates = json_decode($request->coordinates, true);

        // Check if the decoding was successful
        if ($decodedCoordinates === null) {
            throw ValidationException::withMessages(['coordinates' => __('Invalid coordinates format')]);
        }

        foreach ($decodedCoordinates as $coordinates) {
            $points = [];
            foreach ($coordinates as $key => $coordinate) {

                // Check if the coordinate is an array with exactly two elements (lng, lat)
                if (is_array($coordinate) && count($coordinate) === 2) {

                    if ($key == 0) {
                        $created_params['lat'] = $coordinate[1];
                        $created_params['lng'] = $coordinate[0];
                    }

                    $point = new Point($coordinate[1], $coordinate[0]); // Point(lat, lng)

                    // $check_if_exists = Zone::companyKey()->contains('coordinates', $point)->exists();
                    // if ($check_if_exists) {
                    //     throw ValidationException::withMessages(['zone_name' => __('Coordinates already exists with our exists zone')]);
                    // }
                    $check_if_exists = Zone::companyKey()
                        ->whereRaw(
                            'ST_Contains(coordinates, ST_GeomFromText(?))',
                            [$point->toWkt()]
                        )
                        ->exists();

                    if ($check_if_exists) {
                        throw ValidationException::withMessages([
                            'zone_name' => __('Coordinates already exist in another zone')
                        ]);
                    }

                    $points[] = $point;
                } else {
                    throw ValidationException::withMessages(['coordinates' => __('Invalid coordinate data')]);
                }
            }
            // Close the polygon by repeating the first point
            if (count($points) > 0) {
                array_push($points, $points[0]);
            }

            $lineStrings = [new LineString($points)];
            $set[] = new Polygon($lineStrings);
        }

        $multi_polygon = new MultiPolygon($set);

        $created_params['coordinates'] = $multi_polygon;


        $created_params['name'] = $validated['languageFields']['en'];

        // ZONE-DUP-FIX: same naam (same service location) ya bilkul same nakhsha ho to mana
        $zwName = mb_strtolower(trim((string) $validated['languageFields']['en']));
        $zwDup = Zone::companyKey()->where('service_location_id', $request->service_location_id)
            ->whereRaw('LOWER(TRIM(name)) = ?', [$zwName])->exists();
        if (!$zwDup) {
            try {
                $zwDup = Zone::companyKey()->whereRaw('ST_Equals(coordinates, ST_GeomFromText(?))', [$multi_polygon->toWkt()])->exists();
            } catch (\Throwable $e) {
                $zwDup = false;
            }
        }
        if ($zwDup) {
            throw ValidationException::withMessages(['zone_name' => __('This zone already exists. Please edit the existing zone instead.')]);
        }
        $zone = Zone::create($created_params);
        foreach ($validated['languageFields'] as $code => $language) {
            $translationData[] = ['name' => $language, 'locale' => $code, 'zone_id' => $zone->id];
            $translations_data[$code] = new \stdClass();
            $translations_data[$code]->locale = $code;
            $translations_data[$code]->name = $language;
        }
        $zone->zoneTranslationWords()->insert($translationData);
        $zone->translation_dataset = json_encode($translations_data);
        $zone->save();

        return response()->json(['zone' => $zone], 201);
    }


    // Zones under a given service location. Used by the driver create/edit page
    // to populate the Zone dropdown after a Country/Service-Location is picked.
    public function byServiceLocation($serviceLocationId)
    {
        $allowed = collect(get_user_location_ids(auth()->user()));
        if (!$allowed->contains($serviceLocationId)) {
            return response()->json(['zones' => []]);
        }
        $zones = Zone::where('service_location_id', $serviceLocationId)
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name']);
        return response()->json(['zones' => $zones]);
    }

    // Countries that have at least one service location the current user can access.
    // Used to populate the country filter on the zone list page.
    public function countries()
    {
        $locationIds = get_user_location_ids(auth()->user());
        $countryIds = \App\Models\Admin\ServiceLocation::whereIn('id', $locationIds)->distinct()->pluck('country');
        $countries = \App\Models\Country::whereIn('id', $countryIds)->orderBy('name')->get(['id', 'name', 'code']);
        return response()->json(['countries' => $countries]);
    }

    // Reliable cached city list per ISO2 country code (avoids browser Overpass 429/504 failures).
    public function cities($isoCode)
    {
        $iso = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $isoCode));
        if (strlen($iso) !== 2) {
            return response()->json(['cities' => []]);
        }

        $cacheKey = "zone_cities_v3_{$iso}";
        $cities = \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addDays(30), function () use ($iso) {
            $query = '[out:json][timeout:25];area["ISO3166-1"="' . $iso . '"]->.a;(node["place"="city"](area.a););out;';
            $endpoints = [
                'https://overpass-api.de/api/interpreter',
                'https://overpass.kumi.systems/api/interpreter',
                'https://overpass.osm.ch/api/interpreter',
            ];
            foreach ($endpoints as $url) {
                try {
                    $resp = \Illuminate\Support\Facades\Http::timeout(15)
                        ->withHeaders(['Accept' => 'application/json', 'User-Agent' => 'MereswariAdmin/1.0'])
                        ->asForm()
                        ->post($url, ['data' => $query]);
                    if ($resp->ok() && is_array($resp->json('elements'))) {
                        $seen = [];
                        $list = [];
                        foreach ($resp->json('elements') as $e) {
                            $name = $e['tags']['name:en'] ?? $e['tags']['name'] ?? null;
                            if (!$name || !isset($e['lat'], $e['lon'])) continue;
                            if (preg_match('/\b(district|tehsil|division|county|province|state|governorate|region|prefecture)\b/i', $name)) continue;
                            $key = mb_strtolower($name);
                            if (isset($seen[$key])) continue;
                            $seen[$key] = true;
                            $list[] = [
                                'name' => $name,
                                'lat' => (float) $e['lat'],
                                'lng' => (float) $e['lon'],
                                'population' => (int) ($e['tags']['population'] ?? 0),
                            ];
                        }
                        if (!empty($list)) {
                            usort($list, fn ($a, $b) => ($b['population'] <=> $a['population']) ?: strcasecmp($a['name'], $b['name']));
                            return $list;
                        }
                    }
                } catch (\Throwable $e) {
                    continue;
                }
            }

            // Fallback: countriesnow API using country name from DB
            $countryName = \App\Models\Country::where('code', $iso)->value('name');
            if ($countryName) {
                try {
                    $resp = \Illuminate\Support\Facades\Http::timeout(10)
                        ->post('https://countriesnow.space/api/v0.1/countries/cities', ['country' => $countryName]);
                    if ($resp->ok() && is_array($resp->json('data')) && count($resp->json('data')) > 0) {
                        return collect($resp->json('data'))
                            ->unique()
                            ->sort()
                            ->values()
                            ->map(fn ($name) => ['name' => $name, 'lat' => null, 'lng' => null, 'population' => 0])
                            ->all();
                    }
                } catch (\Throwable $e) {
                }
            }

            // Fallback 2: Nominatim worldwide city search by ISO code (returns lat/lng for every country)
            try {
                $resp = \Illuminate\Support\Facades\Http::timeout(15)
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'User-Agent' => 'MereswariAdmin/1.0 (https://business.mereswari.com)',
                    ])
                    ->get('https://nominatim.openstreetmap.org/search', [
                        'format' => 'json',
                        'countrycodes' => strtolower($iso),
                        'featuretype' => 'city',
                        'limit' => 50,
                        'q' => \App\Models\Country::where('code', $iso)->value('name') ?: $iso,
                    ]);
                if ($resp->ok() && is_array($resp->json())) {
                    $seen = [];
                    $list = [];
                    foreach ($resp->json() as $item) {
                        $name = trim((string) ($item['name'] ?? explode(',', (string) ($item['display_name'] ?? ''))[0]));
                        if ($name === '' || !isset($item['lat'], $item['lon'])) continue;
                        $key = mb_strtolower($name);
                        if (isset($seen[$key])) continue;
                        $seen[$key] = true;
                        $list[] = [
                            'name' => $name,
                            'lat' => (float) $item['lat'],
                            'lng' => (float) $item['lon'],
                            'population' => 0,
                        ];
                    }
                    if (!empty($list)) {
                        return $list;
                    }
                }
            } catch (\Throwable $e) {
            }

            // Static fallback for core operating countries if external APIs are blocked
            $fallbacks = [
                'PK' => [
                    ['name' => 'Karachi', 'lat' => 24.8607, 'lng' => 67.0011],
                    ['name' => 'Lahore', 'lat' => 31.5204, 'lng' => 74.3587],
                    ['name' => 'Islamabad', 'lat' => 33.6844, 'lng' => 73.0479],
                    ['name' => 'Rawalpindi', 'lat' => 33.5651, 'lng' => 73.0169],
                    ['name' => 'Faisalabad', 'lat' => 31.4504, 'lng' => 73.1350],
                    ['name' => 'Multan', 'lat' => 30.1575, 'lng' => 71.5249],
                    ['name' => 'Peshawar', 'lat' => 34.0151, 'lng' => 71.5249],
                    ['name' => 'Quetta', 'lat' => 30.1798, 'lng' => 66.9750],
                    ['name' => 'Gujranwala', 'lat' => 32.1877, 'lng' => 74.1945],
                    ['name' => 'Sialkot', 'lat' => 32.4945, 'lng' => 74.5229],
                    ['name' => 'Bahawalpur', 'lat' => 29.3956, 'lng' => 71.6836],
                    ['name' => 'Rahim Yar Khan', 'lat' => 28.4212, 'lng' => 70.2989],
                    ['name' => 'Sargodha', 'lat' => 32.0836, 'lng' => 72.6711],
                    ['name' => 'Hyderabad', 'lat' => 25.3960, 'lng' => 68.3578],
                    ['name' => 'Sukkur', 'lat' => 27.7052, 'lng' => 68.8574],
                    ['name' => 'Abbottabad', 'lat' => 34.1688, 'lng' => 73.2215],
                    ['name' => 'Mardan', 'lat' => 34.1986, 'lng' => 72.0404],
                    ['name' => 'Sahiwal', 'lat' => 30.6682, 'lng' => 73.1114],
                    ['name' => 'Gujrat', 'lat' => 32.5731, 'lng' => 74.0750],
                    ['name' => 'Okara', 'lat' => 30.8138, 'lng' => 73.4534],
                    ['name' => 'Kasur', 'lat' => 31.1179, 'lng' => 74.4408],
                    ['name' => 'Sheikhupura', 'lat' => 31.7167, 'lng' => 73.9850],
                    ['name' => 'Jhelum', 'lat' => 32.9425, 'lng' => 73.7257],
                    ['name' => 'Larkana', 'lat' => 27.5590, 'lng' => 68.2120],
                    ['name' => 'Mirpur Khas', 'lat' => 25.5276, 'lng' => 69.0159],
                    ['name' => 'Dera Ghazi Khan', 'lat' => 30.0489, 'lng' => 70.6455],
                    ['name' => 'Jhang', 'lat' => 31.2681, 'lng' => 72.3181],
                    ['name' => 'Chiniot', 'lat' => 31.7200, 'lng' => 72.9789],
                    ['name' => 'Wah Cantt', 'lat' => 33.7715, 'lng' => 72.7511],
                    ['name' => 'Mianwali', 'lat' => 32.5839, 'lng' => 71.5370],
                ],
                'GB' => [
                    ['name' => 'London', 'lat' => 51.5074, 'lng' => -0.1278],
                    ['name' => 'Manchester', 'lat' => 53.4808, 'lng' => -2.2426],
                    ['name' => 'Birmingham', 'lat' => 52.4862, 'lng' => -1.8904],
                    ['name' => 'Leeds', 'lat' => 53.8008, 'lng' => -1.5491],
                    ['name' => 'Glasgow', 'lat' => 55.8642, 'lng' => -4.2518],
                    ['name' => 'Liverpool', 'lat' => 53.4084, 'lng' => -2.9916],
                    ['name' => 'Bristol', 'lat' => 51.4545, 'lng' => -2.5879],
                    ['name' => 'Edinburgh', 'lat' => 55.9533, 'lng' => -3.1883],
                ],
                'ZA' => [
                    ['name' => 'Johannesburg', 'lat' => -26.2041, 'lng' => 28.0473],
                    ['name' => 'Cape Town', 'lat' => -33.9249, 'lng' => 18.4241],
                    ['name' => 'Durban', 'lat' => -29.8587, 'lng' => 31.0218],
                    ['name' => 'Pretoria', 'lat' => -25.7479, 'lng' => 28.2293],
                ],
            ];
            return $fallbacks[$iso] ?? [];
        });

        if (empty($cities)) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
        }

        return response()->json(['cities' => $cities]);
    }

    public function cityPolygon(Request $request)
    {
        $city = trim((string) $request->query('city', ''));
        $iso = strtolower(preg_replace('/[^A-Za-z]/', '', (string) $request->query('country_code', '')));
        $lat = $request->query('lat');
        $lng = $request->query('lng');

        if ($city === '' && ($lat === null || $lng === null)) {
            return response()->json(['geojson' => null, 'lat' => null, 'lng' => null]);
        }

        $cacheKey = 'zone_city_poly_v2_' . md5(strtolower($city) . '|' . $iso . '|' . $lat . '|' . $lng);

        $result = \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addDays(30), function () use ($city, $iso, $lat, $lng) {
            $headers = [
                'Accept' => 'application/json',
                'User-Agent' => 'MereswariAdmin/1.0 (https://business.mereswari.com)',
            ];

            $foundLat = is_numeric($lat) ? (float) $lat : null;
            $foundLng = is_numeric($lng) ? (float) $lng : null;
            $bboxFallback = null;

            // 1. Forward search with polygon_geojson=1 (try with countrycodes first, then city + country name)
            if ($city !== '') {
                $countryName = strlen($iso) === 2 ? \App\Models\Country::where('code', strtoupper($iso))->value('name') : null;
                $queries = [
                    array_filter([
                        'format' => 'json',
                        'polygon_geojson' => 1,
                        'limit' => 5,
                        'q' => $city,
                        'countrycodes' => strlen($iso) === 2 ? $iso : null,
                    ]),
                ];
                if ($countryName && stripos($city, $countryName) === false) {
                    $queries[] = [
                        'format' => 'json',
                        'polygon_geojson' => 1,
                        'limit' => 5,
                        'q' => $city . ', ' . $countryName,
                    ];
                }
                foreach ($queries as $params) {
                    try {
                        $resp = \Illuminate\Support\Facades\Http::timeout(15)
                            ->withHeaders($headers)
                            ->get('https://nominatim.openstreetmap.org/search', $params);
                        if ($resp->ok() && is_array($resp->json())) {
                            $items = $resp->json();
                            foreach ($items as $item) {
                                $geo = $item['geojson'] ?? null;
                                if (is_array($geo) && in_array($geo['type'] ?? '', ['Polygon', 'MultiPolygon'], true)) {
                                    return [
                                        'geojson' => $geo,
                                        'lat' => isset($item['lat']) ? (float) $item['lat'] : $foundLat,
                                        'lng' => isset($item['lon']) ? (float) $item['lon'] : $foundLng,
                                    ];
                                }
                            }
                            if (!empty($items[0])) {
                                if ($foundLat === null && isset($items[0]['lat'])) $foundLat = (float) $items[0]['lat'];
                                if ($foundLng === null && isset($items[0]['lon'])) $foundLng = (float) $items[0]['lon'];
                                if ($bboxFallback === null && !empty($items[0]['boundingbox']) && count($items[0]['boundingbox']) === 4) {
                                    $bboxFallback = array_map('floatval', $items[0]['boundingbox']);
                                }
                            }
                        }
                    } catch (\Throwable $e) {
                    }
                }
            }

            // 2. Reverse geocode at zoom 9 (district) then 8 (broader)
            if ($foundLat !== null && $foundLng !== null) {
                foreach ([9, 8] as $zoom) {
                    try {
                        $resp = \Illuminate\Support\Facades\Http::timeout(15)
                            ->withHeaders($headers)
                            ->get('https://nominatim.openstreetmap.org/reverse', [
                                'format' => 'json',
                                'polygon_geojson' => 1,
                                'zoom' => $zoom,
                                'lat' => $foundLat,
                                'lon' => $foundLng,
                            ]);
                        if ($resp->ok()) {
                            $geo = $resp->json('geojson');
                            if (is_array($geo) && in_array($geo['type'] ?? '', ['Polygon', 'MultiPolygon'], true)) {
                                return [
                                    'geojson' => $geo,
                                    'lat' => $foundLat,
                                    'lng' => $foundLng,
                                ];
                            }
                        }
                    } catch (\Throwable $e) {
                    }
                }
            }

            // 3. Bounding-box fallback polygon if Nominatim only returned a point/bbox
            if ($bboxFallback !== null) {
                [$south, $north, $west, $east] = $bboxFallback;
                return [
                    'geojson' => [
                        'type' => 'Polygon',
                        'coordinates' => [[
                            [$west, $south],
                            [$east, $south],
                            [$east, $north],
                            [$west, $north],
                            [$west, $south],
                        ]],
                    ],
                    'lat' => $foundLat,
                    'lng' => $foundLng,
                ];
            }

            return ['geojson' => null, 'lat' => $foundLat, 'lng' => $foundLng];
        });

        // Do not keep empty geojson cached for 30 days
        if (empty($result['geojson'])) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
        }

        return response()->json($result);
    }

    public function list()
    {
        $results = get_user_locations(auth()->user());
        // Attach country ISO code so the Zone Create page can populate a per-country city dropdown.
        $countryCodes = \App\Models\Country::whereIn('id', collect($results)->pluck('country'))->pluck('code', 'id');
        $results = collect($results)->map(function ($location) use ($countryCodes) {
            $location->country_code = $countryCodes[$location->country] ?? null;
            return $location;
        });
        return response()->json(['results' => $results]);
    }
    public function edit($id)
    {
        $zone = Zone::findOrFail($id);
        $googleMapKey = get_map_settings('google_map_key'); // Retrieve the Google Map API key
        $settings = Setting::where('category', 'peak_zone_settings')->get()->pluck('value', 'name')->toArray();

        $existingZones = Zone::companyKey()->where('id', '!=', $id)->get();
        $existing_coordinates = [];

        foreach ($existingZones as $existingZone) {

            $multiPolygon = $existingZone->coordinates;

            if (! $multiPolygon instanceof MultiPolygon) {
                continue;
            }

            foreach ($multiPolygon->getCoordinates() as $polygon) {

                foreach ($polygon as $ring) {

                    $polygonPoints = [];

                    foreach ($ring as $point) {
                        $polygonPoints[] = [
                            'lat' => $point[1], // latitude
                            'lng' => $point[0], // longitude
                        ];
                    }

                    $existing_coordinates[] = $polygonPoints;
                }
            }
        }
        foreach ($zone->zoneTranslationWords as $language) {
            $languageFields[$language->locale]  = $language->name;
        }
        $zone->languageFields = $languageFields ?? null;

        // dd($zone->coordinates);
        $map_type = get_map_settings('map_type');

        if ($map_type == "open_street_map") {
            return inertia('pages/zone/open-edit', [
                'zone' => $zone,
                'enable_maximum_distance_feature' => get_settings('enable_maximum_distance_feature') == 1,
                'default_lat' => get_settings('default_latitude'),
                'default_lng' => get_settings('default_longitude'),
                'existingZones' => $existing_coordinates,
                'settings' => $settings
            ]);
        } else {
            return inertia('pages/zone/edit', [
                'zone' => $zone,
                'enable_maximum_distance_feature' => get_settings('enable_maximum_distance_feature') == 1,
                'default_lat' => get_settings('default_latitude'),
                'default_lng' => get_settings('default_longitude'),
                'existingZones' => $existing_coordinates,
                'googleMapKey' => $googleMapKey,
                'app_for' => env('APP_FOR'),
                'settings' => $settings
            ]);
        }
    }
    public function update(Request $request, Zone $zone)
    {
        if (env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized'
            ], 403);
        }
        // Validate request data
        $validated = $request->validate([
            // 'coordinates' => 'required|array', // Ensure coordinates is required and is an array
            // 'name' => 'required', // Example: Assuming zone_name is required
            'unit' => 'required', // Example: Assuming zone_name is required
            'languageFields' => 'required|array',
        ]);
        $updated_params['unit'] = (int) $request->unit;
        $updated_params['maximum_distance'] = (float) $request->maximum_distance ?? 0;
        $updated_params['maximum_outstation_distance'] = (float) $request->maximum_outstation_distance ?? 0;
        $updated_params['peak_zone_radius'] = (float) $request->peak_zone_radius ?? 0;
        $updated_params['peak_zone_ride_count'] = (float) $request->peak_zone_ride_count ?? 0;
        $updated_params['distance_price_percentage'] = (float) $request->distance_price_percentage ?? 0;
        $updated_params['peak_zone_duration'] = (float) $request->peak_zone_duration ?? 0;
        $updated_params['peak_zone_history_duration'] = (float) $request->peak_zone_history_duration ?? 0;

        // Prepare updated parameters
        $updated_params['service_location_id'] = $request->service_location_id;

        $set = [];

        if ($request->coordinates == null) {
            throw ValidationException::withMessages(['name' => __('Please Complete the shape before submit')]);
        }

        // Decode the coordinates JSON string
        $decodedCoordinates = json_decode($request->coordinates, true);

        // Check if the decoding was successful
        if ($decodedCoordinates === null) {
            throw ValidationException::withMessages(['coordinates' => __('Invalid coordinates format')]);
        }

        foreach ($decodedCoordinates as $coordinates) {
            $points = [];
            foreach ($coordinates as $key => $coordinate) {

                // Check if the coordinate is an array with exactly two elements (lng, lat)
                if (is_array($coordinate) && count($coordinate) === 2) {

                    if ($key == 0) {
                        $updated_params['lat'] = $coordinate[1];
                        $updated_params['lng'] = $coordinate[0];
                    }

                    $point = new Point($coordinate[1], $coordinate[0]); // Point(lat, lng)

                    // $check_if_exists = Zone::companyKey()->contains('coordinates', $point)->where('id','!=',$zone->id)->exists();
                    // if ($check_if_exists) {
                    //     throw ValidationException::withMessages(['zone_name' => __('Coordinates already exists with our exists zone')]);
                    // }
                    $check_if_exists = Zone::companyKey()
                        ->where('id', '!=', $zone->id)
                        ->whereRaw(
                           'ST_Contains(
                                coordinates,
                                ST_GeomFromText(?)
                            )',
                            [$point->toWkt()]
                        )
                        ->exists();

                    if ($check_if_exists) {
                        throw ValidationException::withMessages([
                            'zone_name' => __('Coordinates already exist with another zone')
                        ]);
                    }

                    $points[] = $point;
                } else {
                    throw ValidationException::withMessages(['coordinates' => __('Invalid coordinate data')]);
                }
            }
            // Close the polygon by repeating the first point
            if (count($points) > 0) {
                array_push($points, $points[0]);
            }

            $lineStrings = [new LineString($points)];
            $set[] = new Polygon($lineStrings);
        }


        // Create a MultiPolygon from the set of polygons
        $multi_polygon = new MultiPolygon($set);

        // Update additional parameters
        $updated_params['name'] = $validated['languageFields']['en'];
        $updated_params['coordinates'] = $multi_polygon;
        // Update New translated names
        $zone->zoneTranslationWords()->delete();
        foreach ($validated['languageFields'] as $code => $language) {
            $translationData[] = ['name' => $language, 'locale' => $code, 'zone_id' => $zone->id];
            $translations_data[$code] = new \stdClass();
            $translations_data[$code]->locale = $code;
            $translations_data[$code]->name = $language;
        }
        $zone->zoneTranslationWords()->insert($translationData);
        $updated_params['translation_dataset'] = json_encode($translations_data);
        // Update the zone with the updated parameters
        $zone->update($updated_params);

        // Return a response indicating success
        return response()->json(['zone' => $zone], 200);
    }
    public function destroy(Zone $zone)
    {
        if (env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized'
            ], 403);
        }
        $zone->delete();

        return response()->json([
            'successMessage' => 'Zone deleted successfully',
        ]);
    }
    public function updateStatus(Request $request)
    {
        if (env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized'
            ], 403);
        }
        // dd($request->all());
        Zone::where('id', $request->id)->update(['active' => $request->status]);

        return response()->json([
            'successMessage' => 'Zone status updated successfully',
        ]);
    }
    public function map($id)
    {
        $zone = Zone::findOrFail($id);
        $googleMapKey = get_map_settings('google_map_key'); // Retrieve the Google Map API key
        // dd($googleMapKey);
        // Pass the zone data and Google Map API key to the Inertia view
        // dd($requestData);
        $map_type = get_map_settings('map_type');

        if ($map_type == "open_street_map") {

            return inertia('pages/zone/open-map', [
                'zone' => $zone,
            ]);
        } else {

            return inertia('pages/zone/map', [
                'zone' => $zone,
                'googleMapKey' => $googleMapKey, // Pass the Google Map API key to the Vue component
            ]);
        }
    }
}
