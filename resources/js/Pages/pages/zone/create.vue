<template>
    <Layout>
        <Head title="Zones" />
        <PageHeader :title="$t('create')" :pageTitle="$t('zone')"  pageLink="/zones" />
        <div class="row">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-body">
                        <form @submit.prevent="handleSubmit">
                            <div class="mb-3">
                                <label for="service_location" class="form-label">{{$t("service_location")}}</label>
                                <select class="form-select" id="service_location" v-model="form.service_location_id">
                                    <option value="" disabled>{{$t('select_service_location')}}</option>
                                    <option v-for="location in serviceLocations" :key="location.id" :value="location.id">{{ location.name }}</option>
                                </select>
                                <span v-if="form.errors.service_location_id" class="text-danger">{{ form.errors.service_location_id }}</span>
                            </div>
                            <div class="mb-3">
                                <label for="city_select" class="form-label">City</label>
                                <select
                                    id="city_select"
                                    class="form-select"
                                    v-model="selectedCity"
                                    @change="onCityDropdownChange"
                                    :disabled="!form.service_location_id || loadingCities"
                                >
                                    <option value="" disabled>Select a city</option>
                                    <option v-for="c in cities" :key="c.name" :value="c.name">{{ c.name }}</option>
                                </select>
                                <small v-if="loadingCities" class="text-muted">Loading cities…</small>
                                <small v-else-if="drawingCity" class="text-muted">Drawing zone…</small>
                                <small v-else-if="form.service_location_id && !cities.length" class="text-muted">No cities found for this country</small>
                            </div>
                            <ul class="nav nav-tabs nav-tabs-custom nav-success nav-justified" role="tablist">
                                <BRow v-for="language in languages" :key="language.code">
                                <BCol lg="12">
                                    <li class="nav-item" role="presentation">
                                    <a class="nav-link" @click="setActiveTab(language.label)"
                                        :class="{ active: activeTab === language.label }" role="tab" aria-selected="true">
                                        {{ language.label }}
                                    </a>
                                    </li>
                                </BCol>
                                </BRow>
                            </ul>
                            <div class="tab-content text-muted" v-for="language in languages" :key="language.code">
                                <div v-if="activeTab === language.label" class="tab-pane active show" :id="`${language.label}`"
                                role="tabpanel">
                                <div class="col-sm-6 mt-3">
                                    <div class="mb-3">
                                    <label :for="`name-${language.code}`" class="form-label">{{$t("name")}}</label>
                                    <input type="text" class="form-control" :placeholder="$t('enter_name_in', {language: `${language.label}`})"
                                        :id="`name-${language.code}`" v-model="form.languageFields[language.code]"
                                        :required="language.code === 'en'">
                                    </div>
                                </div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="select_unit" class="form-label">{{$t("select_unit")}}</label>
                                <select id="select_unit" class="form-select" v-model="form.unit">
                                    <option disabled value="">{{$t("choose_unit")}}</option>
                                    <option value=1>{{$t("kilo_meter")}}</option>
                                    <option value=2>{{$t("miles")}}</option>
                                </select>
                                <span v-if="form.errors.unit" class="text-danger">{{ form.errors.unit }}</span>
                            </div>
                            <div class="mb-3" v-if="enable_maximum_distance_feature">
                                <label for="maximum_distance" class="form-label">{{$t("maximum_distance")}}
                                    <span class="text-danger">*</span>
                                </label>
                                <input type="number" step="any" class="form-control" :placeholder="$t('enter_maximum_distance')" id="maximum_distance" v-model.number="form.maximum_distance">
                                <span v-if="form.errors.enter_maximum_distance" class="text-danger">{{ form.errors.enter_maximum_distance }}</span>
                            </div>
                            <div class="mb-3" v-if="enable_maximum_distance_feature">
                                <label for="maximum_outstation_distance" class="form-label">{{$t("maximum_outstation_distance")}}
                                    <span class="text-danger">*</span>
                                </label>
                                <input type="number" step="any" class="form-control" :placeholder="$t('enter_maximum_outstation_distance')" id="maximum_outstation_distance" v-model.number="form.maximum_outstation_distance">
                                <span v-if="form.errors.maximum_outstation_distance" class="text-danger">{{ form.errors.maximum_outstation_distance }}</span>
                            </div>
                            <div class="row" v-if="enable_peak_zone_feature">
                                <div class="col-sm-6">
                                    <div class="mb-3">
                                    <label for="peak_zone_ride_count" class="form-label">{{$t("peak_zone_ride_count")}}
                                        <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <input type="number" :readonly="app_for === 'demo'" class="form-control" 
                                        :placeholder="$t('enter_peak_zone_ride_count')" id="peak_zone_ride_count"
                                        v-model="form.peak_zone_ride_count"/>
                                        <span v-if="form.errors.peak_zone_ride_count" class="text-danger">{{ form.errors.peak_zone_ride_count }}</span>
                                    </div>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="mb-3">
                                    <label for="peak_zone_radius" class="form-label">{{$t("peak_zone_radius")}}
                                        <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                    <input type="number" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_peak_zone_radius')" id="peak_zone_radius" 
                                    v-model="form.peak_zone_radius"
                                    />
                                    <span v-if="form.errors.peak_zone_radius" class="text-danger">{{ form.errors.peak_zone_radius }}</span>
                                    </div>
                                </div>
                                </div> 
                                </div> 
                                <div class="row" v-if="enable_peak_zone_feature">
                                <div class="col-sm-6">
                                    <div class="mb-3">
                                    <label for="peak_zone_history_duration" class="form-label">{{$t("peak_zone_history_duration")}}
                                        <span class="text-danger">*</span>
                                    </label>
                                    <input type="number" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_peak_zone_history_duration')" id="peak_zone_history_duration" 
                                    v-model="form.peak_zone_history_duration"
                                    />
                                    <span v-if="form.errors.peak_zone_history_duration" class="text-danger">{{ form.errors.peak_zone_history_duration }}</span>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="mb-3">
                                    <label for="peak_zone_duration" class="form-label">{{$t("peak_zone_duration")}}
                                        <span class="text-danger">*</span>
                                        </label>
                                    <div class="input-group">
                                    <input type="number" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_peak_zone_duration')" id="peak_zone_duration" 
                                    v-model="form.peak_zone_duration"
                                    />
                                    <span v-if="form.errors.peak_zone_duration" class="text-danger">{{ form.errors.peak_zone_duration }}</span>
                                    </div>
                                </div>
                                </div> 
                                <div class="row" v-if="enable_peak_zone_feature">

                                <div class="col-sm-6">
                                    <div class="mb-3">
                                    <label for="distance_price_percentage" class="form-label">{{$t("distance_price_percentage")}}
                                        <span class="text-danger">*</span>
                                        <a href="" class="text-success" data-bs-toggle="modal" data-bs-target="#surge">{{$t("how_it_works")}}</a>
                                    </label>
                                    <div class="input-group">
                                    <input type="number" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_distance_price_percentage')" id="distance_price_percentage" 
                                    v-model="form.distance_price_percentage"
                                    />
                                    <span v-if="form.errors.distance_price_percentage" class="text-danger">{{ form.errors.distance_price_percentage }}</span>
                                    </div>
                                </div>
                                </div> 
                                </div>
                                </div>
                            <div class="text-end">
                                <button type="submit" class="btn btn-primary" :disabled="saving">{{ saving ? $t("save") + "..." : $t("save") }}</button>
                            </div>
                            <div class="mb-3">
                                <span v-if="form.errors.coordinates" class="text-danger">{{ form.errors.coordinates }}</span>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 col-md-10 col-sm-10">
                <div class="card">
                    <div class="card-body">
                        <div class="autocomplete-container">
                        <div class="input-group">
                            <input
                            type="text"
                            class="form-control"
                            v-model="search"
                            :placeholder="$t('search_for_a_city')"
                            id="pac-input"
                            autocomplete="off"
                            @input="handleInput"
                            />
                        </div>
                        <div v-if="suggestions.length > 0" class="autocomplete-results">
                            <div
                            v-for="suggestion in suggestions"
                            :key="suggestion.placeId"
                            class="autocomplete-item"
                            @click="selectSuggestion(suggestion)"
                            >
                            {{ suggestion.formattedAddress }}
                            </div>
                        </div>
                        </div>
                        <div id="map" style="height: 400px;position: relative;z-index: 10;"></div>
                        <div class="col-lg-1 col-md-2 col-sm-2" style="position:absolute;z-index: 50;top:20%;">
                            <div class=" d-flex align-items-center">
                                <div class="card-body">
                                    <BButton @click="changeDrawingMode('grab')" class="align-center btn-dark border border-light" data-bs-toggle="tooltip" data-bs-placement="right" title="Select"> <i class="bx bxs-hand-up fs-16"></i> </BButton>
                                </div>
                            </div>
                            <div class=" d-flex align-items-center">
                                <div class="card-body">
                                    <BButton @click="changeDrawingMode('draw')" class="align-center btn-dark border border-light" data-bs-toggle="tooltip" data-bs-placement="right" title="Add"> <i class="bx bx-plus fs-16"></i> </BButton>
                                </div>
                            </div>
                            <div class=" d-flex align-items-center">
                                <div class="card-body">
                                    <BButton @click="removeSelectedPolygon" class="align-center btn-dark border border-light" data-bs-toggle="tooltip" data-bs-placement="right" title="Remove selected polygon"> <i class="bx bx-x fs-16"></i> </BButton>
                                </div>
                            </div>
                            <div class=" d-flex align-items-center">
                                <div class="card-body">
                                    <BButton @click="removeAllPolygons" class="align-center btn-dark border border-light" data-bs-toggle="tooltip" data-bs-placement="right" title="Remove all"> <i class="bx bx-trash fs-16"></i> </BButton>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <div class="alert alert-warning f-18" role="alert">
                            <strong>Avoid drawing multiple zones that overlap with each other.</strong>
                        </div>
                    </div>
                </div>
            </div>
            
        </div>
        <div v-if="successMessage" class="custom-alert alert alert-success alert-border-left fade show" role="alert" id="alertMsg">
        <div class="alert-content">
          <i class="ri-notification-off-line me-3 align-middle"></i>
          <strong>Success</strong> - {{ successMessage }}
          <button type="button" class="btn-close btn-close-success" @click="dismissMessage" aria-label="Close Success Message"></button>
        </div>
      </div>
      <div v-if="alertMessage" class="custom-alert alert alert-danger alert-border-left fade show" role="alert" id="alertMsg">
        <div class="alert-content">
          <i class="ri-notification-off-line me-3 align-middle"></i>
          <strong>Alert</strong> - {{ alertMessage }}
          <button type="button" class="btn-close btn-close-danger" @click="dismissMessage" aria-label="Close Alert Message"></button>
        </div>
      </div>

      <!-- surge % Modals -->
<div id="surge" class="modal fade" tabindex="-1" aria-labelledby="surgeLabel" aria-hidden="true" style="display: none;">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"> </button>
            </div>
            <div class="modal-body">
                <h5 class="fs-15">
                  Peak Zone Surge Percentage
                </h5>
                <p class="text-muted"> The percentage with which the price per distance increases when the ride is created within the peakzone </p>
            </div>

        </div><!-- /.modal-content -->
    </div><!-- /.modal-dialog -->
</div><!-- /.modal -->
    </Layout>
</template>


<script>
import { Head, useForm, router } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import { ref, onMounted, computed, watch } from "vue";
import { useSharedState } from '@/composables/useSharedState'; // Import the composable
import axios from "axios";
import Swal from "sweetalert2";
import { useI18n } from 'vue-i18n';
import { polygon } from 'leaflet';

export default {
    components: {
        Layout,
        PageHeader,
        Head,
    },
    props: {
        googleMapKey: String, // Define the googleMapKey prop
        successMessage: String,
        default_lat:String,
        default_lng:String,
        alertMessage: String,
        existingZones: Array,
        enable_maximum_distance_feature: Boolean,
        settings: Object,
    },
    setup(props) {
        const { googleMapKey } = props;
        const { t } = useI18n();
        const { languages, fetchData } = useSharedState(); // Destructure the shared state
        const activeTab = ref('English');
        const enable_peak_zone_feature = ref(props.settings.enable_peak_zone_feature == 1);
        const form = useForm({
            service_location_id: "",
            languageFields:  {},
            unit: "",
            maximum_outstation_distance: props.enable_maximum_distance_feature ? '' : 0,
            maximum_distance: props.enable_maximum_distance_feature ? '' : 0,


        });
        const successMessage = ref(props.successMessage || '');
        const alertMessage = ref(props.alertMessage || '');
        const serviceLocations = ref([]);
        const search = ref('');
        const suggestions = ref([]);
        const map = ref(null);
        let polygons = [];
        const drawingManager = ref(null);
        const selectedPolygon = ref(null);

        const handleInput = () =>{
            
            if (search.value.length < 3) {
                suggestions.value = [];
                }else{
                setTimeout(() => {
                    fetchAutocompleteResults(search.value);
                }, 300);
            }
        }
        const fetchAutocompleteResults = (search) => {

            const apiUrl = `https://places.googleapis.com/v1/places:autocomplete`;
                const headers = {
                    "Content-Type": "application/json",
                    "X-Goog-Api-Key": props.googleMapKey,
                    "X-Goog-FieldMask": "suggestions.placePrediction.placeId,suggestions.placePrediction.place,suggestions.placePrediction.text",
                };
                const requestData = {
                    input: search,
                };

                fetch(apiUrl, {
                    method: "POST",
                    headers: headers,
                    body: JSON.stringify(requestData),
                })
                    .then((response) => response.json())
                    .then((data) => {
                        if(data.suggestions?.length>0) {
                            suggestions.value = data.suggestions.filter(suggestion => suggestion.placePrediction).map(suggestion => ({
                                placeId: suggestion.placePrediction.placeId,
                                formattedAddress: suggestion.placePrediction.text.text,
                            }));
                        }
                    })
                    .catch((error) => {
                    console.error("Error fetching autocomplete results:", error);
                    })
        }
        // Draw one or more polygons (rings = array of arrays of [lng, lat]) as editable google.maps.Polygons.
        const drawPolygonRings = (rings) => {
            rings.forEach(ring => {
                const path = ring.map(([lng, lat]) => ({ lat, lng }));
                const poly = new google.maps.Polygon({
                    paths: path,
                    fillColor: "#0000FF",
                    fillOpacity: 0.3,
                    strokeWeight: 1,
                    clickable: true,
                    editable: false,
                    zIndex: 1,
                    map: map.value,
                });
                polygons.push(poly);
                attachClickListener(poly);
            });
        };

        // Convert a Nominatim result whose geojson is Polygon/MultiPolygon into an array of outer rings.
        const ringsFromGeojson = (geojson) => {
            if (!geojson) return null;
            if (geojson.type === 'Polygon') return [geojson.coordinates[0]];
            if (geojson.type === 'MultiPolygon') return geojson.coordinates.map(p => p[0]);
            return null;
        };

        // Ask OpenStreetMap Nominatim for the administrative boundary polygon of a place.
        // Tries in order: forward search on full query, forward search on the first token,
        // then reverse geocode at multiple zoom levels around the given point. Returns rings or null.
        const fetchCityPolygonRings = async (query, lat, lng, countryCode = '') => {
            // 1. Server-cached Nominatim proxy (avoids browser CORS/rate-limit & handles null lat/lng)
            try {
                const params = { city: query };
                if (countryCode) params.country_code = countryCode;
                if (lat != null && lng != null) {
                    params.lat = lat;
                    params.lng = lng;
                }
                const { data } = await axios.get('/zones/city-polygon', { params });
                if (data && data.geojson) {
                    const serverRings = ringsFromGeojson(data.geojson);
                    if (serverRings && serverRings.length) return serverRings;
                }
                if (lat == null && data && data.lat != null) lat = data.lat;
                if (lng == null && data && data.lng != null) lng = data.lng;
            } catch (e) {
                console.warn('Server city-polygon proxy failed, falling back to direct Nominatim', e);
            }

            const tryForward = async (q) => {
                try {
                    const url = 'https://nominatim.openstreetmap.org/search'
                        + '?format=json&polygon_geojson=1&limit=5&q=' + encodeURIComponent(q);
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    const hit = (data || []).find(
                        r => r.geojson && (r.geojson.type === 'Polygon' || r.geojson.type === 'MultiPolygon')
                    );
                    return hit ? ringsFromGeojson(hit.geojson) : null;
                } catch (e) {
                    console.warn('Nominatim forward search failed', e);
                    return null;
                }
            };

            const tryReverse = async (zoom) => {
                try {
                    const url = 'https://nominatim.openstreetmap.org/reverse'
                        + '?format=json&polygon_geojson=1&zoom=' + zoom
                        + '&lat=' + lat + '&lon=' + lng;
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    return ringsFromGeojson(data && data.geojson);
                } catch (e) {
                    console.warn('Nominatim reverse geocode failed', e);
                    return null;
                }
            };

            // 1. Forward search using Google's full formatted address
            let rings = await tryForward(query);
            if (rings) return rings;

            // 2. Reverse geocode around the point. Prefer district-level (9) then broader (8).
            //    Skipping zoom=10 (often returns a sub-city tehsil) and zoom=6 (too broad) keeps
            //    this to at most two extra calls, well within Nominatim's 1 req/sec rate limit.
            if (lat != null && lng != null) {
                for (const z of [9, 8]) {
                    rings = await tryReverse(z);
                    if (rings) return rings;
                }
            }

            return null;
        };

        const selectSuggestion = async(suggestion) => {

            const headers = {
                    "X-Goog-Api-Key": props.googleMapKey,
                    "X-Goog-FieldMask": "viewport,location",
                };
            const query = suggestion.formattedAddress;

            // Fire the Google place details + Nominatim polygon requests in parallel.
            let placeData = null;
            try {
                const resp = await fetch(
                    `https://places.googleapis.com/v1/places/${suggestion.placeId}?fields=viewport,location`,
                    { headers }
                );
                placeData = await resp.json();
            } catch (err) {
                console.error("Error fetching place details:", err);
            }

            search.value = '';
            suggestions.value = [];

            if (!placeData || !placeData.location) return;

            // Clear any previously drawn polygons so a new search replaces the shape.
            removeAllPolygons();

            const position = new google.maps.LatLng(placeData.location.latitude, placeData.location.longitude);
            map.value.setCenter(position);

            // 1) Try real administrative boundary from OpenStreetMap
            const rings = await fetchCityPolygonRings(query, placeData.location.latitude, placeData.location.longitude);

            if (rings && rings.length) {
                drawPolygonRings(rings);
                // Fit map to drawn polygons
                const bounds = new google.maps.LatLngBounds();
                rings.forEach(ring => ring.forEach(([lng, lat]) => bounds.extend({ lat, lng })));
                map.value.fitBounds(bounds);
                return;
            }

            // 2) Fallback: draw a rectangle from Google's viewport (works for any place)
            if (placeData.viewport && placeData.viewport.high && placeData.viewport.low) {
                const { low, high } = placeData.viewport;
                const rect = [[low.longitude, low.latitude],
                              [high.longitude, low.latitude],
                              [high.longitude, high.latitude],
                              [low.longitude, high.latitude],
                              [low.longitude, low.latitude]];
                drawPolygonRings([rect]);
                map.value.fitBounds(new google.maps.LatLngBounds(
                    new google.maps.LatLng(low.latitude, low.longitude),
                    new google.maps.LatLng(high.latitude, high.longitude),
                ));
            } else {
                map.value.setZoom(15);
            }
        }

        const fetchServiceLocations = async () => {
            const response = await axios.get('list');
            serviceLocations.value = response.data.results;
        };

        // --- Per-country cities dropdown (Create only) ---
        const cities = ref([]);
        const selectedCity = ref('');
        const loadingCities = ref(false);
        const drawingCity = ref(false);
        const cityCache = {}; // isoCode -> cities[]

        const fetchCitiesForCountry = async (isoCode) => {
            if (!isoCode) { cities.value = []; return; }
            if (cityCache[isoCode]) { cities.value = cityCache[isoCode]; return; }
            // Check localStorage cache (7 days) so Overpass API rate limits don't block repeat zone creation.
            const storageKey = 'zone_cities_v3_' + isoCode;
            try {
                const cached = JSON.parse(localStorage.getItem(storageKey) || 'null');
                if (cached && Array.isArray(cached.list) && cached.list.length && (Date.now() - cached.ts) < 7 * 86400 * 1000) {
                    cityCache[isoCode] = cached.list;
                    cities.value = cached.list;
                    return;
                }
            } catch (e) {}
            loadingCities.value = true;

            // 1. Try reliable server-cached endpoint first (avoids browser Overpass 429/504 rate limits).
            try {
                const srvRes = await axios.get(`/zones/cities/${encodeURIComponent(isoCode)}`);
                const srvList = srvRes?.data?.cities || [];
                if (Array.isArray(srvList) && srvList.length) {
                    cityCache[isoCode] = srvList;
                    try { localStorage.setItem(storageKey, JSON.stringify({ ts: Date.now(), list: srvList })); } catch (e) {}
                    cities.value = srvList;
                    loadingCities.value = false;
                    return;
                }
            } catch (e) {
                console.warn('Backend /zones/cities failed, falling back to Overpass', e);
            }

            // POST body form so long queries don't hit URL-length limits.
            // Cities only (skip towns) to keep the payload small for big countries like IN, US, BR.
            // `out;` (default body) is required — `out tags;` omits lat/lon on nodes, which we need.
            const query = '[out:json][timeout:60];'
                + 'area["ISO3166-1"="' + isoCode + '"]->.a;'
                + '(node["place"="city"](area.a););'
                + 'out;';

            const endpoints = [
                'https://overpass-api.de/api/interpreter',
                'https://overpass.kumi.systems/api/interpreter',
                'https://overpass.osm.ch/api/interpreter',
            ];

            const tryEndpoint = async (url) => {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'data=' + encodeURIComponent(query),
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const text = await res.text();
                // Overpass returns XML/HTML on error; guard the JSON.parse.
                if (!text || text.trimStart().startsWith('<')) {
                    throw new Error('Non-JSON response from Overpass');
                }
                return JSON.parse(text);
            };

            let data = null;
            for (const url of endpoints) {
                try {
                    data = await tryEndpoint(url);
                    break;
                } catch (err) {
                    console.warn('Overpass endpoint failed', url, err.message);
                }
            }

            if (!data) {
                console.error('All Overpass endpoints failed for', isoCode);
                cities.value = [];
                loadingCities.value = false;
                return;
            }

            const seen = new Set();
            const list = (data.elements || [])
                .filter(e => e.tags && (e.tags['name:en'] || e.tags.name) && typeof e.lat === 'number' && typeof e.lon === 'number')
                .map(e => ({
                    name: e.tags['name:en'] || e.tags.name,
                    lat: e.lat,
                    lng: e.lon,
                    population: parseInt(e.tags.population || '0', 10) || 0,
                }))
                // Only real city-sounding names — drop anything OSM tagged as city but named "X District/Tehsil/Division/County".
                .filter(c => !/\b(district|tehsil|division|county|province|state|governorate|region|prefecture)\b/i.test(c.name))
                // De-duplicate on name (some OSM areas have multiple `place=city` nodes near each other)
                .filter(c => {
                    const key = c.name.toLowerCase();
                    if (seen.has(key)) return false;
                    seen.add(key);
                    return true;
                })
                .sort((a, b) => b.population - a.population || a.name.localeCompare(b.name));
            cityCache[isoCode] = list;
            if (list.length) {
                try { localStorage.setItem(storageKey, JSON.stringify({ ts: Date.now(), list })); } catch (e) {}
            }
            cities.value = list;
            loadingCities.value = false;
        };

        watch(() => form.service_location_id, (newId) => {
            selectedCity.value = '';
            cities.value = [];
            // Switching service location should also wipe any city polygon already drawn.
            if (map.value) removeAllPolygons();
            if (!newId) return;
            const loc = serviceLocations.value.find(l => l.id === newId);
            if (loc && loc.country_code) fetchCitiesForCountry(loc.country_code);
        });

        const onCityDropdownChange = async () => {
            const cityName = selectedCity.value;
            if (!cityName) return;
            const city = cities.value.find(c => c.name === cityName);
            if (!city || !map.value) return;

            // Clear any previously drawn polygons so switching cities replaces the shape
            // instead of stacking multiple polygons on top of each other.
            removeAllPolygons();

            // Mirror the picked city into the search box for visual feedback
            search.value = city.name;
            suggestions.value = [];
            if (city.lat != null && city.lng != null) {
                map.value.setCenter(new google.maps.LatLng(city.lat, city.lng));
            }
            const loc = serviceLocations.value.find(l => l.id === form.service_location_id);
            const countryCode = loc?.country_code || '';
            drawingCity.value = true;
            try {
                const rings = await fetchCityPolygonRings(city.name, city.lat, city.lng, countryCode);
                if (rings && rings.length) {
                    drawPolygonRings(rings);
                    const bounds = new google.maps.LatLngBounds();
                    rings.forEach(ring => ring.forEach(([lng, lat]) => bounds.extend({ lat, lng })));
                    map.value.fitBounds(bounds);
                } else {
                    map.value.setZoom(11);
                }
            } finally {
                drawingCity.value = false;
            }
        };

        
        const attachClickListener = (polygon) => {
            google.maps.event.addListener(polygon, 'click', () => {
                if (selectedPolygon.value === polygon) return;

                // Reset styles for all polygons
                polygons.forEach((poly) => {
                    poly.setOptions({ fillColor: "#0000FF", editable: false });
                });

                // Highlight and select the clicked polygon
                polygon.setOptions({ fillColor: "#00FF00", editable: true });
                selectedPolygon.value = polygon;
            });
        };

        const initializeDrawingManager = () => {
            drawingManager.value = new google.maps.drawing.DrawingManager({
                drawingMode: google.maps.drawing.OverlayType.POLYGON,
                drawingControl: false,
                drawingControlOptions: {
                    position: google.maps.ControlPosition.TOP_CENTER,
                    drawingModes: [google.maps.drawing.OverlayType.POLYGON],
                },
                polygonOptions: {
                    fillColor: "#0000FF",
                    fillOpacity: 0.3,
                    strokeWeight: 1,
                    clickable: true,
                    editable: false,
                    zIndex: 1,
                },
            });
            drawingManager.value.setMap(map.value);

            google.maps.event.addListener(drawingManager.value, 'overlaycomplete', function(event) {
                if (event.type === google.maps.drawing.OverlayType.POLYGON) {
                    
                    polygons.push(event.overlay);

                    attachClickListener(event.overlay);
                }
            });
        };

        const initializeMap = () => {
            map.value = new google.maps.Map(document.getElementById('map'), {
                center: { lat: parseFloat(props.default_lat), lng: parseFloat(props.default_lng) },
                zoom: 10,
            });

            props.existingZones.forEach((polygon) => {

                new google.maps.Polygon({
                    paths: polygon,
                    fillColor: "#FF0000",
                    fillOpacity: 0.5,
                    strokeWeight: 1,
                    clickable: false,
                    editable: false,
                    zIndex: 1,
                    map: map.value,
                });

            })

            initializeDrawingManager();
        };

        const changeDrawingMode = (option) => {
            if(drawingManager.value){
                let mode = option == 'draw' ? google.maps.drawing.OverlayType.POLYGON : null;
                drawingManager.value.setDrawingMode(mode);
            }
        }

        const removeSelectedPolygon = () => {
            if(selectedPolygon.value){
                const index = polygons.indexOf(selectedPolygon.value);
                changeDrawingMode('grab');
                if (index > -1) {
                    polygons[index].setMap(null);
                    polygons.splice(index, 1);  // Remove from polygons array
                }
            }
        }
        const removeAllPolygons = () => {
            polygons.forEach(polygon => {
                polygon.setMap(null);
                selectedPolygon.value = null;
            });
            polygons = [];
        }
        const saving = ref(false); // ZONE-SAVE-FIX: ek click = ek save
        const handleSubmit = async () => {
            if (saving.value) return;
            saving.value = true;
            alertMessage.value = '';
            try { await handleSubmitInner(); } finally { saving.value = false; }
        };
        const handleSubmitInner = async () => {
            const errors = validateForm();
            if (Object.keys(errors).length === 0) {
                try {
                    if (polygons.length === 0) {
                        alertMessage.value = t('at_least_one_completed_polygon_is_required');
                        return;
                    }

                    const coordinates = polygons.map(polygon =>
                        polygon.getPath().getArray().map(latLng => [
                            latLng.lng(),
                            latLng.lat()
                        ])
                    );

                    const formData = {
                        ...form.data(),
                        coordinates: JSON.stringify(coordinates)
                    };

                    const response = await axios.post('/zones/store', formData);
                    if (response.status === 201) {
                        successMessage.value = t('zone_created_successfully');
                        Swal.fire({
                            icon: 'success',
                            title: t('success'),
                            text: t('zone_created_successfully'),
                            timer: 1500,
                            showConfirmButton: false,
                        });
                        form.reset();
                        setTimeout(() => router.get('/zones'), 1500);
                    } else {
                        alertMessage.value = t('failed_to_create_zone');
                    }
                } catch (error) {
                    if (error.response && error.response.status === 403) {
                        alertMessage.value = error.response.data.alertMessage;
                        setTimeout(()=>{
                            router.get('/zones');
                        },5000)
                    }else if (error.response && error.response.status === 422) {
                        alertMessage.value = error.response.data.message;
                        form.errors = {
                            coordinates : error.response.data.message,
                        }
                    }else{
                        form.errors = {};
                        alertMessage.value = (error.response && error.response.data && error.response.data.message) || t('failed_to_create_zone_catch');
                        console.error(t('error_updating_zone'), error);
                    }
                }
            } else {
                form.errors = errors;
                alertMessage.value = Object.values(errors)[0] || t('please_fill_all_required_fields');
            }
        };
        const setActiveTab = (tab) => {
        activeTab.value = tab;
        }
        onMounted(async () => {
        if (Object.keys(languages).length == 0) {
            await fetchData();
        }
        });

        const validateForm = () => {
            const { service_location_id, unit, maximum_distance, maximum_outstation_distance } = form;
            const errors = {};
            if (!unit) {
                errors.unit = t('unit_is_required');
            } else {
                delete errors.unit;
            }
            if (!service_location_id) {
                errors.service_location_id = t('service_location_is_required');
            }else{
                delete errors.service_location_id;
            }
            if (polygons.length === 0) {
                errors.coordinates = t('at_least_one_completed_polygon_is_required');
            }else{
                delete errors.coordinates;
            }
            if(props.enable_maximum_distance_feature){
                if (!maximum_distance) {
                    errors.maximum_distance = t('required');
                } else {
                    delete errors.maximum_distance;
                }
                if (!maximum_outstation_distance) {
                    errors.maximum_outstation_distance = t('required');
                }else{
                    delete errors.maximum_outstation_distance;
                }
            }


            return errors;
        };

        onMounted(() => {
        
            fetchServiceLocations();
            if (!googleMapKey) {
                console.error(t('google_map_api_key_is_null_or_undefined'));
                return;
            }

            // Load Google Maps API script dynamically
            const script = document.createElement('script');
            script.src = `https://maps.googleapis.com/maps/api/js?key=${googleMapKey}&libraries=places,drawing&v=3.64`;
            script.onload = () => {
                initializeMap();
            };
            document.head.appendChild(script);
            
        });
        return {
            form,
            successMessage,
            alertMessage,
            saving,
            handleSubmit,
            serviceLocations,
            search,
            suggestions,
            handleInput,
            selectSuggestion,
            setActiveTab,
            removeAllPolygons,
            removeSelectedPolygon,
            changeDrawingMode,
            activeTab,
            languages,
            enable_peak_zone_feature,
            cities,
            selectedCity,
            loadingCities,
            drawingCity,
            onCityDropdownChange,
        };
    },
    computed: {
    selectedUnitLabel() {
        if (this.form.unit == 1) return this.$t("kilo_meter")
        if (this.form.unit == 2) return this.$t("miles")
        return ""
    }
},
};
</script>


<style scoped>
.text-danger {
    padding-top: 5px;
}
.autocomplete-container {
  position: relative;
}

.autocomplete-results {
  border: 1px solid #ccc;
  max-height: 200px;
  overflow-y: auto;
  position: absolute;
  width: 100%;
  background-color: white;
  z-index: 1000;
}

.autocomplete-item {
  padding: 5px;
  cursor: pointer;
}

.autocomplete-item:hover {
  background-color: #f0f0f0;
}
</style>
