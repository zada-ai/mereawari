<script>
import { Head, useForm, router } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import Pagination from "@/Components/Pagination.vue";
import { ref } from "vue";
import axios from "axios";
import imageUpload from "@/Components/widgets/imageUpload.vue";
import Swal from "sweetalert2";

import Multiselect from "@vueform/multiselect";
import FormValidation from "@/Components/FormValidation.vue";
import { useI18n } from 'vue-i18n';
import { BCardBody, BCardHeader } from 'bootstrap-vue-next';


export default {
  components: {
    Layout,
    PageHeader,
    Head,
    Pagination,
    Multiselect,
    FormValidation,
    imageUpload,
  },
  props: {
    successMessage: String,
    alertMessage: String,
    app_for: String,
    settings: Object,
    validate: Function,
  },
  setup(props) {
    const { t } = useI18n();
    const form = useForm({
      map_type: props.settings ? props.settings.map_type || "" : "",
      google_map_key: props.settings ? props.settings.google_map_key || "" : "",
      google_map_key_for_distance_matrix: props.settings ? props.settings.google_map_key_for_distance_matrix || "" : "",
      mapbox_public_key: props.settings ? props.settings.mapbox_public_key || "" : "",
      mapbox_secret_key: props.settings ? props.settings.mapbox_secret_key || "" : "",
      map_provider_v2_enabled: props.settings
        ? (props.settings.map_provider_v2_enabled === '1' || props.settings.map_provider_v2_enabled === 1 || props.settings.map_provider_v2_enabled === true)
        : true,
    });
    const validationRules = {
      map_type: { required: true },
    };
    const validationRef = ref(null);
    const errors = ref({});
    const successMessage = ref(props.successMessage || '');
    const alertMessage = ref(props.alertMessage || '');
    const map_type = ref();
    const showGoogleHints = ref(true);
    const showMapboxHints = ref(true);

    const dismissMessage = () => {
      successMessage.value = "";
      alertMessage.value = "";
    };

    const handleSubmit = async () => {
      if (props.app_for == "demo") {
        Swal.fire(t('error'), t('you_are_not_authorised'), 'error');
        return;
      }
      errors.value = validationRef.value.validate();
      if (Object.keys(errors.value).length > 0) {
        return;
      }
      try {
        let formData = new FormData();
        formData.append('map_type', form.map_type);
        formData.append('google_map_key', form.google_map_key);
        formData.append('google_map_key_for_distance_matrix', form.google_map_key_for_distance_matrix);
        formData.append('mapbox_public_key', form.mapbox_public_key || '');
        formData.append('mapbox_secret_key', form.mapbox_secret_key || '');
        formData.append('map_provider_v2_enabled', form.map_provider_v2_enabled ? '1' : '0');
        const response = await axios.post(`/map-setting/update`, formData);
        if (response.status === 201) {
          successMessage.value = t('map_settings_created_successfully');
          form.reset();
          router.get('/map-setting');
        } else {
          alertMessage.value = t('failed_to_create_map_settings');
        }
      } catch (error) {
        if (error.response && error.response.status === 422) {
          errors.value = error.response.data.errors;
        } else {
          console.error(t('error_creating_map_settings'), error);
          alertMessage.value = t('failed_to_create_map_settings_catch');
        }
      }
    };

    return {
      form,
      successMessage,
      alertMessage,
      handleSubmit,
      dismissMessage,
      selectedMapType: ref(null),
      validationRules,
      validationRef,
      errors,
      map_type,
      showGoogleHints,
      showMapboxHints,
    };
  },
  mounted() {
    const googlemapkey = document.getElementById('google_map_key');
    if (!googlemapkey) return;
    const observer = new MutationObserver((mutations) => {
      mutations.forEach((mutation) => {
        if (mutation.attributeName === 'type' && googlemapkey.type !== 'password') {
          googlemapkey.type = 'password';
        }
      });
    });
    observer.observe(googlemapkey, { attributes: true });
  }
};
</script>

<template>
  <Layout>
    <Head title="Map Settings" />
    <PageHeader :title="$t('map_settings')" :pageTitle="$t('map_settings')" />
    <BRow>
      <BCard v-if="app_for === 'demo'" no-body id="tasksList">
        <BCardHeader class="border-0">
          <div class="alert bg-warning border-warning fs-18" role="alert">
            <strong> {{$t('note')}} : <em> {{$t('actions_restricted_due_to_demo_mode')}}</em> </strong>
          </div>
        </BCardHeader>
      </BCard>
      <BCol lg="12">
        <form @submit.prevent="handleSubmit">
          <FormValidation :form="form" :rules="validationRules" ref="validationRef">
            <BCard no-body id="tasksList">
              <BCardHeader>
                <h4 class="border-0">{{$t("choose_map_type")}}</h4>
              </BCardHeader>
              <BCardBody>
                <div class="row">
                  <div class="col-lg-4">
                    <div class="mb-5">
                      <div class="card rounded border border-2 shadow-lg" style="width: 19rem;">
                        <label class="google_map">
                          <img class="rounded p-2" alt="google_map" src="@assets/images/google-map.jpg" width="100%" height="250px">
                          <h5 class="text-center mt-3">{{$t("google_map")}}</h5>
                          <div class="form-check form-check-success" style="margin-left: 140px;">
                            <input type="radio" :disabled="app_for === 'demo'" name="map_type" value="google_map" class="form-check-input" v-model="form.map_type">
                          </div>
                        </label>
                      </div>
                    </div>
                  </div>
                  <div class="col-lg-4">
                    <div class="mb-5">
                      <div class="card rounded border border-2 shadow-lg" style="width: 19rem;">
                        <label class="open-street-map">
                          <img class="rounded p-2" alt="open-street-map" src="@assets/images/open-street-map.png" width="100%" height="250px">
                          <h5 class="text-center mt-3">{{$t("open_Street")}}</h5>
                          <div class="form-check form-check-success" style="margin-left: 140px;">
                            <input type="radio" :disabled="app_for === 'demo'" name="map_type" value="open_street_map" class="form-check-input" v-model="form.map_type">
                          </div>
                        </label>
                      </div>
                    </div>
                  </div>
                  <div class="col-lg-4">
                    <div class="mb-5">
                      <div class="card rounded border border-2 shadow-lg" style="width: 19rem;">
                        <label class="mapbox_map">
                          <div class="rounded p-2 d-flex align-items-center justify-content-center bg-light" style="width:100%;height:250px;">
                            <h3 class="mb-0">Mapbox</h3>
                          </div>
                          <h5 class="text-center mt-3">Mapbox</h5>
                          <div class="form-check form-check-success" style="margin-left: 140px;">
                            <input type="radio" :disabled="app_for === 'demo'" name="map_type" value="mapbox" class="form-check-input" v-model="form.map_type">
                          </div>
                        </label>
                      </div>
                    </div>
                  </div>
                </div>
              </BCardBody>
            </BCard>

            <!-- Google APIs -->
            <BCard class="mt-3">
              <BCardHeader class="d-flex justify-content-between align-items-center">
                <h4 class="border-0 mb-0">{{$t("google_map_apis")}}</h4>
                <button type="button" class="btn btn-sm btn-soft-info" @click="showGoogleHints = !showGoogleHints">
                  {{ showGoogleHints ? 'Hide hints' : 'Show how to create keys' }}
                </button>
              </BCardHeader>
              <BCardBody>
                <div v-if="showGoogleHints" class="alert alert-info border-info mb-4 key-hint-box">
                  <h5 class="alert-heading fs-15">How to create Google API keys</h5>
                  <ol class="mb-2 ps-3">
                    <li>Open <a href="https://console.cloud.google.com/google/maps-apis/credentials" target="_blank" rel="noopener">Google Cloud Console → Credentials</a></li>
                    <li>Create (or select) a project, then enable billing.</li>
                    <li>Enable these APIs for this product stack:
                      <ul class="mt-1">
                        <li><strong>Maps JavaScript API</strong> — admin / web maps</li>
                        <li><strong>Places API</strong> (and Places API New if prompted) — autocomplete</li>
                        <li><strong>Geocoding API</strong> — address ↔ coordinates</li>
                        <li><strong>Directions API</strong> / <strong>Routes API</strong> — polylines</li>
                        <li><strong>Distance Matrix API</strong> — ETA &amp; fare distance</li>
                      </ul>
                    </li>
                    <li>Create two keys if you want separation (recommended):
                      <ul class="mt-1">
                        <li><strong>Web key</strong> — restrict by HTTP referrer; use for “Web apps” field</li>
                        <li><strong>Server key</strong> — restrict by IP; use for “Distance Matrix” field</li>
                      </ul>
                    </li>
                    <li>Optional: restrict each key to only the APIs listed above.</li>
                  </ol>
                  <p class="mb-0 small text-muted">Docs: <a href="https://developers.google.com/maps/documentation/javascript/get-api-key" target="_blank" rel="noopener">Get an API key</a></p>
                </div>

                <div class="row">
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="google_map_key" class="form-label">{{$t("google_map_key_for_web_apps")}}
                        <span class="text-danger">*</span>
                      </label>
                      <input type="password" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_google_map_key_for_web_apps')" id="google_map_key" v-model="form.google_map_key" />
                      <small class="text-muted">Browser / Flutter Maps SDK key (Maps JavaScript + Places + Geocoding).</small>
                    </div>
                  </div>
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="google_map_key_for_distance_matrix" class="form-label">{{$t("google_map_key_for_distance_matrix")}}</label>
                      <input type="password" class="form-control" :placeholder="$t('enter_google_map_key_for_distance_matrix')" id="google_map_key_for_distance_matrix" v-model="form.google_map_key_for_distance_matrix" />
                      <small class="text-muted">Server key for Distance Matrix, Directions / Routes.</small>
                    </div>
                  </div>
                </div>
              </BCardBody>
            </BCard>

            <!-- Mapbox tokens -->
            <BCard class="mt-3">
              <BCardHeader class="d-flex justify-content-between align-items-center">
                <h4 class="border-0 mb-0">Mapbox tokens</h4>
                <button type="button" class="btn btn-sm btn-soft-info" @click="showMapboxHints = !showMapboxHints">
                  {{ showMapboxHints ? 'Hide hints' : 'Show how to create tokens' }}
                </button>
              </BCardHeader>
              <BCardBody>
                <div v-if="showMapboxHints" class="alert alert-info border-info mb-4 key-hint-box">
                  <h5 class="alert-heading fs-15">How to create Mapbox tokens</h5>
                  <p class="mb-2">
                    Open <a href="https://account.mapbox.com/access-tokens/" target="_blank" rel="noopener">Mapbox → Access tokens</a>
                    → <strong>Create a token</strong>. Use two tokens (public for clients, secret for the server).
                  </p>

                  <div class="row g-3">
                    <div class="col-md-6">
                      <div class="p-3 bg-white border rounded h-100">
                        <h6 class="fw-semibold">1) Public token <code>pk.*</code></h6>
                        <p class="small mb-2">Paste into <strong>Mapbox Public Token</strong>. Safe for apps/web when URL-restricted.</p>
                        <p class="small mb-1 fw-semibold">Enable these PUBLIC scopes:</p>
                        <ul class="small mb-2">
                          <li><code>styles:read</code> — load Mapbox styles / GL maps</li>
                          <li><code>styles:tiles</code> — raster / static tiles used by Flutter &amp; Leaflet</li>
                          <li><code>fonts:read</code> — map fonts / glyphs</li>
                        </ul>
                        <p class="small mb-0 text-muted">
                          Optional: add URL restrictions for your admin domain and app deep links.
                          Do <em>not</em> put secret scopes on a public token.
                        </p>
                      </div>
                    </div>
                    <div class="col-md-6">
                      <div class="p-3 bg-white border rounded h-100">
                        <h6 class="fw-semibold">2) Secret token <code>sk.*</code></h6>
                        <p class="small mb-2">Paste into <strong>Mapbox Secret Token</strong>. Server-only — never ship in the app.</p>
                        <p class="small mb-1 fw-semibold">Enable the same PUBLIC scopes as above, plus:</p>
                        <ul class="small mb-2">
                          <li><code>styles:read</code></li>
                          <li><code>styles:tiles</code></li>
                          <li><code>fonts:read</code></li>
                        </ul>
                        <p class="small mb-1 fw-semibold">Used by this platform for:</p>
                        <ul class="small mb-2">
                          <li>Geocoding API (forward / reverse / search)</li>
                          <li>Directions API (routes &amp; polylines)</li>
                          <li>Directions Matrix API (ETA / distance)</li>
                        </ul>
                        <p class="small mb-0 text-muted">
                          Geocoding, Directions, and Matrix do not need extra secret scopes
                          (<code>tokens:write</code>, <code>downloads:read</code>, etc. Leave those <strong>unchecked</strong>
                          unless you need them for other Mapbox tools.
                        </p>
                      </div>
                    </div>
                  </div>

                  <div class="mt-3 p-3 border rounded bg-light">
                    <p class="mb-1 fw-semibold small">Minimum checklist (secret token)</p>
                    <div class="row small">
                      <div class="col-md-4">
                        <div class="form-check">
                          <input class="form-check-input" type="checkbox" checked disabled>
                          <label class="form-check-label"><code>styles:read</code></label>
                        </div>
                        <div class="form-check">
                          <input class="form-check-input" type="checkbox" checked disabled>
                          <label class="form-check-label"><code>styles:tiles</code></label>
                        </div>
                        <div class="form-check">
                          <input class="form-check-input" type="checkbox" checked disabled>
                          <label class="form-check-label"><code>fonts:read</code></label>
                        </div>
                      </div>
                      <div class="col-md-8">
                        <p class="mb-1">Leave unchecked for this product:</p>
                        <code class="small">tokens:read</code>,
                        <code class="small">tokens:write</code>,
                        <code class="small">uploads:read/write</code>,
                        <code class="small">styles:write</code>,
                        <code class="small">datasets:write</code>,
                        <code class="small">tilesets:write</code>,
                        <code class="small">downloads:read</code>
                      </div>
                    </div>
                  </div>

                  <p class="mt-3 mb-0 small text-muted">
                    Docs:
                    <a href="https://docs.mapbox.com/accounts/guides/tokens/" target="_blank" rel="noopener">Token scopes</a>
                    ·
                    <a href="https://account.mapbox.com/access-tokens/" target="_blank" rel="noopener">Create token</a>
                    · Ensure your Mapbox account plan includes Directions / Matrix / Geocoding products.
                  </p>
                </div>

                <div class="row">
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="mapbox_public_key" class="form-label">Mapbox Public Token</label>
                      <input type="password" :readonly="app_for === 'demo'" class="form-control" placeholder="pk.*" id="mapbox_public_key" v-model="form.mapbox_public_key" />
                      <small class="text-muted">Client maps &amp; tiles. Starts with <code>pk.</code></small>
                    </div>
                  </div>
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="mapbox_secret_key" class="form-label">Mapbox Secret Token</label>
                      <input type="password" :readonly="app_for === 'demo'" class="form-control" placeholder="sk.*" id="mapbox_secret_key" v-model="form.mapbox_secret_key" />
                      <small class="text-muted">Server Geocoding / Directions / Matrix. Starts with <code>sk.</code> Keep private.</small>
                    </div>
                  </div>
                  <div class="col-sm-12 mb-3">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" id="map_provider_v2_enabled" v-model="form.map_provider_v2_enabled" :disabled="app_for === 'demo'">
                      <label class="form-check-label" for="map_provider_v2_enabled">
                        Enable multi-provider map stack (v2)
                      </label>
                    </div>
                  </div>
                  <div class="col-lg-12">
                    <div class="text-end">
                      <button type="submit" class="btn btn-primary">{{ settings ? $t('update') : $t('save') }}</button>
                    </div>
                  </div>
                </div>
              </BCardBody>
            </BCard>
          </FormValidation>
        </form>
      </BCol>
    </BRow>
    <div>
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
    </div>
  </Layout>
</template>

<style>
.custom-alert {
  max-width: 600px;
  float: right;
  position: fixed;
  top: 90px;
  right: 20px;
  z-index: 1050;
}
.rtl .custom-alert {
  max-width: 600px;
  float: left;
  top: -300px;
  right: 10px;
}
@media only screen and (max-width: 1024px) {
  .custom-alert {
    max-width: 600px;
    float: right;
    position: fixed;
    top: 90px;
    right: 20px;
  }
  .rtl .custom-alert {
    max-width: 600px;
    float: left;
    top: -230px;
    right: 10px;
  }
}

[type=radio] {
  padding: 10px;
}

.card {
  margin-left: auto;
  margin-right: auto;
}

.rtl .form-check .form-check-input {
  float: none;
}

.key-hint-box ul {
  padding-left: 1.1rem;
}
.key-hint-box code {
  font-size: 0.85em;
}
</style>
