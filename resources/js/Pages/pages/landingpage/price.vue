<script setup>
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import LandingHeader from '@/Components/singlelandingheader.vue';
import LandingFooter from '@/Components/singlelandingfooter.vue';

const props = defineProps({
  options: { type: Object, default: () => ({ categories: [], size_tiers: [], express: false }) },
  selectedLocale: { type: String, default: 'en' },
  singlelandingHeader: { type: Object, default: null },
});

// Fixed wording, translated here rather than through the landing CMS.
const TEXT = {
  en: {
    title: 'What will it cost?', subtitle: 'Get a price for your parcel in seconds. No account needed.',
    from: 'Pickup address', to: 'Drop-off address', type: 'What are you sending?', anyType: 'Not sure', size: 'Size', anySize: 'Automatic',
    speed: 'Delivery speed', standard: 'Standard', express: 'Express', calc: 'Get price', calculating: 'Calculating…',
    typeToSearch: 'Start typing an address…', pick: 'Pick an address from the list.', searchDown: 'Address search is unavailable right now.',
    est: 'Estimated price', about: (km) => `About ${km} km`, note: 'This is an estimate. The final price is confirmed in the app before you book.',
    book: 'Book in the app', android: 'Google Play', ios: 'App Store', again: 'Start over',
    errors: { outside_service_area: 'Sorry, we don’t deliver from that pickup location yet.', category_not_allowed: 'We can’t carry that kind of item.', address_not_found: 'We couldn’t find one of those addresses. Pick it from the suggestions.', no_pricing_rule: 'Pricing isn’t available for this area yet.', parcel_too_large: 'That parcel is too large for us.', generic: 'We couldn’t get a price right now. Please try again.' },
  },
  es: {
    title: '¿Cuánto costará?', subtitle: 'Obtén el precio de tu paquete en segundos. Sin cuenta.',
    from: 'Dirección de recogida', to: 'Dirección de entrega', type: '¿Qué vas a enviar?', anyType: 'No estoy seguro', size: 'Tamaño', anySize: 'Automático',
    speed: 'Velocidad de entrega', standard: 'Estándar', express: 'Exprés', calc: 'Ver precio', calculating: 'Calculando…',
    typeToSearch: 'Empieza a escribir una dirección…', pick: 'Elige una dirección de la lista.', searchDown: 'La búsqueda de direcciones no está disponible ahora.',
    est: 'Precio estimado', about: (km) => `Unos ${km} km`, note: 'Es una estimación. El precio final se confirma en la app antes de reservar.',
    book: 'Reservar en la app', android: 'Google Play', ios: 'App Store', again: 'Empezar de nuevo',
    errors: { outside_service_area: 'Lo sentimos, aún no entregamos desde esa dirección de recogida.', category_not_allowed: 'No podemos transportar ese tipo de artículo.', address_not_found: 'No encontramos una de las direcciones. Elígela de las sugerencias.', no_pricing_rule: 'Aún no hay precios para esta zona.', parcel_too_large: 'Ese paquete es demasiado grande.', generic: 'No pudimos obtener un precio ahora. Inténtalo de nuevo.' },
  },
  ar: {
    title: 'كم ستكلّف؟', subtitle: 'احصل على سعر طردك في ثوانٍ. دون حساب.',
    from: 'عنوان الاستلام', to: 'عنوان التسليم', type: 'ماذا تريد أن ترسل؟', anyType: 'لست متأكدًا', size: 'الحجم', anySize: 'تلقائي',
    speed: 'سرعة التوصيل', standard: 'عادي', express: 'سريع', calc: 'احسب السعر', calculating: 'جارٍ الحساب…',
    typeToSearch: 'ابدأ بكتابة عنوان…', pick: 'اختر عنوانًا من القائمة.', searchDown: 'البحث عن العناوين غير متاح الآن.',
    est: 'السعر التقديري', about: (km) => `حوالي ${km} كم`, note: 'هذا سعر تقديري. يُؤكَّد السعر النهائي في التطبيق قبل الحجز.',
    book: 'احجز في التطبيق', android: 'Google Play', ios: 'App Store', again: 'ابدأ من جديد',
    errors: { outside_service_area: 'عذرًا، لا نوصّل من موقع الاستلام هذا بعد.', category_not_allowed: 'لا يمكننا نقل هذا النوع من الأغراض.', address_not_found: 'لم نجد أحد العناوين. اخترْه من الاقتراحات.', no_pricing_rule: 'الأسعار غير متاحة لهذه المنطقة بعد.', parcel_too_large: 'هذا الطرد كبير جدًا.', generic: 'تعذّر الحصول على سعر الآن. حاول مرة أخرى.' },
  },
  fr: {
    title: 'Combien ça coûte ?', subtitle: 'Obtenez le prix de votre colis en quelques secondes. Sans compte.',
    from: 'Adresse de retrait', to: 'Adresse de livraison', type: 'Que souhaitez-vous envoyer ?', anyType: 'Je ne sais pas', size: 'Taille', anySize: 'Automatique',
    speed: 'Vitesse de livraison', standard: 'Standard', express: 'Express', calc: 'Voir le prix', calculating: 'Calcul…',
    typeToSearch: 'Commencez à saisir une adresse…', pick: 'Choisissez une adresse dans la liste.', searchDown: 'La recherche d’adresses est indisponible pour le moment.',
    est: 'Prix estimé', about: (km) => `Environ ${km} km`, note: 'Ceci est une estimation. Le prix final est confirmé dans l’application avant la réservation.',
    book: 'Réserver dans l’application', android: 'Google Play', ios: 'App Store', again: 'Recommencer',
    errors: { outside_service_area: 'Désolé, nous ne livrons pas encore depuis ce lieu de retrait.', category_not_allowed: 'Nous ne pouvons pas transporter ce type d’article.', address_not_found: 'Nous n’avons pas trouvé l’une des adresses. Choisissez-la dans les suggestions.', no_pricing_rule: 'Les tarifs ne sont pas encore disponibles pour cette zone.', parcel_too_large: 'Ce colis est trop volumineux.', generic: 'Impossible d’obtenir un prix pour le moment. Réessayez.' },
  },
};
const t = computed(() => TEXT[String(props.selectedLocale || 'en').toLowerCase().slice(0, 2)] || TEXT.en);

// ---- address fields: type, pick a suggestion
const makeField = () => reactive({ text: '', picked: null, suggestions: [], open: false, down: false });
const fields = { pickup: makeField(), dropoff: makeField() };
const timers = {};

const search = (key) => {
  const f = fields[key];
  f.picked = null; // typing again un-picks it
  clearTimeout(timers[key]);
  if (f.text.trim().length < 3) { f.suggestions = []; f.open = false; return; }
  timers[key] = setTimeout(async () => {
    try {
      const { data } = await axios.get('/price/places', { params: { q: f.text.trim() } });
      f.down = !!data.unavailable;
      f.suggestions = data.places || [];
      f.open = f.suggestions.length > 0;
    } catch (e) {
      f.down = true; f.suggestions = []; f.open = false;
    }
  }, 300);
};
const choose = (key, place) => {
  const f = fields[key];
  f.text = place.text; f.picked = place; f.open = false; f.suggestions = [];
};
onBeforeUnmount(() => Object.values(timers).forEach(clearTimeout));

// ---- the estimate
const form = reactive({ category_id: '', size_tier_id: '', service_level: 'standard' });
const busy = ref(false);
const error = ref('');
const result = ref(null);

const point = (f) => (f.picked.lat != null && f.picked.lng != null ? { lat: f.picked.lat, lng: f.picked.lng } : { place_id: f.picked.id });

const submit = async () => {
  error.value = '';
  if (!fields.pickup.picked || !fields.dropoff.picked) { error.value = t.value.pick; return; }
  busy.value = true;
  try {
    const { data } = await axios.post('/price/estimate', {
      pickup: point(fields.pickup), dropoff: point(fields.dropoff),
      category_id: form.category_id || null, size_tier_id: form.size_tier_id || null, service_level: form.service_level,
    });
    result.value = data.estimate;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  } catch (e) {
    const code = e.response?.data?.error_code;
    error.value = t.value.errors[code] || t.value.errors.generic;
  } finally {
    busy.value = false;
  }
};

const money = computed(() => (result.value ? `${result.value.currency || ''}${Number(result.value.total).toFixed(2)}` : ''));
const reset = () => { result.value = null; };
</script>

<template>
  <div style="overflow: hidden;">
    <Head :title="t.title"><meta name="robots" content="index, follow" /></Head>

    <section class="price-hero">
      <LandingHeader />
      <div class="container text-center">
        <h1 class="text-white fw-bolder mb-3">{{ t.title }}</h1>
        <p class="price-hero__subtitle mx-auto">{{ t.subtitle }}</p>
      </div>
    </section>

    <section class="price-body">
      <div class="container">
        <div class="price-card">
          <!-- The answer -->
          <div v-if="result" class="text-center py-3">
            <div class="text-muted">{{ t.est }}</div>
            <div class="price-card__amount">{{ money }}</div>
            <div class="text-muted">{{ t.about(result.distance_km) }}</div>
            <p class="small text-muted mt-3 mb-4">{{ t.note }}</p>
            <div class="d-flex justify-content-center flex-wrap gap-2 mb-3">
              <a v-if="singlelandingHeader?.user_play_link" :href="singlelandingHeader.user_play_link" target="_blank" rel="noopener" class="btn btn-primary">{{ t.book }} · {{ t.android }}</a>
              <a v-if="singlelandingHeader?.user_apple_link" :href="singlelandingHeader.user_apple_link" target="_blank" rel="noopener" class="btn btn-primary">{{ t.book }} · {{ t.ios }}</a>
            </div>
            <button class="btn btn-link" type="button" @click="reset">{{ t.again }}</button>
          </div>

          <!-- The questions -->
          <form v-else @submit.prevent="submit" novalidate>
            <div v-if="error" class="alert alert-danger py-2">{{ error }}</div>

            <div v-for="key in ['pickup', 'dropoff']" :key="key" class="mb-3 price-field">
              <label class="form-label" :for="`price-${key}`">{{ key === 'pickup' ? t.from : t.to }}</label>
              <input :id="`price-${key}`" v-model="fields[key].text" class="form-control" :class="{ 'price-picked': fields[key].picked }" :placeholder="t.typeToSearch" autocomplete="off" @input="search(key)" @focus="fields[key].open = fields[key].suggestions.length > 0" />
              <small v-if="fields[key].down" class="text-danger">{{ t.searchDown }}</small>
              <ul v-if="fields[key].open" class="price-suggest list-unstyled">
                <li v-for="p in fields[key].suggestions" :key="p.id"><button type="button" @click="choose(key, p)">{{ p.text }}</button></li>
              </ul>
            </div>

            <div class="row g-3">
              <div v-if="options.categories.length" class="col-md-6">
                <label class="form-label" for="price-type">{{ t.type }}</label>
                <select id="price-type" v-model="form.category_id" class="form-select">
                  <option value="">{{ t.anyType }}</option>
                  <option v-for="c in options.categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
              </div>
              <div v-if="options.size_tiers.length" class="col-md-6">
                <label class="form-label" for="price-size">{{ t.size }}</label>
                <select id="price-size" v-model="form.size_tier_id" class="form-select">
                  <option value="">{{ t.anySize }}</option>
                  <option v-for="s in options.size_tiers" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
              </div>
              <div v-if="options.express" class="col-12">
                <label class="form-label d-block">{{ t.speed }}</label>
                <div class="btn-group" role="group">
                  <button type="button" class="btn" :class="form.service_level === 'standard' ? 'btn-primary' : 'btn-outline-secondary'" @click="form.service_level = 'standard'">{{ t.standard }}</button>
                  <button type="button" class="btn" :class="form.service_level === 'express' ? 'btn-primary' : 'btn-outline-secondary'" @click="form.service_level = 'express'">{{ t.express }}</button>
                </div>
              </div>
            </div>

            <button class="btn btn-primary mt-4" type="submit" :disabled="busy">{{ busy ? t.calculating : t.calc }}</button>
          </form>
        </div>
      </div>
    </section>

    <LandingFooter />
  </div>
</template>

<style scoped>
.price-hero { background: var(--lp-hero-bg, var(--lp-primary-dark, #0f766e)); padding: 150px 0 80px; }
.price-hero__subtitle { max-width: 600px; color: rgba(255, 255, 255, 0.8); font-size: 1.1rem; }
.price-body { background: #f6f7fb; padding: 0 0 80px; }
.price-card { position: relative; max-width: 680px; margin: -40px auto 0; padding: 32px; border-radius: 20px; background: #fff; box-shadow: 0 16px 40px rgba(15, 23, 42, 0.1); }
.price-card :deep(label) { color: #1f2937 !important; }
.price-card :deep(.btn-primary) { background-color: var(--lp-primary-dark, #0f766e) !important; border-color: var(--lp-primary-dark, #0f766e) !important; color: #fff !important; }
.price-card :deep(.form-control), .price-card :deep(.form-select) { background-color: #fff !important; border: 1px solid #d1d5db !important; color: #1f2937 !important; }
.price-card :deep(.form-control:focus), .price-card :deep(.form-select:focus) { border-color: var(--lp-primary-dark, #0f766e) !important; box-shadow: 0 0 0 3px color-mix(in srgb, var(--lp-primary) 28%, transparent); }
.price-card :deep(.form-control.price-picked) { border-color: #16a34a !important; }
.price-card__amount { font-size: 3rem; font-weight: 800; color: var(--lp-primary-dark, #0f766e); line-height: 1.2; }
.price-field { position: relative; }
.price-suggest { position: absolute; z-index: 20; inset-inline: 0; margin: 2px 0 0; padding: 4px 0; background: #fff; border: 1px solid #d1d5db; border-radius: 10px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12); max-height: 260px; overflow: auto; }
.price-suggest button { display: block; width: 100%; padding: 8px 14px; text-align: start; border: 0; background: transparent; color: #1f2937; }
.price-suggest button:hover { background: #f3f4f6; }
</style>
