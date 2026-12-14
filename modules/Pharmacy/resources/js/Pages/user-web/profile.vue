<script>
import { Head, router } from '@inertiajs/vue3';
import PharmacyCustomerLayout from '../../Components/PharmacyCustomerLayout.vue';
import { usePharmacyLocation } from '../../composables/usePharmacyLocation.js';

export default {
  components: {
    Head,
    PharmacyCustomerLayout,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
    user: {
      type: Object,
      required: true,
    },
    successMessage: String,
  },
  setup(props) {
    const { location, saveLocation } = usePharmacyLocation(props.savedLocation);

    return { location, saveLocation };
  },
  data() {
    return {
      activeTab: 'details',
      name: this.user?.name || '',
      profilePictureFile: null,
      previewUrl: this.user?.profile_picture || null,
      password: '',
      passwordConfirmation: '',
      localSuccess: this.successMessage || '',
      formError: '',
      passwordError: '',
      fieldErrors: {},
      submitting: false,
      locationError: '',
    };
  },
  computed: {
    passwordsMismatch() {
      return this.password.length > 0 && this.password !== this.passwordConfirmation;
    },
  },
  watch: {
    // With preserveState:true the component instance survives a successful
    // save, so pick up whatever the server actually persisted (e.g. a
    // resized/renamed avatar) instead of trusting the optimistic local blob.
    user: {
      deep: true,
      handler(user) {
        if (!user) {
          return;
        }

        this.name = user.name || '';

        if (user.profile_picture && !this.profilePictureFile) {
          this.previewUrl = user.profile_picture;
        }
      },
    },
  },
  beforeUnmount() {
    if (this.previewUrl?.startsWith('blob:')) {
      URL.revokeObjectURL(this.previewUrl);
    }
  },
  methods: {
    async onLocationSet(payload) {
      try {
        await this.saveLocation(payload);
      } catch (e) {
        this.locationError = 'Could not save your location. Please try again.';
      }
    },
    formatGender(value) {
      if (!value) {
        return 'Not set';
      }

      return value.charAt(0).toUpperCase() + value.slice(1);
    },
    fieldError(key) {
      const error = this.fieldErrors[key];
      return Array.isArray(error) ? error[0] : error;
    },
    onFileChange(event) {
      const file = event.target.files?.[0];
      this.profilePictureFile = file || null;

      if (file) {
        if (this.previewUrl?.startsWith('blob:')) {
          URL.revokeObjectURL(this.previewUrl);
        }
        this.previewUrl = URL.createObjectURL(file);
      }
    },
    submitDetails() {
      this.formError = '';
      this.localSuccess = '';
      this.fieldErrors = {};
      this.submitting = true;

      const form = new FormData();
      if (this.name) {
        form.append('name', this.name);
      }
      if (this.profilePictureFile) {
        form.append('profile_picture', this.profilePictureFile);
      }

      router.post('/pharmacy-delivery/profile', form, {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
          this.localSuccess = 'Profile updated successfully.';
          this.profilePictureFile = null;
        },
        onError: (errors) => {
          this.fieldErrors = errors;
          this.formError = 'Please fix the highlighted fields and try again.';
        },
        onFinish: () => {
          this.submitting = false;
        },
      });
    },
    submitPassword() {
      this.passwordError = '';
      this.localSuccess = '';
      this.fieldErrors = {};

      if (!this.password || this.passwordsMismatch) {
        this.passwordError = 'Passwords do not match.';
        return;
      }

      this.submitting = true;

      router.post('/pharmacy-delivery/profile', { password: this.password }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
          this.localSuccess = 'Password updated successfully.';
          this.password = '';
          this.passwordConfirmation = '';
        },
        onError: (errors) => {
          this.passwordError = Object.values(errors).flat()[0] || 'Unable to update password.';
        },
        onFinish: () => {
          this.submitting = false;
        },
      });
    },
  },
};
</script>

<template>
  <PharmacyCustomerLayout
    :title="`Profile — ${moduleName}`"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    @location-set="onLocationSet"
  >
    <Head :title="`Profile — ${moduleName}`" />

    <div class="container py-4 py-lg-5 ph-profile">
      <div class="ph-page-hero">
        <h1 class="ph-page-hero__title">Your profile</h1>
        <p class="ph-page-hero__subtitle">Mobile is verified and can't be changed here.</p>
      </div>

      <div v-if="localSuccess" class="alert alert-success rounded-3 border-0 shadow-sm">{{ localSuccess }}</div>
      <div v-if="locationError" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ locationError }}</div>

      <div class="ph-profile__grid">
        <div class="ph-cart-summary ph-profile__avatar-card">
          <div class="ph-profile__avatar-wrap">
            <img v-if="previewUrl" :src="previewUrl" alt="" class="ph-profile__avatar" />
            <div v-else class="ph-profile__avatar ph-profile__avatar--placeholder"><i class="ri-user-3-line"></i></div>
            <label for="profile-picture" class="ph-profile__avatar-edit" title="Change photo">
              <i class="ri-camera-fill"></i>
            </label>
            <input id="profile-picture" type="file" accept="image/*" class="d-none" @change="onFileChange" />
          </div>
          <p class="ph-profile__avatar-name">{{ name || user?.mobile }}</p>
        </div>

        <div class="ph-cart-summary ph-profile__form-card">
          <div class="ph-profile__tabs">
            <button type="button" class="ph-profile__tab" :class="{ 'is-active': activeTab === 'details' }" @click="activeTab = 'details'">
              Personal details
            </button>
            <button type="button" class="ph-profile__tab" :class="{ 'is-active': activeTab === 'password' }" @click="activeTab = 'password'">
              Password
            </button>
          </div>

          <form v-show="activeTab === 'details'" @submit.prevent="submitDetails">
            <p v-if="formError" class="ph-profile__error ph-profile__error--banner">{{ formError }}</p>

            <div class="mb-3">
              <label for="profile-name" class="form-label">Name</label>
              <input id="profile-name" v-model="name" type="text" class="form-control" autocomplete="name" />
              <p v-if="fieldError('name')" class="ph-profile__error">{{ fieldError('name') }}</p>
            </div>

            <div class="mb-3">
              <label class="form-label">Gender</label>
              <div class="ph-profile__readonly">{{ formatGender(user?.gender) }}</div>
            </div>

            <div class="mb-3">
              <label class="form-label">Mobile</label>
              <div class="ph-profile__readonly">{{ user?.mobile || '—' }}</div>
            </div>

            <div class="mb-3">
              <label class="form-label">Email</label>
              <div class="ph-profile__readonly">{{ user?.email || '—' }}</div>
            </div>

            <button type="submit" class="btn btn-primary" :disabled="submitting">
              {{ submitting ? 'Saving…' : 'Save name' }}
            </button>
          </form>

          <form v-show="activeTab === 'password'" @submit.prevent="submitPassword">
            <p v-if="passwordError" class="ph-profile__error ph-profile__error--banner">{{ passwordError }}</p>

            <div class="mb-3">
              <label for="profile-password" class="form-label">New password</label>
              <input id="profile-password" v-model="password" type="password" class="form-control" autocomplete="new-password" />
              <p v-if="fieldError('password')" class="ph-profile__error">{{ fieldError('password') }}</p>
            </div>

            <div class="mb-3">
              <label for="profile-password-confirm" class="form-label">Confirm new password</label>
              <input
                id="profile-password-confirm"
                v-model="passwordConfirmation"
                type="password"
                class="form-control"
                :class="{ 'is-invalid': passwordsMismatch }"
                autocomplete="new-password"
              />
              <div v-if="passwordsMismatch" class="invalid-feedback">Passwords don't match.</div>
            </div>

            <button type="submit" class="btn btn-primary" :disabled="submitting || passwordsMismatch">
              {{ submitting ? 'Updating…' : 'Update password' }}
            </button>
          </form>
        </div>
      </div>
    </div>
  </PharmacyCustomerLayout>
</template>

<style scoped>
.ph-profile__grid {
  display: grid;
  grid-template-columns: 220px 1fr;
  gap: 1.25rem;
  align-items: start;
}

@media (max-width: 768px) {
  .ph-profile__grid {
    grid-template-columns: 1fr;
  }
}

.ph-profile__avatar-card {
  text-align: center;
}

.ph-profile__avatar-wrap {
  position: relative;
  width: 100px;
  height: 100px;
  margin: 0 auto;
}

.ph-profile__avatar {
  width: 100px;
  height: 100px;
  border-radius: 50%;
  object-fit: cover;
  border: 3px solid var(--ph-border);
}

.ph-profile__avatar--placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 2rem;
  color: var(--ph-primary);
  background: var(--ph-primary-soft);
}

.ph-profile__avatar-edit {
  position: absolute;
  right: 0;
  bottom: 0;
  width: 32px;
  height: 32px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: var(--ph-primary);
  color: #fff;
  cursor: pointer;
}

.ph-profile__avatar-name {
  margin: 1rem 0 0;
  font-weight: 700;
}

.ph-profile__tabs {
  display: flex;
  gap: 0.5rem;
  margin-bottom: 1.25rem;
  border-bottom: 1px solid var(--ph-border);
  padding-bottom: 0.75rem;
}

.ph-profile__tab {
  border: none;
  background: none;
  padding: 0.5rem 0.85rem;
  border-radius: var(--ph-radius-pill);
  font-weight: 600;
  color: var(--ph-text-muted);
  cursor: pointer;
}

.ph-profile__tab.is-active {
  background: var(--ph-primary-soft);
  color: var(--ph-primary);
}

.ph-profile__readonly {
  min-height: 42px;
  border: 1px solid var(--ph-border);
  border-radius: var(--ph-radius-sm);
  padding: 0.5rem 0.75rem;
  color: var(--ph-text-muted);
  background: var(--ph-bg);
}

.ph-profile__error {
  margin: 0.35rem 0 0;
  color: #dc3545;
  font-size: 0.85rem;
}

.ph-profile__error--banner {
  margin: 0 0 1rem;
  padding: 0.65rem 0.85rem;
  background: rgba(220, 53, 69, 0.08);
  border: 1px solid rgba(220, 53, 69, 0.25);
  border-radius: var(--ph-radius-sm);
}
</style>
