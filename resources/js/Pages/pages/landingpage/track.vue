<script setup>
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import LandingHeader from '@/Components/singlelandingheader.vue';
import LandingFooter from '@/Components/singlelandingfooter.vue';

const props = defineProps({
  state: { type: String, default: 'form' },
  tracking: { type: Object, default: null },
  token: { type: String, default: null },
  selectedLocale: { type: String, default: 'en' },
});

// The status words are fixed, so they are translated here rather than through the landing CMS.
const TEXT = {
  en: {
    title: 'Track your parcel', subtitle: 'See where your parcel is. No account needed.',
    orderNo: 'Order number', phone: 'Phone number on the order', phoneHint: 'The sender’s, the recipient’s, or the booking phone.',
    find: 'Track', finding: 'Looking…', notFound: 'We couldn’t find a parcel with those details. Check the order number and phone number.',
    missingTitle: 'This tracking link isn’t available', missingText: 'It may be wrong, switched off, or too old. You can look your parcel up with its order number instead.',
    order: 'Order', driver: (n) => `${n} is handling your parcel`, progress: (d, t) => `${d} of ${t} delivered`,
    refreshed: 'Updates automatically', another: 'Track another parcel',
    ret: { returning: 'We couldn’t deliver this parcel. It is on its way back to the sender.', returned: 'This parcel is back with the sender.', returnFailed: 'The return could not be completed. Our team will be in touch.' },
    stage: { searching: 'Finding a driver', driver_assigned: 'Driver on the way', in_transit: 'On its way', delivered: 'Delivered', cancelled: 'Cancelled', no_driver: 'No driver found', failed: 'Could not be delivered' },
    step: { placed: 'Order placed', driver_assigned: 'Driver assigned', pickup_done: 'Picked up', pickup_failed: 'Pickup failed', dropoff_done: 'Delivered', dropoff_failed: 'Delivery failed', cancelled: 'Order cancelled', return_started: 'Returning to sender', returned: 'Returned to sender', return_failed: 'Return could not be completed' },
  },
  es: {
    title: 'Sigue tu paquete', subtitle: 'Mira dónde está tu paquete. No necesitas una cuenta.',
    orderNo: 'Número de pedido', phone: 'Teléfono del pedido', phoneHint: 'El del remitente, el del destinatario o el de la reserva.',
    find: 'Buscar', finding: 'Buscando…', notFound: 'No encontramos un paquete con esos datos. Revisa el número de pedido y el teléfono.',
    missingTitle: 'Este enlace de seguimiento no está disponible', missingText: 'Puede ser incorrecto, estar desactivado o ser demasiado antiguo. Puedes buscar tu paquete con el número de pedido.',
    order: 'Pedido', driver: (n) => `${n} se encarga de tu paquete`, progress: (d, t) => `${d} de ${t} entregados`,
    refreshed: 'Se actualiza automáticamente', another: 'Seguir otro paquete',
    ret: { returning: 'No pudimos entregar este paquete. Va de vuelta al remitente.', returned: 'Este paquete ya está con el remitente.', returnFailed: 'No se pudo completar la devolución. Nuestro equipo se pondrá en contacto.' },
    stage: { searching: 'Buscando conductor', driver_assigned: 'Conductor en camino', in_transit: 'En camino', delivered: 'Entregado', cancelled: 'Cancelado', no_driver: 'No se encontró conductor', failed: 'No se pudo entregar' },
    step: { placed: 'Pedido realizado', driver_assigned: 'Conductor asignado', pickup_done: 'Recogido', pickup_failed: 'Falló la recogida', dropoff_done: 'Entregado', dropoff_failed: 'Falló la entrega', cancelled: 'Pedido cancelado', return_started: 'Devolviendo al remitente', returned: 'Devuelto al remitente', return_failed: 'No se pudo completar la devolución' },
  },
  ar: {
    title: 'تتبّع طردك', subtitle: 'اعرف أين طردك. لا حاجة إلى حساب.',
    orderNo: 'رقم الطلب', phone: 'رقم الهاتف في الطلب', phoneHint: 'هاتف المرسل أو المستلم أو صاحب الحجز.',
    find: 'تتبّع', finding: 'جارٍ البحث…', notFound: 'لم نجد طردًا بهذه البيانات. تحقق من رقم الطلب ورقم الهاتف.',
    missingTitle: 'رابط التتبع هذا غير متاح', missingText: 'قد يكون خاطئًا أو معطّلًا أو قديمًا جدًا. يمكنك البحث عن طردك برقم الطلب.',
    order: 'الطلب', driver: (n) => `${n} يتولى طردك`, progress: (d, t) => `تم تسليم ${d} من ${t}`,
    refreshed: 'يتحدّث تلقائيًا', another: 'تتبّع طردًا آخر',
    ret: { returning: 'لم نتمكن من تسليم هذا الطرد. إنه في طريق العودة إلى المرسل.', returned: 'عاد هذا الطرد إلى المرسل.', returnFailed: 'تعذّر إكمال الإرجاع. سيتواصل معك فريقنا.' },
    stage: { searching: 'جارٍ البحث عن سائق', driver_assigned: 'السائق في الطريق', in_transit: 'في الطريق', delivered: 'تم التسليم', cancelled: 'ملغى', no_driver: 'لم يُعثر على سائق', failed: 'تعذّر التسليم' },
    step: { placed: 'تم تقديم الطلب', driver_assigned: 'تم تعيين سائق', pickup_done: 'تم الاستلام', pickup_failed: 'فشل الاستلام', dropoff_done: 'تم التسليم', dropoff_failed: 'فشل التسليم', cancelled: 'تم إلغاء الطلب', return_started: 'قيد الإرجاع إلى المرسل', returned: 'تمت إعادته إلى المرسل', return_failed: 'تعذّر إكمال الإرجاع' },
  },
  fr: {
    title: 'Suivez votre colis', subtitle: 'Voyez où se trouve votre colis. Aucun compte nécessaire.',
    orderNo: 'Numéro de commande', phone: 'Téléphone de la commande', phoneHint: 'Celui de l’expéditeur, du destinataire ou de la réservation.',
    find: 'Suivre', finding: 'Recherche…', notFound: 'Nous n’avons trouvé aucun colis avec ces informations. Vérifiez le numéro de commande et le téléphone.',
    missingTitle: 'Ce lien de suivi n’est pas disponible', missingText: 'Il est peut-être erroné, désactivé ou trop ancien. Vous pouvez chercher votre colis avec son numéro de commande.',
    order: 'Commande', driver: (n) => `${n} s’occupe de votre colis`, progress: (d, t) => `${d} sur ${t} livrés`,
    refreshed: 'Mise à jour automatique', another: 'Suivre un autre colis',
    ret: { returning: 'Nous n’avons pas pu livrer ce colis. Il retourne chez l’expéditeur.', returned: 'Ce colis est de retour chez l’expéditeur.', returnFailed: 'Le retour n’a pas pu être effectué. Notre équipe vous contactera.' },
    stage: { searching: 'Recherche d’un livreur', driver_assigned: 'Livreur en route', in_transit: 'En route', delivered: 'Livré', cancelled: 'Annulé', no_driver: 'Aucun livreur trouvé', failed: 'Livraison impossible' },
    step: { placed: 'Commande passée', driver_assigned: 'Livreur attribué', pickup_done: 'Récupéré', pickup_failed: 'Échec de la récupération', dropoff_done: 'Livré', dropoff_failed: 'Échec de la livraison', cancelled: 'Commande annulée', return_started: 'Retour à l’expéditeur', returned: 'Retourné à l’expéditeur', return_failed: 'Le retour n’a pas pu être effectué' },
  },
};

const t = computed(() => TEXT[String(props.selectedLocale || 'en').toLowerCase().slice(0, 2)] || TEXT.en);
const live = ref(props.tracking);
const found = computed(() => props.state === 'found' && live.value);
const good = (key) => !String(key).endsWith('_failed') && key !== 'cancelled';

const when = (iso) => {
  if (!iso) return '';
  try { return new Date(iso).toLocaleString(String(props.selectedLocale || 'en'), { dateStyle: 'medium', timeStyle: 'short' }); } catch (e) { return iso; }
};

// ---- look-up form
const values = reactive({ order_no: '', phone: '' });
const sending = ref(false);
const failed = ref(false);

const submit = async () => {
  sending.value = true;
  failed.value = false;
  try {
    const { data } = await axios.post('/track/lookup', values);
    window.location.href = data.url;
  } catch (e) {
    failed.value = true;
  } finally {
    sending.value = false;
  }
};

// ---- keep an open job fresh
let timer = null;
const refresh = async () => {
  try {
    const { data } = await axios.get(`/track/${props.token}/data`);
    live.value = data.data;
    if (!data.data.is_active) stop();
  } catch (e) {
    /* a hiccup keeps the last known timeline; the next tick tries again */
  }
};
const stop = () => { if (timer) { clearInterval(timer); timer = null; } };

onMounted(() => { if (found.value && live.value.is_active) timer = setInterval(refresh, 20000); });
onBeforeUnmount(stop);
</script>

<template>
  <div style="overflow: hidden;">
    <Head :title="t.title"><meta name="robots" content="noindex, nofollow" /></Head>

    <section class="track-hero">
      <LandingHeader />
      <div class="container text-center">
        <h1 class="text-white fw-bolder mb-3">{{ t.title }}</h1>
        <p class="track-hero__subtitle mx-auto">{{ t.subtitle }}</p>
      </div>
    </section>

    <section class="track-body">
      <div class="container">
        <div class="track-card">
          <!-- A shared link that works -->
          <template v-if="found">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
              <div>
                <div class="text-muted small">{{ t.order }}</div>
                <h3 class="mb-0">{{ live.order_no }}</h3>
              </div>
              <span class="track-stage" :class="{ 'track-stage--bad': ['cancelled', 'no_driver', 'failed'].includes(live.stage), 'track-stage--ok': live.stage === 'delivered' }">{{ t.stage[live.stage] || live.stage }}</span>
            </div>
            <div v-if="live.return_state" class="alert mt-3 mb-0 py-2" :class="live.return_state === 'failed' ? 'alert-danger' : 'alert-warning'">{{ live.return_state === 'returning' ? t.ret.returning : live.return_state === 'returned' ? t.ret.returned : t.ret.returnFailed }}</div>
            <p v-if="live.driver_first_name && live.is_active" class="text-muted mt-3 mb-0">{{ t.driver(live.driver_first_name) }}</p>
            <p v-if="live.dropoffs_total > 1" class="text-muted small mb-0 mt-1">{{ t.progress(live.dropoffs_done, live.dropoffs_total) }}</p>

            <ol class="track-steps mt-4">
              <li v-for="(step, i) in live.timeline" :key="i" :class="{ 'track-steps__bad': !good(step.key) }">
                <span class="track-steps__dot"></span>
                <div class="track-steps__label">{{ t.step[step.key] || step.key }}</div>
                <div class="track-steps__time">{{ when(step.at) }}</div>
              </li>
            </ol>

            <div class="d-flex justify-content-between align-items-center mt-4 flex-wrap gap-2">
              <small v-if="live.is_active" class="text-muted"><i class="ri-refresh-line"></i> {{ t.refreshed }}</small>
              <span v-else></span>
              <a href="/track" class="small">{{ t.another }}</a>
            </div>
          </template>

          <!-- Unknown or expired link -->
          <template v-else-if="state === 'missing'">
            <h3 class="mb-2">{{ t.missingTitle }}</h3>
            <p class="text-muted">{{ t.missingText }}</p>
            <a href="/track" class="btn btn-primary">{{ t.title }}</a>
          </template>

          <!-- Look up by number + phone -->
          <form v-else @submit.prevent="submit">
            <div v-if="failed" class="alert alert-danger py-2">{{ t.notFound }}</div>
            <div class="mb-3">
              <label class="form-label" for="track-no">{{ t.orderNo }}</label>
              <input id="track-no" v-model="values.order_no" class="form-control" placeholder="CR-000123" autocomplete="off" required />
            </div>
            <div class="mb-3">
              <label class="form-label" for="track-phone">{{ t.phone }}</label>
              <input id="track-phone" v-model="values.phone" type="tel" class="form-control" autocomplete="tel" required />
              <small class="text-muted">{{ t.phoneHint }}</small>
            </div>
            <button class="btn btn-primary" type="submit" :disabled="sending">{{ sending ? t.finding : t.find }}</button>
          </form>
        </div>
      </div>
    </section>

    <LandingFooter />
  </div>
</template>

<style scoped>
.track-hero { background: var(--lp-hero-bg, var(--lp-primary-dark, #0f766e)); padding: 150px 0 80px; }
.track-hero__subtitle { max-width: 600px; color: rgba(255, 255, 255, 0.8); font-size: 1.1rem; }
.track-body { background: #f6f7fb; padding: 0 0 80px; }
.track-card { position: relative; max-width: 640px; margin: -40px auto 0; padding: 32px; border-radius: 20px; background: #fff; box-shadow: 0 16px 40px rgba(15, 23, 42, 0.1); }
.track-card :deep(label), .track-card :deep(h3) { color: #1f2937 !important; }
.track-card :deep(.btn-primary) { background-color: var(--lp-primary-dark, #0f766e) !important; border-color: var(--lp-primary-dark, #0f766e) !important; color: #fff !important; }
.track-card :deep(.form-control) { background-color: #fff !important; border: 1px solid #d1d5db !important; color: #1f2937 !important; }
.track-card :deep(.form-control:focus) { border-color: var(--lp-primary-dark, #0f766e) !important; box-shadow: 0 0 0 3px color-mix(in srgb, var(--lp-primary) 28%, transparent); }
.track-stage { padding: 6px 14px; border-radius: 999px; background: #e0f2f1; color: #0f766e; font-weight: 600; font-size: 0.9rem; }
.track-stage--ok { background: #dcfce7; color: #15803d; }
.track-stage--bad { background: #fee2e2; color: #b91c1c; }
.track-steps { list-style: none; margin: 0; padding: 0; }
.track-steps li { position: relative; padding: 0 0 22px 28px; border-inline-start: 2px solid #e5e7eb; margin-inline-start: 8px; }
.track-steps li:last-child { border-inline-start-color: transparent; padding-bottom: 0; }
.track-steps__dot { position: absolute; inset-inline-start: -9px; top: 2px; width: 16px; height: 16px; border-radius: 50%; background: var(--lp-primary-dark, #0f766e); border: 3px solid #fff; box-shadow: 0 0 0 2px var(--lp-primary-dark, #0f766e); }
.track-steps__bad .track-steps__dot { background: #dc2626; box-shadow: 0 0 0 2px #dc2626; }
.track-steps__label { color: #1f2937; font-weight: 600; }
.track-steps__time { color: #6b7280; font-size: 0.85rem; }
</style>
