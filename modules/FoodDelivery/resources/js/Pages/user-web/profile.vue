<script>
import { Head, useForm } from '@inertiajs/vue3';
import FoodCustomerLayout from '../../Components/FoodCustomerLayout.vue';

export default {
  components: {
    Head,
    FoodCustomerLayout,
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
  data() {
    return {
      name: this.user?.name || '',
      mobile: this.user?.mobile || '',
      email: this.user?.email || '',
      gender: this.user?.gender || '',
      password: '',
      confirmPassword: '',
      profilePhotoUrl: this.user?.profile_picture || '/assets/images/users/user-dummy-img.jpg',
      profilePicture: null,
      activeTab: 'details',
      localSuccess: this.successMessage || '',
      formError: '',
      passwordError: '',
      fieldErrors: {},
      submitting: false,
    };
  },
  watch: {
    successMessage(message) {
      if (message) {
        this.localSuccess = message;
      }
    },
    user: {
      deep: true,
      handler(user) {
        if (!user) {
          return;
        }

        this.name = user.name || '';
        this.mobile = user.mobile || '';
        this.email = user.email || '';
        this.gender = user.gender || '';

        if (user.profile_picture && !this.profilePicture) {
          this.profilePhotoUrl = user.profile_picture;
        }
      },
    },
  },
  methods: {
    onProfileImageChange(event) {
      const file = event.target.files?.[0];
      if (!file) {
        return;
      }

      this.profilePicture = file;
      const reader = new FileReader();
      reader.onload = (e) => {
        this.profilePhotoUrl = e.target.result;
      };
      reader.readAsDataURL(file);
    },
    submitProfile() {
      this.formError = '';
      this.localSuccess = '';
      this.fieldErrors = {};
      this.submitting = true;

      const form = useForm({
        name: this.name,
        profile_picture: this.profilePicture,
      });

      form.post('/food-delivery/profile', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
          this.localSuccess = 'Profile updated successfully.';
          this.profilePicture = null;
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

      if (!this.password || this.password !== this.confirmPassword) {
        this.passwordError = 'Passwords do not match.';
        return;
      }

      this.submitting = true;

      const form = useForm({
        password: this.password,
      });

      form.post('/food-delivery/profile', {
        preserveScroll: true,
        onSuccess: () => {
          this.localSuccess = 'Password updated successfully.';
          this.password = '';
          this.confirmPassword = '';
        },
        onError: (errors) => {
          const firstError = Object.values(errors).flat()[0];
          this.passwordError = firstError || 'Unable to update password.';
        },
        onFinish: () => {
          this.submitting = false;
        },
      });
    },
    fieldError(key) {
      const error = this.fieldErrors[key];
      return Array.isArray(error) ? error[0] : error;
    },
    formatGender(value) {
      if (!value) {
        return 'Not set';
      }

      return value.charAt(0).toUpperCase() + value.slice(1);
    },
  },
};
</script>

<template>
  <FoodCustomerLayout
    :title="`Profile — ${moduleName}`"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="savedLocation"
  >
    <Head :title="`Profile — ${moduleName}`" />

    <div class="food-profile">
      <div class="food-profile__header">
        <h1>My profile</h1>
        <p>Update your display name. Mobile and email are verified and cannot be changed here.</p>
      </div>

      <div v-if="localSuccess" class="food-profile__alert food-profile__alert--success">
        {{ localSuccess }}
      </div>

      <div class="food-profile__grid">
        <section class="food-profile__card food-profile__card--avatar">
          <div class="food-profile__avatar-wrap">
            <img :src="profilePhotoUrl" alt="Profile photo" class="food-profile__avatar" />
            <label class="food-profile__avatar-edit" for="food-profile-photo">
              <i class="ri-camera-fill"></i>
            </label>
            <input
              id="food-profile-photo"
              type="file"
              accept="image/*"
              class="food-profile__file-input"
              @change="onProfileImageChange"
            />
          </div>
          <p class="food-profile__avatar-name">{{ name || mobile }}</p>
        </section>

        <section class="food-profile__card food-profile__card--form">
          <div class="food-profile__tabs">
            <button
              type="button"
              class="food-profile__tab"
              :class="{ 'is-active': activeTab === 'details' }"
              @click="activeTab = 'details'"
            >
              Personal details
            </button>
            <button
              type="button"
              class="food-profile__tab"
              :class="{ 'is-active': activeTab === 'password' }"
              @click="activeTab = 'password'"
            >
              Password
            </button>
          </div>

          <form v-show="activeTab === 'details'" class="food-profile__form" @submit.prevent="submitProfile">
            <p v-if="formError" class="food-profile__error food-profile__error--banner">{{ formError }}</p>

            <div class="food-profile__field">
              <label for="food-profile-name">Name</label>
              <input
                id="food-profile-name"
                v-model="name"
                type="text"
                class="food-profile__input"
                autocomplete="name"
                placeholder="Your name"
              />
              <p v-if="fieldError('name')" class="food-profile__error">{{ fieldError('name') }}</p>
            </div>

            <div class="food-profile__field">
              <label for="food-profile-gender">Gender</label>
              <div class="food-profile__readonly">{{ formatGender(gender) }}</div>
            </div>

            <div class="food-profile__field">
              <label for="food-profile-mobile">Mobile</label>
              <div id="food-profile-mobile" class="food-profile__readonly">{{ mobile || '—' }}</div>
            </div>

            <div class="food-profile__field">
              <label for="food-profile-email">Email</label>
              <div id="food-profile-email" class="food-profile__readonly">{{ email || '—' }}</div>
            </div>

            <button type="submit" class="food-profile__submit" :disabled="submitting">
              {{ submitting ? 'Saving…' : 'Save name' }}
            </button>
          </form>

          <form v-show="activeTab === 'password'" class="food-profile__form" @submit.prevent="submitPassword">
            <p v-if="passwordError" class="food-profile__error food-profile__error--banner">{{ passwordError }}</p>

            <div class="food-profile__field">
              <label for="food-profile-password">New password</label>
              <input
                id="food-profile-password"
                v-model="password"
                type="password"
                class="food-profile__input"
                autocomplete="new-password"
                placeholder="Enter new password"
              />
              <p v-if="fieldError('password')" class="food-profile__error">{{ fieldError('password') }}</p>
            </div>

            <div class="food-profile__field">
              <label for="food-profile-confirm-password">Confirm password</label>
              <input
                id="food-profile-confirm-password"
                v-model="confirmPassword"
                type="password"
                class="food-profile__input"
                autocomplete="new-password"
                placeholder="Confirm new password"
              />
            </div>

            <button type="submit" class="food-profile__submit" :disabled="submitting">
              {{ submitting ? 'Updating…' : 'Update password' }}
            </button>
          </form>
        </section>
      </div>
    </div>
  </FoodCustomerLayout>
</template>

<style scoped>
.food-profile {
  max-width: 960px;
  margin: 0 auto;
  padding: 1.5rem 1rem 3rem;
  position: relative;
  z-index: 1;
}

.food-profile__header h1 {
  margin: 0 0 0.35rem;
  font-size: 1.75rem;
  font-weight: 800;
  color: var(--fd-text, #0f172a);
}

.food-profile__header p {
  margin: 0;
  color: var(--fd-muted, #64748b);
}

.food-profile__alert {
  margin-top: 1rem;
  padding: 0.75rem 1rem;
  border-radius: 12px;
  font-size: 0.95rem;
}

.food-profile__alert--success {
  background: #ecfdf5;
  color: #047857;
  border: 1px solid #a7f3d0;
}

.food-profile__grid {
  display: grid;
  grid-template-columns: 240px 1fr;
  gap: 1.25rem;
  margin-top: 1.5rem;
}

.food-profile__card {
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: 16px;
  padding: 1.5rem;
}

.food-profile__card--avatar {
  text-align: center;
}

.food-profile__card--form {
  min-width: 0;
}

.food-profile__avatar-wrap {
  position: relative;
  width: 120px;
  height: 120px;
  margin: 0 auto;
}

.food-profile__avatar {
  width: 120px;
  height: 120px;
  border-radius: 50%;
  object-fit: cover;
  border: 3px solid var(--fd-border, rgba(15, 23, 42, 0.08));
}

.food-profile__avatar-edit {
  position: absolute;
  right: 0;
  bottom: 0;
  width: 36px;
  height: 36px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: var(--fd-primary, #e23744);
  color: #fff;
  cursor: pointer;
}

.food-profile__file-input {
  display: none;
}

.food-profile__avatar-name {
  margin: 1rem 0 0;
  font-weight: 700;
  color: var(--fd-text, #0f172a);
}

.food-profile__tabs {
  display: flex;
  gap: 0.5rem;
  margin-bottom: 1.25rem;
  border-bottom: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  padding-bottom: 0.75rem;
}

.food-profile__tab {
  border: none;
  background: transparent;
  padding: 0.5rem 0.85rem;
  border-radius: 999px;
  font-weight: 600;
  color: var(--fd-muted, #64748b);
  cursor: pointer;
}

.food-profile__tab.is-active {
  background: rgba(226, 55, 68, 0.1);
  color: var(--fd-primary, #e23744);
}

.food-profile__form {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.food-profile__field {
  display: flex;
  flex-direction: column;
}

.food-profile__field label {
  display: block;
  margin-bottom: 0.35rem;
  font-size: 0.9rem;
  font-weight: 600;
  color: var(--fd-text, #0f172a);
}

.food-profile__readonly {
  display: block;
  width: 100%;
  min-height: 46px;
  box-sizing: border-box;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 12px;
  padding: 0.7rem 0.85rem;
  font-size: 1rem;
  line-height: 1.4;
  color: #475569;
  background-color: #f8fafc;
}

.food-profile__input {
  display: block;
  width: 100%;
  min-height: 46px;
  box-sizing: border-box;
  border: 1px solid rgba(15, 23, 42, 0.15);
  border-radius: 12px;
  padding: 0.7rem 0.85rem;
  font-size: 1rem;
  line-height: 1.4;
  font-family: inherit;
  color: #0f172a !important;
  background-color: #ffffff !important;
  -webkit-text-fill-color: #0f172a;
  opacity: 1;
  pointer-events: auto;
}

.food-profile__input::placeholder {
  color: #94a3b8;
  -webkit-text-fill-color: #94a3b8;
  opacity: 1;
}

.food-profile__select {
  appearance: auto;
  cursor: pointer;
}

.food-profile__input:focus {
  outline: none;
  border-color: var(--fd-primary, #e23744);
  box-shadow: 0 0 0 3px rgba(226, 55, 68, 0.12);
}

.food-profile__error {
  margin: 0.35rem 0 0;
  color: #dc2626;
  font-size: 0.85rem;
}

.food-profile__error--banner {
  margin: 0 0 0.25rem;
  padding: 0.65rem 0.85rem;
  background: #fef2f2;
  border: 1px solid #fecaca;
  border-radius: 10px;
}

.food-profile__submit {
  align-self: flex-start;
  margin-top: 0.25rem;
  border: none;
  border-radius: 12px;
  padding: 0.75rem 1.25rem;
  background: var(--fd-primary, #e23744);
  color: #fff;
  font-weight: 700;
  cursor: pointer;
}

.food-profile__submit:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

@media (max-width: 768px) {
  .food-profile__grid {
    grid-template-columns: 1fr;
  }
}
</style>
