<script>
import EcommerceStorePortalLayout from '../../../Components/EcommerceStorePortalLayout.vue';
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';
import SpBadge from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';

export default {
  components: { EcommerceStorePortalLayout, Link, SpListPageTemplate, SpCard, SpAlert, SpBadge },
  props: { storePortal: Object, app_for: String },
  setup(props) {
    const file = ref(null);
    const busy = ref(false);
    const result = ref(null);
    const fileError = ref('');

    const send = async (apply) => {
      if (!file.value) return;
      busy.value = true;
      fileError.value = '';
      try {
        const form = new FormData();
        form.append('file', file.value);
        form.append('apply', apply ? '1' : '0');
        const { data } = await axios.post('/ecommerce/store/data/catalog/import', form);
        result.value = data.data;
        if (apply && data.data.applied) {
          Swal.fire('Done', `${data.data.summary.changed} variant(s) updated.`, 'success');
        }
      } catch (error) {
        result.value = null;
        fileError.value = error.response?.data?.errors?.file?.[0] || error.response?.data?.message || 'The file could not be processed.';
      } finally {
        busy.value = false;
      }
    };

    const onPick = (event) => {
      file.value = event.target.files[0] || null;
      result.value = null;
      fileError.value = '';
    };

    const apply = async () => {
      if (props.app_for === 'demo') return;
      const ok = await Swal.fire({ title: 'Apply these changes?', text: `${result.value.summary.changed} variant(s) will change.`, icon: 'question', showCancelButton: true });
      if (ok.isConfirmed) await send(true);
    };

    const describe = (changes) => Object.entries(changes).map(([k, c]) => `${k.replace(/_/g, ' ')}: ${c.from ?? '—'} → ${c.to ?? '—'}`).join(', ');
    return { file, busy, result, fileError, send, onPick, apply, describe };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Bulk update" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate title="Bulk update prices and stock" subtitle="Change many variants at once from a spreadsheet">
      <template #actions>
        <Link href="/ecommerce/store/catalog" class="sp-btn sp-btn--secondary sp-btn--sm">Back to catalog</Link>
      </template>

      <SpCard class="mb-3">
        <ol class="mb-0 ps-3">
          <li>Download your catalogue: <a class="sp-btn sp-btn--secondary sp-btn--sm" href="/ecommerce/store/data/catalog/export" data-action="download">Download CSV</a></li>
          <li>Change <code>price</code>, <code>compare_at_price</code> and <code>stock_qty</code> in a spreadsheet. Leave a cell blank to keep it; write <code>none</code> in compare_at_price to remove it. Keep the <code>sku</code> column. Other columns are ignored.</li>
          <li>Upload the file to see what would change. Nothing is saved until you press Apply, and if any row has a problem nothing is saved at all.</li>
        </ol>
      </SpCard>

      <SpCard>
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <input type="file" accept=".csv,text/csv" class="sp-input" style="max-width: 360px" data-input="file" @change="onPick" />
          <button type="button" class="sp-btn sp-btn--primary sp-btn--sm" :disabled="!file || busy" data-action="preview" @click="send(false)">Check the file</button>
        </div>
        <SpAlert v-if="fileError" variant="danger" title="Cannot read the file" class="mt-3">{{ fileError }}</SpAlert>
      </SpCard>

      <template v-if="result">
        <div class="d-flex flex-wrap gap-3 my-3" data-summary>
          <SpBadge variant="info">{{ result.summary.rows }} rows</SpBadge>
          <SpBadge variant="success">{{ result.summary.changed }} will change</SpBadge>
          <SpBadge variant="neutral">{{ result.summary.unchanged }} unchanged</SpBadge>
          <SpBadge :variant="result.summary.errors ? 'danger' : 'neutral'">{{ result.summary.errors }} with problems</SpBadge>
        </div>

        <SpAlert v-if="result.applied" variant="success" title="Applied">The changes are saved.</SpAlert>
        <SpAlert v-else-if="result.summary.errors" variant="danger" title="Nothing was saved">Fix the rows below and upload the file again.</SpAlert>
        <div v-else-if="result.summary.changed" class="mb-3">
          <button type="button" class="sp-btn sp-btn--primary" :disabled="busy" data-action="apply" @click="apply">Apply {{ result.summary.changed }} change(s)</button>
        </div>
        <SpAlert v-else variant="info" title="Nothing to change">Every row already matches your catalogue.</SpAlert>

        <div class="vstack gap-1 mt-2">
          <div v-for="r in result.rows.filter((x) => x.status !== 'unchanged')" :key="r.line" class="d-flex gap-2 align-items-start">
            <SpBadge :variant="r.status === 'error' ? 'danger' : 'success'">line {{ r.line }}</SpBadge>
            <div><strong>{{ r.sku }}</strong> <span v-if="r.status === 'changed'" class="sp-caption">{{ describe(r.changes) }}</span><span v-for="e in r.errors" :key="e" class="text-danger"> {{ e }}</span></div>
          </div>
        </div>
      </template>
    </SpListPageTemplate>
  </EcommerceStorePortalLayout>
</template>
