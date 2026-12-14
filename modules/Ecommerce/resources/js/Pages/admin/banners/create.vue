<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import ImageUpload from '@/Components/ImageUpload.vue';
import { ref, computed, watch } from 'vue';
import axios from 'axios';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    ImageUpload,
  },
  props: {
    banner: {
      type: Object,
      default: null,
    },
    link_types: {
      type: Array,
      default: () => [],
    },
    placements: {
      type: Array,
      default: () => [
        { value: 'hero', label: 'Hero carousel (top of home)' },
        { value: 'promo', label: 'Promo strip (lower on home)' },
      ],
    },
    stores: {
      type: Array,
      default: () => [],
    },
    categories: {
      type: Array,
      default: () => [],
    },
  },
  setup(props) {
    const errors = ref({});
    const successMessage = ref('');
    const alertMessage = ref('');
    const imageFile = ref(null);
    const removeImage = ref(false);

    const toDatetimeLocal = (val) => {
      if (!val) return '';
      return new Date(val).toISOString().slice(0, 16);
    };

    const form = ref({
      title:       props.banner?.title ?? '',
      link_type:   props.banner?.link_type ?? 'none',
      link_target: props.banner?.link_target ?? '',
      placement:   props.banner?.placement ?? 'hero',
      sort_order:  props.banner?.sort_order ?? 0,
      active:      props.banner ? props.banner.active : true,
      starts_at:   toDatetimeLocal(props.banner?.starts_at),
      ends_at:     toDatetimeLocal(props.banner?.ends_at),
    });

    // Reset link_target when link_type changes.
    watch(() => form.value.link_type, () => {
      form.value.link_target = '';
    });

    const showLinkTarget = computed(() => form.value.link_type !== 'none');
    const isStoreLink = computed(() => form.value.link_type === 'store');
    const isCategoryLink = computed(() => form.value.link_type === 'category');
    const isPromoLink = computed(() => form.value.link_type === 'promo_code');

    const dismissMessage = () => {
      successMessage.value = '';
      alertMessage.value = '';
    };

    const handleImageSelected = (file) => {
      imageFile.value = file;
      removeImage.value = false;
    };

    const handleImageRemoved = () => {
      imageFile.value = null;
      removeImage.value = true;
    };

    const buildFormData = () => {
      const fd = new FormData();
      fd.append('title', form.value.title);
      fd.append('link_type', form.value.link_type);
      fd.append('link_target', form.value.link_target ?? '');
      fd.append('placement', form.value.placement ?? 'hero');
      fd.append('sort_order', form.value.sort_order ?? 0);
      fd.append('active', form.value.active ? '1' : '0');

      if (form.value.starts_at) fd.append('starts_at', form.value.starts_at);
      if (form.value.ends_at) fd.append('ends_at', form.value.ends_at);
      if (imageFile.value) fd.append('image', imageFile.value);
      if (removeImage.value) fd.append('remove_image', '1');

      return fd;
    };

    const handleSubmit = async () => {
      errors.value = {};

      if (!form.value.title.trim()) {
        errors.value['title'] = ['Title is required.'];
        return;
      }

      try {
        const url = props.banner?.id
          ? `/ecommerce/admin/banners/update/${props.banner.id}`
          : '/ecommerce/admin/banners/store';

        const response = await axios.post(url, buildFormData(), {
          headers: { 'Content-Type': 'multipart/form-data' },
        });

        if (response.status === 201) {
          successMessage.value = response.data.successMessage;
          setTimeout(() => router.get('/ecommerce/admin/banners'), 800);
        }
      } catch (error) {
        if (error.response?.status === 403) {
          alertMessage.value = error.response.data.alertMessage || 'Not authorised.';
        } else if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          alertMessage.value = 'Failed to save banner.';
        }
      }
    };

    return {
      form, errors, successMessage, alertMessage,
      showLinkTarget, isStoreLink, isCategoryLink, isPromoLink,
      dismissMessage, handleSubmit,
      handleImageSelected, handleImageRemoved,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="banner ? 'Edit Banner' : 'Add Banner'" />
    <PageHeader
      :title="banner ? 'Edit Banner' : 'Add Banner'"
      pageTitle="Banners"
      pageLink="/ecommerce/admin/banners"
    />

    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <form @submit.prevent="handleSubmit">
              <div class="row g-3">

                <!-- Banner image -->
                <div class="col-12">
                  <label class="form-label">Banner image</label>
                  <ImageUpload
                    :initial-image-url="banner?.image_url || ''"
                    aspect-ratio="16 / 5"
                    @image-selected="handleImageSelected"
                    @image-removed="handleImageRemoved"
                  />
                  <div class="form-text">Recommended: 1200 × 375 px (16:5). Max 4 MB.</div>
                </div>

                <!-- Title -->
                <div class="col-md-8">
                  <label class="form-label" for="banner_title">
                    Title <span class="text-danger">*</span>
                  </label>
                  <input
                    id="banner_title"
                    v-model="form.title"
                    type="text"
                    class="form-control"
                    placeholder="e.g. 50% off on weekends!"
                  />
                  <span v-for="(e, i) in errors['title']" :key="i" class="text-danger d-block small">{{ e }}</span>
                </div>

                <!-- Sort order -->
                <div class="col-md-4">
                  <label class="form-label" for="banner_sort">Sort order</label>
                  <input
                    id="banner_sort"
                    v-model.number="form.sort_order"
                    type="number"
                    min="0"
                    class="form-control"
                  />
                </div>

                <!-- Placement -->
                <div class="col-md-4">
                  <label class="form-label" for="banner_placement">Placement</label>
                  <select id="banner_placement" v-model="form.placement" class="form-select">
                    <option v-for="pl in placements" :key="pl.value" :value="pl.value">
                      {{ pl.label }}
                    </option>
                  </select>
                  <div class="form-text">Where the customer app shows this banner.</div>
                </div>

                <!-- Link type -->
                <div class="col-md-4">
                  <label class="form-label" for="banner_link_type">Link type</label>
                  <select id="banner_link_type" v-model="form.link_type" class="form-select">
                    <option v-for="lt in link_types" :key="lt.value" :value="lt.value">
                      {{ lt.label }}
                    </option>
                  </select>
                  <div class="form-text">What happens when a user taps this banner.</div>
                </div>

                <!-- Link target: store dropdown -->
                <div v-if="isStoreLink" class="col-md-8">
                  <label class="form-label" for="banner_target_store">Store</label>
                  <select id="banner_target_store" v-model="form.link_target" class="form-select">
                    <option value="">— Select store —</option>
                    <option v-for="s in stores" :key="s.id" :value="String(s.id)">
                      {{ s.name }}
                    </option>
                  </select>
                  <span v-for="(e, i) in errors['link_target']" :key="i" class="text-danger d-block small">{{ e }}</span>
                </div>

                <!-- Link target: category dropdown -->
                <div v-else-if="isCategoryLink" class="col-md-8">
                  <label class="form-label" for="banner_target_category">Category</label>
                  <select id="banner_target_category" v-model="form.link_target" class="form-select">
                    <option value="">— Select category —</option>
                    <option v-for="c in categories" :key="c.id" :value="String(c.id)">
                      {{ c.name }}
                    </option>
                  </select>
                  <span v-for="(e, i) in errors['link_target']" :key="i" class="text-danger d-block small">{{ e }}</span>
                </div>

                <!-- Link target: promo code free-text -->
                <div v-else-if="isPromoLink" class="col-md-8">
                  <label class="form-label" for="banner_target_promo">Promo / Coupon code</label>
                  <input
                    id="banner_target_promo"
                    v-model="form.link_target"
                    type="text"
                    class="form-control font-monospace text-uppercase"
                    placeholder="e.g. SAVE20"
                    style="letter-spacing: 0.05em;"
                  />
                  <div class="form-text">The code is auto-applied when the user taps the banner.</div>
                  <span v-for="(e, i) in errors['link_target']" :key="i" class="text-danger d-block small">{{ e }}</span>
                </div>

                <!-- Spacer for 'none' link type -->
                <div v-else-if="!showLinkTarget" class="col-md-8"></div>

                <!-- Active toggle -->
                <div class="col-12">
                  <div class="form-check form-switch form-switch-md">
                    <input
                      id="banner_active"
                      v-model="form.active"
                      class="form-check-input"
                      type="checkbox"
                      role="switch"
                    />
                    <label class="form-check-label" for="banner_active">Active</label>
                  </div>
                </div>

                <!-- Scheduling -->
                <div class="col-12">
                  <label class="form-label fw-semibold">Schedule (optional)</label>
                  <div class="row g-3">
                    <div class="col-md-4">
                      <label class="form-label small text-muted" for="banner_starts">Show from</label>
                      <input
                        id="banner_starts"
                        v-model="form.starts_at"
                        type="datetime-local"
                        class="form-control"
                      />
                      <div class="form-text">Leave blank to show immediately.</div>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small text-muted" for="banner_ends">Show until</label>
                      <input
                        id="banner_ends"
                        v-model="form.ends_at"
                        type="datetime-local"
                        class="form-control"
                        :min="form.starts_at"
                      />
                      <div class="form-text">Leave blank to show indefinitely.</div>
                    </div>
                  </div>
                  <span v-for="(e, i) in errors['ends_at']" :key="i" class="text-danger d-block small">{{ e }}</span>
                </div>

                <!-- Submit -->
                <div class="col-12 text-end pt-2">
                  <button type="submit" class="btn btn-primary px-5">
                    {{ banner ? 'Update Banner' : 'Save Banner' }}
                  </button>
                </div>

              </div>
            </form>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <!-- Alerts -->
    <div>
      <div v-if="successMessage" class="custom-alert alert alert-success alert-border-left fade show" role="alert">
        <div class="alert-content">
          <strong>Success</strong> - {{ successMessage }}
          <button type="button" class="btn-close btn-close-success" @click="dismissMessage"></button>
        </div>
      </div>
      <div v-if="alertMessage" class="custom-alert alert alert-danger alert-border-left fade show" role="alert">
        <div class="alert-content">
          <strong>Alert</strong> - {{ alertMessage }}
          <button type="button" class="btn-close btn-close-danger" @click="dismissMessage"></button>
        </div>
      </div>
    </div>
  </Layout>
</template>

<style scoped>
.custom-alert {
  max-width: 600px;
  float: right;
  position: fixed;
  top: 90px;
  right: 20px;
  z-index: 1050;
}
</style>
