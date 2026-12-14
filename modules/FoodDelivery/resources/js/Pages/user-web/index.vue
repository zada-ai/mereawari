<script>
import { Link } from '@inertiajs/vue3';
import FoodCustomerLayout from '../../Components/FoodCustomerLayout.vue';
import BannerCarousel from '../../Components/BannerCarousel.vue';
import FoodSearchBar from '../../Components/FoodSearchBar.vue';
import StoreCard from '@/Components/StoreCard.vue';
import SectionHeader from '@/Components/SectionHeader.vue';
import CuisineScroller from '../../Components/CuisineScroller.vue';
import LoadingSkeleton from '@/Components/LoadingSkeleton.vue';
import { useFoodLocation } from '../../composables/useFoodLocation.js';

export default {
  components: {
    Link,
    FoodCustomerLayout,
    BannerCarousel,
    FoodSearchBar,
    StoreCard,
    SectionHeader,
    CuisineScroller,
    LoadingSkeleton,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
  },
  setup(props) {
    const { location, hasLocation, saveLocation, foodGet } = useFoodLocation(props.savedLocation);

    return { location, hasLocation, saveLocation, foodGet };
  },
  data() {
    return {
      loading: false,
      error: '',
      home: {
        banners: [],
        top_restaurants: [],
        popular_restaurants: [],
        popular_cuisines: [],
      },
    };
  },
  computed: {
    greeting() {
      const hour = new Date().getHours();
      if (hour < 12) return 'Good morning';
      if (hour < 17) return 'Good afternoon';
      return 'Good evening';
    },
    hasRestaurants() {
      return this.home.top_restaurants?.length || this.home.popular_restaurants?.length;
    },
  },
  mounted() {
    if (this.hasLocation) {
      this.loadHome();
    }
  },
  methods: {
    async onLocationSet(payload) {
      try {
        await this.saveLocation(payload);
        await this.loadHome();
      } catch (e) {
        this.error = 'Could not save your location. Please try again.';
      }
    },
    async loadHome() {
      if (!this.hasLocation) {
        return;
      }

      this.loading = true;
      this.error = '';

      try {
        const response = await this.foodGet('/api/v1/food/home');
        this.home = response.data.data || this.home;
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load homepage.';
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>

<template>
  <FoodCustomerLayout
    :title="moduleName"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    :show-location-gate="!hasLocation"
    @location-set="onLocationSet"
  >
    <div v-if="hasLocation" class="container py-4 py-lg-5">
      <div class="fd-page-hero">
        <h1 class="fd-page-hero__title">{{ greeting }}! 👋</h1>
        <p class="fd-page-hero__subtitle">What would you like to eat today?</p>
      </div>

      <FoodSearchBar class="mb-4 mb-lg-5" />

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>

      <LoadingSkeleton v-if="loading" type="banner" class="mb-4" />
      <LoadingSkeleton v-if="loading" :count="3" />

      <template v-else>
        <BannerCarousel :banners="home.banners" class="mb-5" />

        <section v-if="home.popular_cuisines?.length" class="mb-5">
          <SectionHeader
            title="What's on your mind?"
            link-text="View all"
            link-href="/food-delivery/restaurants"
          />
          <CuisineScroller :cuisines="home.popular_cuisines" />
        </section>

        <section v-if="home.top_restaurants?.length" class="mb-5">
          <SectionHeader
            title="Top restaurants"
            link-text="See more"
            link-href="/food-delivery/restaurants?sort=rating"
          />
          <div class="sf-grid">
            <div v-for="store in home.top_restaurants" :key="store.id">
              <StoreCard :store="store" :href="`/food-delivery/restaurants/${store.slug}`" placeholder-icon="ri-restaurant-line" />
            </div>
          </div>
        </section>

        <section v-if="home.popular_restaurants?.length">
          <SectionHeader
            title="Popular near you"
            link-text="See more"
            link-href="/food-delivery/restaurants?sort=popular"
          />
          <div class="sf-grid">
            <div v-for="store in home.popular_restaurants" :key="store.id">
              <StoreCard :store="store" :href="`/food-delivery/restaurants/${store.slug}`" placeholder-icon="ri-restaurant-line" />
            </div>
          </div>
        </section>

        <div v-if="!hasRestaurants" class="fd-empty-state">
          <div class="fd-empty-state__icon"><i class="ri-restaurant-line"></i></div>
          <div class="fd-empty-state__title">No restaurants nearby yet</div>
          <p class="fd-empty-state__text">We're expanding! Try changing your delivery location or check back soon.</p>
          <Link href="/food-delivery/restaurants" class="btn btn-primary rounded-pill px-4">Browse all restaurants</Link>
        </div>
      </template>
    </div>
  </FoodCustomerLayout>
</template>
