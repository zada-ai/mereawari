<script>
import LandingHeader from "@/Components/singlelandingheader.vue";
import LandingFooter from "@/Components/singlelandingfooter.vue";
import LandingModulesSection from "@/Components/LandingModulesSection.vue";
import LandingStatsSection from "@/Components/LandingStatsSection.vue";
import LandingHero from "@/Components/LandingHero.vue";
import LandingFeaturesSection from "@/Components/LandingFeaturesSection.vue";
import LandingZonesSection from "@/Components/LandingZonesSection.vue";
import LandingReferralSection from "@/Components/LandingReferralSection.vue";
import LandingEarnSection from "@/Components/LandingEarnSection.vue";
import LandingAboutSection from "@/Components/LandingAboutSection.vue";
import LandingWhySection from "@/Components/LandingWhySection.vue";
import LandingTestimonialsSection from "@/Components/LandingTestimonialsSection.vue";
import LandingFaqSection from "@/Components/LandingFaqSection.vue";
import LandingAppsSection from "@/Components/LandingAppsSection.vue";
import LandingContactSection from "@/Components/LandingContactSection.vue";
import LandingNewsletterSection from "@/Components/LandingNewsletterSection.vue";
import LandingStickyCta from "@/Components/LandingStickyCta.vue";

import { Autoplay, Navigation, Pagination } from "swiper/modules";
import { Swiper, SwiperSlide } from "swiper/vue";
import "swiper/css";
import "swiper/css/autoplay";
import 'swiper/css/navigation';
import 'swiper/css/pagination';

export default {
  data() {
    return {
      Autoplay, Navigation, Pagination,
    };
  },
  components: {
    Swiper,
    SwiperSlide,
    LandingHeader,
    LandingFooter,
    LandingModulesSection,
    LandingStatsSection,
    LandingHero,
    LandingFeaturesSection,
    LandingZonesSection,
    LandingReferralSection,
    LandingEarnSection,
    LandingAboutSection,
    LandingWhySection,
    LandingTestimonialsSection,
    LandingFaqSection,
    LandingAppsSection,
    LandingContactSection,
    LandingNewsletterSection,
    LandingStickyCta,
  },
  props: {
    singlelandingpage: Object,
    landingModules: { type: Array, default: () => [] },
    landingSections: { type: Object, default: () => ({}) },
  },
  computed: {
    // Sections drawn by the generic renderers, in any order (ordering is done with CSS).
    dynamicSections() {
      const components = {
        features: 'LandingFeaturesSection',
        zones: 'LandingZonesSection',
        referral: 'LandingReferralSection',
        earn: 'LandingEarnSection',
        why_us: 'LandingWhySection',
        about: 'LandingAboutSection',
        testimonials: 'LandingTestimonialsSection',
        faq: 'LandingFaqSection',
        apps: 'LandingAppsSection',
        contact: 'LandingContactSection',
        newsletter: 'LandingNewsletterSection',
      };

      return Object.entries(components)
        .filter(([key]) => this.landingSections[key])
        .map(([key, component]) => ({ key, component }));
    },
  },
  mounted() {
    // Sections fade up as they scroll into view. If this script (or the observer) fails, the
    // safety timer reveals everything, and people who prefer reduced motion never see it.
    const root = document.documentElement;
    const items = [...document.querySelectorAll('.lp-reveal')];

    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) {
      return;
    }

    root.classList.add('lp-reveal-ready');

    this.revealObserver = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-in');
          this.revealObserver.unobserve(entry.target);
        }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.05 });

    items.forEach((item) => this.revealObserver.observe(item));
    this.revealTimer = setTimeout(() => items.forEach((item) => item.classList.add('is-in')), 3500);
  },
  beforeUnmount() {
    this.revealObserver?.disconnect();
    clearTimeout(this.revealTimer);
    document.documentElement.classList.remove('lp-reveal-ready');
  },
  methods: {
    // Admin-controlled visibility and order of a section (landing_sections).
    showSection(key) {
      return this.landingSections[key] ? this.landingSections[key].active : true;
    },
    sectionStyle(key) {
      return { order: this.landingSections[key] ? this.landingSections[key].order : 1000 };
    },
    stripHtmlTags(content) {
      const parser = new DOMParser();
      const parsedContent = parser.parseFromString(content, 'text/html');
      return parsedContent.body.textContent || "";
    },
  },
};
</script>
<template>
  <div style="overflow:hidden;">
  <!--Hero section -->
  <section class="hero-wrapper">
    <LandingHeader />
    <LandingHero
      :hero="landingSections.hero || {}"
      :fallback-title="stripHtmlTags(singlelandingpage.hero_para || '')"
      :fallback-images="[singlelandingpage.hero_img_1_url, singlelandingpage.hero_img_2_url, singlelandingpage.hero_img_3_url, singlelandingpage.hero_img_4_url, singlelandingpage.hero_img_5_url]"
    />
  </section>
  <!--End Hero section -->
  <div class="landing-flow">
    <div class="lp-reveal" v-if="showSection('modules')" :style="sectionStyle('modules')">
  <LandingModulesSection
    :modules="landingModules"
    :title="singlelandingpage.modules_title || ''"
    :para="singlelandingpage.modules_para || ''"
    :coming-soon="singlelandingpage.modules_coming_soon || ''"
  />
    </div>
  <!--Advantage of app -->
    <div class="lp-reveal" v-if="showSection('advantages')" :style="sectionStyle('advantages')">
   <section style ="background: white;">
      <!-- features -->
        <div class="features pt-5">
            <div class="container"> 
                    <h1 class="fw-bolder text-center text-black">
                       {{ singlelandingpage.adv_title }}
       
                    </h1>
                    <p class="text-center text-muted mt-4 mb-3" style ="font-size: 15px;">{{ stripHtmlTags(singlelandingpage.adv_para)}}
                    </p>
                    <!-- <BContainer class="mt-5"> -->
                    <div class="routes-swiper rounded">
                        <swiper class="navigation-swiper rounded teamMember slider position-relative" :loop="true"
                            :modules="[Autoplay]"
                            :centeredSlides="true"
                            :slides-per-view="3"
                            :space-between="30"
                            :autoplay="{
                              delay: 2500,
                               disableOnInteraction: false
                            }"
                            :breakpoints="{
                                320: { // Mobile screens
                                slidesPerView: 1,
                                spaceBetween: 10
                                },
                                640: { // Small tablets
                                slidesPerView: 2,
                                spaceBetween: 15
                                },
                                768: { // Tablets
                                slidesPerView: 2,
                                spaceBetween: 50
                                },
                                1024: { // Desktops and larger screens
                                slidesPerView: 3,
                                spaceBetween: 20
                                },
                                1440: { // Desktops and larger screens
                                slidesPerView: 3,
                                spaceBetween: 20
                                }
                            }">
                                <swiper-slide>
                                    <div class="slide">
                                        <div class="card  features-card rounded-4 border shadow-lg text-center p-3" style="width: 270px;">

                                            <!-- Header with Icon Background -->
                                            <div class="mb-3">
                                                 <div class="feature-card">
                                                    <h4 class="fw-bold advantage-card-description">{{ singlelandingpage.adv_box1_title}}</h4>
                                                    <p class="text-light">
                                                      {{ stripHtmlTags(singlelandingpage.adv_box1_para) }}
                                                    </p>
                                                    <div class="mock-box">
                                                      <video class="mock-video" autoplay muted loop playsinline>
                                                          <source :src="singlelandingpage.adv_box1_img_url" type="video/mp4">
                                                      </video>
                                                    </div>
                                                  </div>
                                            </div>
                                        </div>
                                    </div>

                                </swiper-slide>
                                <swiper-slide>
                                    <div class="slide">
                                      <div class="card  features-card rounded-4 border shadow-lg text-center p-3" style="width: 270px;">
                                        <!-- Header with Icon Background -->
                                        <div class="mb-3">
                                          <div class="feature-card">
                                            <h4 class="fw-bold advantage-card-description">{{ singlelandingpage.adv_box2_title}}</h4>
                                          <p class="text-light">
                                              {{ stripHtmlTags(singlelandingpage.adv_box2_para) }}
                                          </p>
                                          <div class="mock-box">
                                            <video class="mock-video" autoplay muted loop playsinline>
                                              <source :src="singlelandingpage.adv_box2_img_url" type="video/mp4">
                                            </video>
                                          </div>
                                        </div>
                                      </div>               
                                    </div>
                                  </div>
                                </swiper-slide>
                                
                                <swiper-slide>
                                  <div class="slide">
                                    <div class="card  features-card rounded-4 border shadow-lg text-center p-3" style="width: 270px;">
                                      <!-- Header with Icon Background -->
                                      <div class="mb-3">
                                        <div class="feature-card ">
                                          <h4 class="fw-bold advantage-card-description">{{ singlelandingpage.adv_box3_title}}</h4>
                                          <p class="text-light">
                                             {{ stripHtmlTags(singlelandingpage.adv_box3_para) }}
                                          </p>
                                          <div class="mock-box">
                                            <video class="mock-video" autoplay muted loop playsinline>
                                              <source :src="singlelandingpage.adv_box3_img_url" type="video/mp4">
                                            </video>
                                          </div>
                                        </div>
                                      </div>
                                    </div>
                                  </div>
                                </swiper-slide>                               
                                <swiper-slide>
                                  <div class="slide">
                                    <div class="card  features-card rounded-4 border shadow-lg text-center p-3" style="width: 270px;">

                                      <!-- Header with Icon Background -->
                                      <div class="mb-3">
                                        <div class="feature-card bg-beige">
                                          <h4 class="fw-bold advantage-card-description">{{ singlelandingpage.adv_box4_title}}</h4>
                                          <p class="text-light">
                                             {{ stripHtmlTags(singlelandingpage.adv_box4_para) }}
                                          </p>
                                          <div class="mock-box">
                                            <video class="mock-video" autoplay muted loop playsinline>
                                              <source :src="singlelandingpage.adv_box4_img_url" type="video/mp4">
                                            </video>
                                          </div>
                                        </div>
                                      </div>
                                    </div>
                                  </div>
                                </swiper-slide>
                                <swiper-slide>
                                  <div class="slide">
                                    <div class="card  features-card rounded-4 border shadow-lg text-center p-3" style="width: 270px;">

                                      <!-- Header with Icon Background -->
                                      <div class="mb-3">
                                        <div class="feature-card bg-beige">
                                          <h4 class="fw-bold advantage-card-description">{{ singlelandingpage.adv_box5_title}}</h4>
                                          <p class="text-light">
                                           {{ stripHtmlTags(singlelandingpage.adv_box5_para) }}
                                          </p>
                                          <div class="mock-box">
                                            <video class="mock-video" autoplay muted loop playsinline>
                                              <source :src="singlelandingpage.adv_box5_img_url" type="video/mp4">
                                            </video>
                                          </div>
                                        </div>
                                      </div>
                                    </div>
                                  </div>
                                </swiper-slide>
                               

                               

                        </swiper>
                    </div>
                <!-- </BContainer> -->
            </div>
</div>

</section>
    </div>
  <!--End Advantage of app -->  
  <!--user and driver app --> 
   <!-- restart section -->
    <div class="lp-reveal" v-if="showSection('stats')" :style="sectionStyle('stats')">
      <LandingStatsSection
        :title="landingSections.stats?.title || ''"
        :subtitle="landingSections.stats?.subtitle || ''"
        :items="landingSections.stats?.items || []"
      />
    </div>
    <template v-for="item in dynamicSections" :key="item.key">
      <div class="lp-reveal" v-if="showSection(item.key)" :style="sectionStyle(item.key)">
        <component :is="item.component" :section="landingSections[item.key]" />
      </div>
    </template>
   </div>
  <section>
    <LandingFooter/>
</section>
  <LandingStickyCta :label="landingSections.hero?.extra?.cta_primary || ''" />
</div>
</template>
<style>
/* Scroll-in reveal (only active once the script has marked the page as ready). */
.lp-reveal {
  transition: opacity 0.7s ease, transform 0.7s ease;
}

.lp-reveal-ready .lp-reveal:not(.is-in) {
  opacity: 0;
  transform: translateY(28px);
}

/* Arrow icons point the other way in right-to-left languages. */
body.rtl .ri-arrow-right-line {
  transform: scaleX(-1);
}

/* Sections are ordered from the admin panel through the CSS order property. */
.landing-flow {
  display: flex;
  flex-direction: column;
}
  [data-aos] {
  overflow-x: hidden;
}

.features-card {
  width: 280px;
  border-radius: 20px;
  padding: 30px;
  background: var(--single_landing_header_bg)!important;
  color: white;
  transition: all 0.4s ease;
  border: 1px solid rgba(255,255,255,0.08);
  box-shadow: 0 20px 40px rgba(0,0,0,0.3);
  position: relative;
  overflow: hidden;
}

.features-card::before {
  content: "";
  position: absolute;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle, rgba(95,111,255,0.3), transparent 70%);
  top: -100px;
  right: -100px;
  filter: blur(50px);
}

.features-card:hover {
  transform: translateY(-12px) scale(1.03);
  box-shadow: 0 30px 60px rgba(95,111,255,0.4);
}
.teamMember .swiper-slide {
  opacity: 0.5;
  transform: scale(0.85);
  transition: all 0.4s ease;
  display: flex;
  justify-content: center;
  margin-top: 50px;
  margin-bottom: 20px;
}

.teamMember .swiper-slide-active {
  opacity: 1;
  transform: scale(1);
  z-index: 2;
}

.teamMember .swiper-slide-active .features-card {
  box-shadow: 0 25px 50px rgba(0, 0, 0, 0.15);
  border: 2px solid #0d6efd;
}
.advantage-card {
  padding: 30px;
  border-radius: 20px;
  height: 510px;
  box-shadow: 0 15px 40px rgba(0,0,0,0.05);
  transition: 0.3s ease;
  background: radial-gradient(circle at 75% 40%, rgba(90,100,255,0.15), transparent 45%), linear-gradient(135deg, #0b0f2a 0%, #12163f 100%);
}
.feature-card-description{
  font-size: 23px;
  color: white;
}
.feature-card:hover {
  transform: translateY(-5px);
}

.mock-box {
  height: 290px;
  background: #ffffff;
  border-radius: 15px;
  margin-top: 20px;
  box-shadow: 0 10px 25px rgba(0,0,0,0.08);
}
.mock-video {
  width: 103%;
  height: 105%;
  object-fit: cover;
  border-radius: 15px;       
}
.feature-phone-img{
  width: 325px;
  margin-bottom: 50px;
  left: 40px
}
.why_us h1{
text-shadow: 13px 27px 4px rgba(0, 0, 0, 0.3);
}
.hero-wrapper {
  background: var(--lp-hero-bg, var(--single_landing_header_bg));
  min-height: auto;
  position: relative;
}

.hero-card {
  min-height: 700px;
  max-width: 1400px;
  width: 100%;
  background: var(--single_landing_header_bg);
  overflow: hidden;
  border-radius: 25px;
}
.hero-card::before {
  content: "";
  position: absolute;
  inset: 0;
  background-image:  linear-gradient(rgba(255,255,255,0.05) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255,255,255,0.05) 1px, transparent 1px);
  background-size: 60px 60px;
  pointer-events: none;
}
.hero-title {
  font-size: 28px;
  font-weight: 500;
  line-height: 1.4;
  color: #fff;
  text-align: center;
  max-width: 900px;
  margin: 0 auto;
}

.hero-subtitle {
  font-size: 18px;
  color: #666;
}

/* .phone-group {
  position: relative;
  height: 260px;
}

.phone {
  position: absolute;
  width: 220px;
  transition: 0.3s;
} */
.download-btn {
  background: transparent;
  border: 2px solid #ffffff;
  color: #ffffff;
  font-weight: 500;
  transition: all 0.3s ease;
  margin-top: -33px;
}
.download-btn:hover {
  background: #ffffff;
  color: var(--single_landing_header_bg); 
}
.phone-group {
  position: relative;
  height: 320px;
  perspective: 1200px; /* Adds depth */
}

.phone {
  position: absolute;
  width: 220px;
  transition: transform 0.6s ease-out, opacity 0.6s ease-out;
  --translateX: 0px;
  will-change: transform;
}

/* FAR LEFT */
.far-left-phone {
  left: 28%;
  transform: translateX(-50%) translateX(var(--translateX)) scale(0.75);
  z-index: 1;
}

/* LEFT */
.left-phone {
  left: 40%;
  transform: translateX(-50%) translateX(var(--translateX)) scale(0.85);
  z-index: 2;
}

/* CENTER */
.center-phone {
  left: 48%;
  transform: translateX(-50%) translateX(var(--translateX)) scale(1);
  z-index: 5; 
  filter: drop-shadow(0 40px 60px rgba(0,0,0,0.4));
}

/* RIGHT */
.right-phone {
  left: 60%;
  transform: translateX(-50%) translateX(var(--translateX)) scale(0.85);
  z-index: 2;
}

/* FAR RIGHT */
.far-right-phone {
  left: 72%;
  transform: translateX(-50%) translateX(var(--translateX)) scale(0.75);
  z-index: 1;
}
.card-section {
  min-height: 600px;  
  display: flex;
  flex-direction: column;
  justify-content: center;
  padding: 100px 0;
  background: white;
}
.card-heading {
  text-align: center;
  margin-bottom: 60px;
}
.card-heading h2 {
  font-size: 38px;
  font-weight: 600;
  color: #0b0f2a;
}
/* Taxi Container */
.moving-taxi {
  position: absolute;
  left: -10px;
  width: 42px;
  z-index: 20;
  transition: top 1.2s cubic-bezier(0.45, 0.05, 0.55, 0.95);
  transform: translateX(-50%); /* Center it on the line */
}
.moving-taxi img {
  width: 230%;
  filter: 
  hue-rotate(-15deg)   
  saturate(85%)        
  brightness(90%)      
  contrast(110%);
}
/* Real Driving Motion */
@keyframes driveTaxi {

  0% {
    top: 0px;
  }

  25% {
    top: 110px;
  }

  50% {
    top: 220px;
  }

  75% {
    top: 330px;
  }

  100% {
    top: 0px;
  }
}
.ride-section {
  padding: 60px 0;
  position: relative;
  overflow: hidden;
  background: var(--single_landing_header_bg);
}
/* Subtle grid background */
.ride-section::before {
  content: "";
  position: absolute;
  inset: 0;
  background-image:  linear-gradient(rgba(255,255,255,0.05) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255,255,255,0.05) 1px, transparent 1px);
  background-size: 60px 60px;
  pointer-events: none;
}
.advantage-card-description{
  color: white;
}
.section-title {
  font-size: 36px;
  font-weight: 600;
  margin-bottom: 20px;
  color: white;
}

/* Phone */
.phone-wrapper {
  text-align: center;
}
.user-phone-img {
  width: 465px;
  height: 100%;
}
.driver-phone-img{
  width: 465px;
  height: 100%;
}
/* Right Side */
.top-description {
  font-size: 16px;
  color: #ffffff;
  margin-bottom: 40px;
}
/* Timeline */
.timeline {
  position: relative;
  padding-left: 40px;
}
/* Vertical Line */
.timeline::before {
  content: "";
  position: absolute;
  left: 14px;
  top: 0;
  width: 2px;
  height: 100%;
  background: #f3b463;
}
.phone-img{
  width: 372px;
  margin-bottom: 50px;
}
.timeline-item {
  position: relative;
  align-items: flex-start;
  width: 100%;     /* or just completely remove width */
}
.timeline-item .circle {
  position: absolute;
  left: -38px;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: #FFB86C;
  border: 2px solid #EA682A;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  color: #161414;
}
.timeline-item .content {
  padding-left: 40px;
}
.timeline-item h5 {
  font-size: 18px;
  font-weight: 600;
  margin-bottom: 8px;
  color: #000000;
}
.timeline-item p {
  font-size: 14px;
  color: #5a5353;
  max-width: 420px;
}
/* Active Step */
.timeline-item.active .circle {
  background: #f7850d;
  border-color: #FFB86C;
  color: #fff;
  box-shadow: 0 0 15px rgba(177, 149, 221, 0.6);
}
.timeline-item.active h5 {
  color: var(--single_landing_header_bg);
}
.timeline-item.active p {
  color: #78747c;
}
.timeline::after {
  display: none !important;
}
.about-company {
  padding: 100px 0;
  position: relative;
  overflow: hidden;
  background: #ffffff; 
}
/* ===== Keep Content Above Shapes ===== */
.about-company .container {
  position: relative;
  z-index: 2;
}
.bg-shapes {
  position: absolute;
  width: 100%;
  height: 100%;
  top: 0;
  left: 0;
  pointer-events: none;
  z-index: 0;
}
.shape {
  position: absolute;
  opacity: 0.07;
  animation: floatShape 14s ease-in-out infinite alternate;
}
/* LEFT SIDE LARGE CIRCLE */
.circle-left {
  width: 220px;
  height: 220px;
  background: #263293;
  border-radius: 50%;
  top: 20%;
  left: -80px;
}
/* RIGHT SIDE CIRCLE */
.circle-right {
  width: 150px;
  height: 150px;
  background: #6f7cff;
  border-radius: 50%;
  bottom: 25%;
  right: -60px;
}
/* BOTTOM TRIANGLE */
.triangle-bottom {
  width: 0;
  height: 0;
  border-left: 120px solid transparent;
  border-right: 120px solid transparent;
  border-top: 200px solid #263293;
  bottom: -200px;
  left: 30%;
}
/* SMALL DOT FOR DETAIL */
.small-dot {
  width: 80px;
  height: 80px;
  background: #263293;
  border-radius: 50%;
  top: 65%;
  right: 30%;
}

/* Smooth Floating */
@keyframes floatShape {
  from { transform: translateY(0px) rotate(0deg); }
  to { transform: translateY(40px) rotate(15deg); }
}
/* ===== Image Enhancement ===== */
.about-company-img {
  width: 100%;
  max-width: 500px;
  border-radius: 20px;
  transition: 0.5s ease;
}
.about-company-img:hover {
  transform: scale(1.05) rotate(1deg);
}
/* ===== Tag Upgrade ===== */
.about-tag {
  background: var(--single_landing_header_bg);
  color: white;
  padding: 6px 18px;
  font-size: 14px;
  font-weight: 600;
  border-radius: 50px;
  display: inline-block;
  margin-bottom: 20px;
  letter-spacing: 1px;
}
/* ===== Title Enhancement ===== */
.about-title {
  font-size: 32px;
  font-weight: 700;
  margin-bottom: 20px;
  position: relative;
}
.about-title::after {
  content: "";
  width: 60px;
  height: 4px;
  background: var(--single_landing_header_bg);
  display: block;
  margin-top: 10px;
  border-radius: 2px;
}
/* ===== List Animation ===== */
.about-list li {
  position: relative;
  padding-left: 40px;
  margin-bottom: 18px;
  font-weight: 500;
  font-size: 18px;
  transition: 0.3s ease;
  margin-top: 30px;
}
.about-list li::before {
  content: "✔";
  position: absolute;
  left: 0;
  top: 0;
  width: 28px;
  height: 28px;
  background: var(--single_landing_header_bg);
  color: #fff;
  border-radius: 50%;
  text-align: center;
  line-height: 28px;
  font-size: 14px;
  transition: 0.3s ease;
}
.about-list li:hover {
  transform: translateX(8px);
  color: var(--single_landing_header_bg);
}
.about-list li:hover::before {
  transform: scale(1.1) rotate(10deg);
}
/* SECTION */
.contact-section {
  position: relative;
  padding: 50px 0;  
  color: #fff;
  overflow: hidden;
}
.contact-section .container {
  max-width: 1000px;   
}
.bg-video {
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  z-index: 0;
}
.contact-overlay {
  position: absolute;
  inset: 0;
  background: rgba(0,0,0,0.55);
  z-index: 1;
}

.contact-content {
  position: relative;
  z-index: 2;
}
.contact-section h2 {
  font-size: 24px;   
}
.contact-section p {
  font-size: 14px;   
}
.contact-card {
  background: #fff;
  padding: 20px;
  border-radius: 6px;
  box-shadow: 0 8px 20px rgba(0,0,0,0.2);
  width: 485px;
  min-height: 116px;
}
.contact-card h5 {
  margin-bottom: 15px;
  font-size: 16px;
}
.form-control {
  border-radius: 0;
  border: 1px solid #ddd;
  font-size: 13px;
  padding: 6px 10px;
}
.sendbtn {
  background-color: var(--single_landing_header_bg);
  border: none;
  padding: 6px 20px;
  font-size: 13px;
}
.contact-info p {
  margin-bottom: 15px;
  font-size: 13px;
}
.contact-icon {
  width: 41px;   
  border-radius: 14px;
}
.contact-description {
  margin-left: 15px;
  font-size: 13px;
}

.feature-box {
  display: flex;
  gap: 15px;
  margin-bottom: 40px;
}
.feature-number {
  min-width: 60px;
  height: 60px;
  background: #ffffff;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
  font-size: 20px;
  color: var(--single_landing_header_bg);
  box-shadow: 0 8px 20px rgba(0,0,0,0.05);
}
.feature-content h5 {
  font-weight: 600;
  margin-bottom: 8px;
}
.feature-content p {
  font-size: 14px;
  color: #6c757d;
  margin: 0;
}
/* APP DOWNLOAD SECTION */
.app-download-section {
  background: #fff;
  overflow: hidden;
}

.app-card {
  background: var(--lp-hero-bg, var(--single_landing_header_bg));
  box-shadow: var(--lp-shadow-lift, none);
  border-radius: 28px;
  padding: 40px 50px;
  position: relative;
  overflow: hidden;
}

.app-card .btn-primary,
.app-card .btn-success {
  border: 0;
  border-radius: 999px;
  background: #fff;
  color: var(--lp-primary-dark, #0f766e);
  font-weight: 700;
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.16);
}

.app-card .btn-primary:hover,
.app-card .btn-success:hover {
  background: var(--lp-accent-soft, #fef9c3);
  color: var(--lp-primary-deep, #064e47);
}

.app-card h2 {
  font-size: 32px;
  line-height: 1.3;
  color: white;
}

.app-card p {
  font-size: 14px;
  max-width: 420px;
  color: white;
}

/* RIGHT IMAGE SECTION */
.phone-wrapper {
  position: relative;
  min-height: 420px;
}

/* COMMON PHONE STYLE */
.phone-img {
  position: absolute;
  bottom: 0;
  transition: 0.3s ease;
  max-width: 100%;
  height: auto;
}

/* BIG PHONE */
.phone-1 {
  left: 40px;
  max-width: 230px;
  z-index: 2;
  top: 16px;
  bottom: 0;
}

/* SMALL PHONE */
.phone-2 {
  left: 253px;
  max-width: 180px;
  z-index: 1;
  top: auto;
  bottom: -97px;
}
.store-btn{
  height: 45px;  
  width: auto;
  object-fit: contain;
  cursor: pointer;
  transition: 0.3s ease;
}
.store-btn:hover {
  transform: scale(1.05);
}
.about-section {
  position: relative;
  padding: 100px 0;
  color: #fff;
  overflow: hidden;
  background-color: white;
  overflow-x: hidden;   /* only horizontal */
}
.about-title {
  font-size: 42px;
  font-weight: 700;
  margin-bottom: 20px;
}
.about-title span {
  color: var(--single_landing_header_bg);
}
.about-text {
  font-size: 16px;
  line-height: 1.8;
  opacity: 0.9;
  color: #000000;
  padding: 8px;
  margin-top: 37px;
}
.about-btn {
  border-color: #000000;
  padding: 12px 30px;
  border-radius: 30px;
  font-weight: 600;
  transition: 0.3s;
  background-color: #fffefe;
  color: #000000;
}
.about-btn:hover {
  background: #000000;
  color: #fafafa;
  transform: translateY(-3px);
}
.img-wrapper {
  width: 475px;
  max-width: 100%;
  overflow: hidden;
  border-radius: 20px;
  position: relative;
}
.about-section .row {
  overflow: hidden;
}
.about-section .col-lg-6 {
  overflow: hidden;
}
.about-img {
  width: 100%;
  display: block;
  border-radius: 20px;
  max-width: 500px;
}
.about-img:hover {
  transform: scale(1.05);
}
/* CEO Section Enhancement */
.about-ceo-section {
  background:  #ffffff;
  padding: 80px 0;
  overflow: hidden;
}
.ceo-heading {
  position: relative;
  display: inline-block;
  display: flex;
  align-items: center;   
  gap: 12px;
}

.ceo-heading::after {
  content: "";
  position: absolute;
  left: 10%;
  bottom: -10px;
  transform: translateX(-50%);
  width: 80px;
  height: 5px;
  background: var(--single_landing_header_bg);
  border-radius: 2px;
  margin-top: 10px;
}
.ceo-img-wrapper {
  display: inline-block;
  border-radius: 25px;
  position: relative;
  margin-top: 0px; 
}
.ceo-img {
  width: 100%;
  max-width: 580px;
  border-radius: 20px;
   
}

/* Floating Keyframes */
@keyframes floatImage {
    0% {
        transform: translateY(0px);
    }
    50% {
        transform: translateY(-15px);
    }
    100% {
        transform: translateY(0px);
    }
}
.line-container {
    position: relative;
    display: inline-block;
    overflow: hidden;
}

.line-text {
    display: inline-block;
    white-space: nowrap;
    margin-left: 20px;
}
.vertical-line {
    position: absolute;
    top: 0;
    right: 0;
    width: 3px;
    height: 100%;
    background: var(--single_landing_header_bg);
}
@keyframes blink {
    0%,100% { opacity: 1; }
    50% { opacity: 0; }
}


/* RESPONSIVE */
@media (max-width: 992px) {
.phone-1,
.phone-2 {
  position: relative;
  transform: rotate(0);
  margin-bottom: 20px;
}
}

@media (min-width: 769px) and (max-width: 1024px) {
 
.hero-title {
  font-size: 1rem;
}
.orbit-1 {
  width: 250px;
  height: 250px;
} 
.orbit-2 {
  width: 350px;
  height: 350px;
  animation-duration: 30s;
}
.hero-right-fintech {
  right: 0px;
  height: 500px;
}
.hero-section{
  padding:50px;
  height: 663px;
}

.hero-phone-img {
  width: 456px;
  height: 100%;
  z-index: 2;
  position: relative;
  margin-left: 0px;
}
.mock-video {
  width: 103%;
  height: 102%;
  object-fit: cover;
}
.contact-card {
  width: 450px;
}
.contact-description{
  font-size: 15px;
}
.contact-icon{
  width: 40px;
  border-radius: 10px;
}
.driver-phone-img {
  width: 397px;
  height: 100%;
}
.user-phone-img {
  width: 397px;
  height: 100%;
}
.phone-img {
  width: 311px;
  margin-bottom: 20px;
}
.far-left-phone{
  display: none;
}
.far-right-phone{
  display: none;
}
.right-phone {
  left: 64%;
  transform: translateX(-50%) translateX(var(--translateX, 0px)) scale(0.9);
  z-index: 2;
}
.phone-1 {
  max-width: 204px;
  top: 65px;
}
.phone-2 {
  max-width: 168px;
  left: 228px;
  bottom: -67px;
}

}
@media (min-width: 427px) and (max-width: 768px) {
.timeline-item {
  position: relative;
  align-items: flex-start;
  width: 80%;
}
.hero-title {
  font-size: 1rem;
}
.orbit-1 {
  width: 250px;
  height: 250px;
} 
.orbit-2 {
  width: 350px;
  height: 350px;
  animation-duration: 30s;
}
.hero-right-fintech {
  right: 0px;
  height: 500px;
}
 .hero-section{
  padding:50px;
  height: 693px;
}
.hero-phone-img {
  width: 456px;
  height: 100%;
  z-index: 2;
  position: relative;
  margin-left: 0px;
}
.mock-video {
  width: 103%;
  height: 102%;
  object-fit: cover;
}
.contact-card {
  width: 550px;
  text-align: center;
  margin-left: auto;
  margin-right: auto;
}
.contact-description{
  font-size: 15px;
}
.contact-icon{
  width: 40px;
  border-radius: 10px;
 margin-left: 270px;
 margin-bottom: 30px;
}
.about-text {
  font-size: 14px;
}
.about-title {
  font-size: 25px;
}
.about-tag {
  font-size: 20px;
}
.phone-img {
  width: 311px;
  margin-bottom: 20px;
}
.far-left-phone{
  display: none;
}
.far-right-phone{
  display: none;
}
.center-phone {
  left: 44%;
  transform: translateX(-50%) translateX(var(--translateX, 0px)) scale(1);
  z-index: 3;
}
.phone-1 {
  left: 20px;
  max-width: 190px;
  top: -120px;
}
.phone-2 {
  left: 180px;
  max-width: 150px;
  top: -70px;
}
.user-phone-img {
  width: 400px;
  height: 100%;
}
.driver-phone-img {
  width: 400px;
  height: 100%;
}
.app-card {
  min-height: 500px;
}

.phone-wrapper {
  min-height: auto;
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 15px;
  margin-top: 30px;
  flex-wrap: wrap;
}

.phone-img {
  position: relative;
  top: unset !important;
  left: unset !important;
  bottom: unset !important;
  transform: none !important;
  margin: 0 auto;
}

}
/* MOBILE ONLY */
@media (max-width: 426px) {

  .app-card {
    padding: 30px 20px;
    text-align: center;
  }

  .phone-wrapper {
    min-height: auto;
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 15px;
    margin-top: 30px;
    flex-wrap: wrap;
  }

  .phone-img {
    position: relative !important;
    top: unset !important;
    left: unset !important;
    bottom: unset !important;
    transform: none !important;
    margin: 0 auto;
  }

  .phone-1 {
    max-width: 180px;
  }

  .phone-2 {
    max-width: 140px;
  }
}
@media (min-width: 376px) and (max-width: 425px) {
.hero-title {
  font-size: 1rem;
}
.orbit-1 {
  width: 250px;
  height: 250px;
} 
.orbit-2 {
  width: 350px;
  height: 350px;
  animation-duration: 30s;
}
.hero-right-fintech {
  right: 0px;
  height: 500px;
}
 .hero-section{
  padding:50px;
  height: 850px;
}
.hero-phone-img {
  width: 456px;
  height: 100%;
  z-index: 2;
  position: relative;
  margin-left: 0px;
}
.mock-video {
  width: 103%;
  height: 102%;
  object-fit: cover;
}
.contact-description{
  font-size: 15px;
}
.contact-card {
  width: 390px;
}
.contact-icon{
  width: 40px;
  border-radius: 10px;
}
.timeline-item {
  position: relative;
  align-items: flex-start;
  width: 90%;
}
.user-phone-img {
  width: 319px;
  height: 100%;
}
.driver-phone-img {
  width: 319px;
  height: 100%;
}
.about-text {
  font-size: 14px;
}
.about-title {
  font-size: 25px;
}
.about-tag {
  font-size: 20px;
}
.about-company-img {
  width: 400px;
}
.phone-img {
  width: 211px;
  margin-bottom: 20px;
}
.far-left-phone{
  display: none;
}
.far-right-phone{
  display: none;
}
.right-phone {
 display: none;
}
.left-phone{
  display: none;
}
.phone-1 {
  left: 9px;
  max-width: 198px;
  z-index: 1;
  top: 47px;
}
.phone-2 {
  display: none;
}
.circle-left{
  display: none;
}
.circle-right{
  display:none;
}
.small-dot{
  display:none;
}
.about-list{
  margin-top:50px;
}

}
@media (min-width: 320px) and (max-width: 375px) {
.hero-title {
  font-size: 13px;
}
.orbit-1 {
  width: 190px;
  height: 190px;
} 
.orbit-2 {
  width: 250px;
  height: 250px;
  animation-duration: 30s;
}
.hero-right-fintech {
  right: 0px;
  height: 363px;
}
 .hero-section{
  padding:50px;
  height: 775px;
}
.hero-phone-img {
  width: 314px;
  height: 100%;
  z-index: 2;
  position: relative;
  margin-left: 0px;
}
.mock-video {
  width: 103%;
  height: 102%;
  object-fit: cover;
}
.contact-description{
  font-size: 15px;
}
.contact-card {
  width: 340px;
}
.contact-icon{
  width: 40px;
  border-radius: 10px;
}
.user-phone-img {
  width: 250px;
  height: 100%;
}
.driver-phone-img {
  width: 250px;
  height: 100%;
}
.timeline-item {
  position: relative;
  align-items: flex-start;
  width: 88%;
}
.about-text {
  font-size: 14px;
}
.about-title {
  font-size: 25px;
}
.about-tag {
  font-size: 20px;
}
.about-company-img {
  width: 350px;
}
.phone-img {
  width: 211px;
  margin-bottom: 20px;
}
.far-left-phone{
  display: none;
}
.far-right-phone{
  display: none;
}
.right-phone {
 display: none;
}
.left-phone{
  display: none;
}
.phone-1 {
  left: 13px;
  max-width: 226px;
  z-index: 2;
  top: 16px;
}
.phone-2{
  display: none;
}
.circle-left{
  display: none;
}
.circle-right{
  display:none;
}
.small-dot{
  display:none;
}
.about-list{
  margin-top:50px;
}
}
@media (min-width: 100px) and (max-width: 320px) {
.hero-section {
  height: 165vh; 
} 
.hero-title {
  font-size: 1.5rem;
}
.hero-phone-img {
  width: 341px;
  height: 190%;
  z-index: 2;
  position: relative;
  margin-left: 0px;
}
.orbit-1 {
  width: 210px;
  height: 210px;
}
.orbit-2 {
  width: 301px;
  height: 291px;
  animation-duration: 30s;
}
.play-btn,
.appstore-btn {
  padding: 8px 18px;      
  font-weight: 200;        
  font-size: 10px;         
  border-radius: 50px;
  transition: all 0.3s ease;
  box-shadow: none;        
  width: 400px;
  height: 62px;
}
.contact-description{
  font-size: 15px;
}
.contact-card {
  width: 293px;
}
.contact-icon{
  width: 40px;
  border-radius: 10px;
}
.driver-phone-img {
  width: 228px;
  height: 100%;
}
.timeline-item{
  width: 88%;
}
.user-phone-img {
  width: 228px;
  height: 100%;
}
.about-text {
  font-size: 17px;
}
.about-title {
  font-size: 28px;
}
.about-tag {
  font-size: 23px;
}
.about-company-img {
  width: 300px;
}

.far-left-phone{
  display: none;
}
.far-right-phone{
  display: none;
}
.right-phone {
 display: none;
}
.left-phone{
  display: none;
}
.hero-title{
  font-size: 17px;
}
.phone-1 {
  left: -7px;
  max-width: 226px;
  z-index: 2;
  top: 16px;
}
.phone-2{
  display: none;
}
.download-btn:hover {
  font-size: 11px;
  width: 183px;
  height: 56px;
}
.circle-left{
  display: none;
}
.circle-right{
  display:none;
}
.small-dot{
  display:none;
}
.about-list{
  margin-top:50px;
}
}
@media (max-width: 991px) {
.about-section{
  margin-top: 50px;
}
.about-ceo-section {
  text-align: center;
}
.about-section{
  text-align: center;
  padding: 0px;
}
.about-title{
  justify-content: center;
}
.ceo-heading::after {
  margin-bottom: 0px;
  left: 35%
}
}
@media (min-width: 100px) and (max-width: 320px) {
.about-title{
  font-size: 25px;
}
.about-text{
  font-size: 18px;
}
.ceo-heading::after {
  display: none;
}
.about-section{
  margin-top: 30px;
}
.contact-recaptcha{
  margin-left: 0px;
}
}
@media (max-width: 320px) {
  .g-recaptcha {
    transform: scale(0.75);
    transform-origin: left top;
  }
}
@media (max-width: 320px) {
  .g-recaptcha {
    transform: scale(0.85);
    transform-origin: 0 0;
  }
}
@media (min-width: 769px) {
  .app-card {
    margin-top: 80px;
  }
}
@media (max-width: 768px){

  .app-card{
    padding: 30px 20px;
    text-align: center;
  }

  .phone-wrapper{
    min-height: auto;
    margin-top: 40px;

    display: flex;
    justify-content: center;
    align-items: flex-end;
    gap: 20px;
    flex-wrap: nowrap;
  }

  .phone-img{
    position: relative !important;
    left: auto !important;
    top: auto !important;
    bottom: auto !important;
    transform: none !important;
    margin: 0 !important;
  }

  .phone-1{
    width: 190px;
  }

  .phone-2{
    width: 150px;
  }
}

/* =========================
  MOBILE
========================= */

@media (max-width: 426px){

  .phone-wrapper{
    gap: 10px;
  }

  .phone-1{
    width: 170px;
  }

  .phone-2{
    width: 130px;
  }
}

/* =========================
  SMALL MOBILE
========================= */

@media (max-width: 375px){

  .phone-wrapper{
    flex-direction: column;
    align-items: center;
  }

  .phone-2{
    margin-top: -40px !important;
  }
}

/* Tablet + Mobile + Desktop View on Mobile */
@media (max-width: 1024px) {

  .app-card {
    padding: 30px 20px;
    text-align: center;
  }

  .app-download-section .row {
    flex-direction: column;
  }

  .app-download-section .phone-wrapper {
    position: static;
    min-height: auto;
    margin-top: 30px;
    display: flex;
    justify-content: center;
    align-items: flex-end;
    gap: 20px;
  }

  .app-download-section .phone-img {
    position: static !important;
    transform: none !important;
    margin: 0;
  }

  .app-download-section .phone-1 {
    max-width: 220px;
    width: 50%;
    top: 65px;
  }

  .app-download-section .phone-2 {
    max-width: 170px;
    width: 40%;
    left: 228px;
    bottom: -67px;
  }
  
}
@media (max-width: 375px) {

  .app-download-section .phone-wrapper {
    display: flex;
    justify-content: center;
    align-items: center;
    width: 100%;
  }

  .app-download-section .phone-1 {
    position: static !important;
    width: 180px !important;
    max-width: 100% !important;
    margin: 0 auto !important;
    left: auto !important;
    right: auto !important;
  }

  .app-download-section .phone-2 {
    display: none !important;
  }
}

</style>