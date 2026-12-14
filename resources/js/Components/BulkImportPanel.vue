<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

/**
 * Bulk upload for a branch's products or menu: template downloads, upload, live progress, preview, confirm, report of
 * anything skipped, and the recent uploads. Talks to the endpoints under `basePath` (portal, app API or admin; same shape).
 */
const props = defineProps({
  basePath: { type: String, required: true },
  limits: { type: Object, required: true },
  noun: { type: String, default: 'products' },
  keyLabel: { type: String, default: 'SKU' },
  intro: { type: String, default: '' },
  pictureNaming: { type: String, default: 'the SKU, for example RICE-5KG.jpg' },
  linkColumn: { type: String, default: 'image_url' },
  disabled: { type: Boolean, default: false },
});

const file = ref(null);
const fileInput = ref(null);
const zip = ref(null);
const zipInput = ref(null);
const mode = ref('upsert');
const stopOnError = ref(false);
const sending = ref(false);
const batch = ref(null);
const history = ref([]);
const filter = ref('all');
const errorText = ref('');
let timer = null;

const modeLabels = {
  upsert: `Create new and update existing ${props.noun}`,
  create_only: `Only create new ${props.noun}`,
  update_only: `Only update existing ${props.noun}`,
};

const inFlight = computed(() => batch.value?.in_flight);
const percent = computed(() => {
  const p = batch.value?.progress;
  return p && p.total ? Math.min(100, Math.round((p.done / p.total) * 100)) : 0;
});
const canConfirm = computed(() => {
  const s = batch.value?.summary;
  return batch.value?.status === 'previewed' && s && (s.created + s.updated) > 0;
});
const rows = computed(() => {
  const all = batch.value?.rows || [];
  return filter.value === 'all' ? all : all.filter((r) => r.action === filter.value);
});

const statusText = computed(() => ({
  queued: 'Waiting to start. Large files run in the background; if this stays here for more than a minute, the import worker may not be running.',
  checking: 'Checking your file…',
  confirmed: 'Starting the import…',
  importing: 'Importing…',
}[batch.value?.status] || ''));

const badge = (action) => ({ created: 'success', updated: 'info', unchanged: 'secondary', skipped: 'secondary', error: 'danger' }[action] || 'secondary');
const changeText = (row) => Object.entries(row.changes || {}).map(([f, c]) => `${f}: ${c.from ?? '—'} → ${c.to ?? '—'}`).join(', ');
const when = (iso) => (iso ? new Date(iso).toLocaleString() : '');

const fail = (error) => {
  if (error.response?.status === 413) {
    errorText.value = 'The server refused the upload because it is too large (the web server limit is lower than the files). See "Server setup" in the hints below.';
    return;
  }
  const errors = error.response?.data?.errors;
  errorText.value = errors ? Object.values(errors).flat().join(' ') : (error.response?.data?.alertMessage || error.response?.data?.message || 'Something went wrong.');
};

const loadHistory = async () => {
  try {
    history.value = (await axios.get(`${props.basePath}/batches`)).data.batches;
  } catch (e) { /* the history is a convenience */ }
};

const poll = () => {
  clearTimeout(timer);
  if (!batch.value?.in_flight) return;
  timer = setTimeout(async () => {
    try {
      batch.value = (await axios.get(`${props.basePath}/batches/${batch.value.id}`)).data;
    } catch (e) {
      fail(e);
      return;
    }
    if (batch.value.in_flight) poll(); else { filter.value = 'all'; loadHistory(); }
  }, 1500);
};

const onFile = (e) => {
  file.value = e.target.files[0] || null;
  batch.value = null;
  errorText.value = '';
};

const onZip = (e) => {
  zip.value = e.target.files[0] || null;
  batch.value = null;
  errorText.value = '';
};

const megabytes = (bytes) => Math.round((bytes / 1048576) * 10) / 10;

// The server refuses a request bigger than its PHP limit with no useful message, so say it here, before sending.
const tooBig = () => {
  const limit = props.limits.server_upload_megabytes;
  const total = (file.value?.size || 0) + (zip.value?.size || 0);
  if (limit > 0 && total > limit * 1048576) {
    errorText.value = `These files are ${megabytes(total)} MB together, but this server accepts at most ${limit} MB per upload. Send a smaller ZIP, or ask whoever runs the server to raise the limit (see "Server setup" in the hints below).`;
    return true;
  }
  if (zip.value && zip.value.size > props.limits.zip_megabytes * 1048576) {
    errorText.value = `The ZIP is ${megabytes(zip.value.size)} MB; ${props.limits.zip_megabytes} MB at most. Split it into parts.`;
    return true;
  }
  return false;
};

const upload = async () => {
  if (!file.value || tooBig()) return;
  sending.value = true;
  errorText.value = '';
  try {
    const form = new FormData();
    form.append('file', file.value);
    if (zip.value) form.append('pictures', zip.value);
    form.append('mode', mode.value);
    form.append('stop_on_error', stopOnError.value ? '1' : '0');
    batch.value = (await axios.post(props.basePath, form, { headers: { 'Content-Type': 'multipart/form-data' } })).data;
    filter.value = 'all';
    poll();
    loadHistory();
  } catch (e) {
    fail(e);
  } finally {
    sending.value = false;
  }
};

const confirmImport = async () => {
  const s = batch.value.summary;
  const ok = await Swal.fire({ title: 'Save these changes?', text: `${s.created} new, ${s.updated} updated.`, icon: 'question', showCancelButton: true });
  if (!ok.isConfirmed) return;
  try {
    batch.value = (await axios.post(`${props.basePath}/batches/${batch.value.id}/confirm`)).data;
    poll();
  } catch (e) {
    fail(e);
  }
};

const open = async (id) => {
  try {
    batch.value = (await axios.get(`${props.basePath}/batches/${id}`)).data;
    filter.value = 'all';
    errorText.value = '';
    poll();
  } catch (e) {
    fail(e);
  }
};

const reset = () => {
  batch.value = null;
  file.value = null;
  zip.value = null;
  if (fileInput.value) fileInput.value.value = '';
  if (zipInput.value) zipInput.value.value = '';
};

onMounted(loadHistory);
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
  <div class="vstack gap-3">
    <div class="card">
      <div class="card-header fw-semibold">1. Get the template</div>
      <div class="card-body">
        <p class="text-muted small mb-2">
          {{ intro }} Up to {{ limits.rows }} rows and {{ limits.megabytes }} MB per file.
        </p>
        <div class="d-flex gap-2 flex-wrap align-items-center">
          <a :href="`${basePath}/template?format=xlsx`" class="btn btn-primary btn-sm">Excel template</a>
          <a :href="`${basePath}/template?format=csv`" class="btn btn-outline-secondary btn-sm">CSV template</a>
          <a :href="`${basePath}/template?format=json`" class="btn btn-outline-secondary btn-sm">JSON template</a>
          <span class="text-muted small">or edit what you have:</span>
          <a :href="`${basePath}/export?format=xlsx`" class="btn btn-outline-secondary btn-sm">Export my {{ noun }} (Excel)</a>
          <a :href="`${basePath}/export?format=csv`" class="btn btn-outline-secondary btn-sm">CSV</a>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header fw-semibold">2. Upload and check</div>
      <div class="card-body">
        <div class="row g-3 align-items-end">
          <div class="col-md-5">
            <label class="form-label">File (.xlsx, .csv or .json)</label>
            <input ref="fileInput" type="file" class="form-control" accept=".xlsx,.csv,.json,.txt" @change="onFile">
          </div>
          <div class="col-md-4">
            <label class="form-label">What should happen</label>
            <select v-model="mode" class="form-select">
              <option v-for="m in limits.modes" :key="m" :value="m">{{ modeLabels[m] }}</option>
            </select>
          </div>
          <div class="col-md-8">
            <label class="form-label">Pictures (optional .zip)</label>
            <input ref="zipInput" type="file" class="form-control" accept=".zip" :disabled="!limits.zip_supported" @change="onZip">
            <div class="form-text">
              <template v-if="limits.zip_supported">Pictures named after {{ pictureNaming }}. Up to {{ limits.zip_megabytes }} MB; each picture {{ limits.picture_megabytes }} MB at most. Rules are in the hints below.</template>
              <template v-else>This server cannot read ZIP files yet (the PHP "zip" extension is missing). Use picture links instead, or see "Server setup" below.</template>
            </div>
          </div>
          <div class="col-md-3">
            <button class="btn btn-primary" :disabled="!file || sending || inFlight || disabled" @click="upload">
              {{ sending ? 'Uploading…' : 'Check file' }}
            </button>
          </div>
          <div class="col-12">
            <label class="d-flex gap-2 align-items-center small text-muted">
              <input v-model="stopOnError" type="checkbox">
              Save nothing if any {{ noun.replace(/s$/, '') }} has a problem (otherwise good ones are saved and bad ones skipped)
            </label>
          </div>
        </div>
        <div v-if="errorText" class="alert alert-danger mt-3 mb-0">{{ errorText }}</div>
      </div>
    </div>

    <div v-if="batch" class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">
          {{ batch.status === 'previewed' ? '3. Preview — nothing is saved yet' : batch.status === 'completed' ? 'Imported' : batch.status === 'failed' ? 'Not imported' : 'Working…' }}
        </span>
        <span class="text-muted small">{{ batch.file }}</span>
      </div>
      <div class="card-body">
        <div v-if="inFlight">
          <p class="mb-2">{{ statusText }}</p>
          <div v-if="batch.status === 'importing'" class="progress" style="height: 1.25rem;">
            <div class="progress-bar" role="progressbar" :style="{ width: percent + '%' }">
              {{ batch.progress.done }} / {{ batch.progress.total }}
            </div>
          </div>
          <p v-if="batch.status === 'importing'" class="text-muted small mt-2 mb-0">You can leave this page; the import keeps running and shows up in the list below.</p>
        </div>

        <div v-else>
          <div v-if="batch.error" class="alert alert-danger">{{ batch.error }}</div>

          <div v-if="batch.summary" class="d-flex gap-2 flex-wrap mb-3">
            <span class="badge text-bg-success">{{ batch.summary.created }} new</span>
            <span class="badge text-bg-info">{{ batch.summary.updated }} updated</span>
            <span class="badge text-bg-secondary">{{ batch.summary.unchanged }} unchanged</span>
            <span class="badge text-bg-secondary">{{ batch.summary.skipped }} skipped</span>
            <span class="badge" :class="batch.summary.errors ? 'text-bg-danger' : 'text-bg-secondary'">{{ batch.summary.errors }} with errors</span>
            <span v-if="batch.summary.categories_created" class="badge text-bg-warning">{{ batch.summary.categories_created }} new categories</span>
            <span v-if="batch.summary.pictures_in_zip !== undefined" class="badge text-bg-info">{{ batch.summary.pictures_matched }} of {{ batch.summary.pictures_in_zip }} ZIP pictures matched</span>
          </div>

          <div v-if="batch.summary?.pictures_unmatched" class="alert alert-warning">
            <div class="fw-semibold mb-1">{{ batch.summary.pictures_unmatched }} picture(s) in the ZIP matched nothing and were not used:</div>
            <div class="small">{{ batch.summary.unmatched_pictures.join(', ') }}<span v-if="batch.summary.pictures_unmatched > batch.summary.unmatched_pictures.length">, …</span></div>
            <div class="small mt-1">Name each picture exactly like the product's SKU (or item name), or write its file name in the image_file column.</div>
          </div>

          <div v-if="batch.warnings.length" class="alert alert-warning">
            <div class="fw-semibold mb-1">{{ batch.warnings.length }} picture(s) could not be added (the {{ noun.replace(/s$/, '') }} itself was saved):</div>
            <ul class="mb-0 small">
              <li v-for="(w, i) in batch.warnings.slice(0, 10)" :key="i">{{ w.key }}: {{ w.message }}</li>
            </ul>
          </div>

          <a v-if="batch.has_report" :href="`${basePath}/batches/${batch.id}/report`" class="btn btn-outline-secondary btn-sm mb-3">
            Download the list of problems (CSV)
          </a>

          <div class="d-flex gap-2 flex-wrap mb-2">
            <button v-for="f in ['all', 'created', 'updated', 'error']" :key="f" class="btn btn-sm"
                    :class="filter === f ? 'btn-primary' : 'btn-outline-secondary'" @click="filter = f">
              {{ f === 'all' ? 'All' : f === 'error' ? 'Errors' : f }}
            </button>
          </div>

          <div class="table-responsive">
            <table class="table table-sm align-middle">
              <thead><tr><th>Line</th><th>{{ keyLabel }}</th><th>Result</th><th>Details</th></tr></thead>
              <tbody>
                <tr v-for="row in rows" :key="`${row.line}-${row.key}`">
                  <td>{{ row.line }}</td>
                  <td>{{ row.key }}</td>
                  <td><span class="badge" :class="`text-bg-${badge(row.action)}`">{{ row.action }}</span></td>
                  <td class="small text-muted">
                    <span v-if="row.errors.length" class="text-danger">{{ row.errors.join(' ') }}</span>
                    <span v-else-if="row.message">{{ row.message }}</span>
                    <span v-else>{{ changeText(row) }}</span>
                  </td>
                </tr>
                <tr v-if="!rows.length"><td colspan="4" class="text-muted small">Nothing to show.</td></tr>
              </tbody>
            </table>
          </div>
          <p v-if="batch.summary?.rows_hidden" class="text-muted small">
            Showing the first rows only ({{ batch.summary.rows_hidden }} more not listed). Every problem is in the downloadable list.
          </p>

          <div class="d-flex gap-2 align-items-center mt-3">
            <button v-if="batch.status === 'previewed'" class="btn btn-primary" :disabled="!canConfirm || disabled" @click="confirmImport">Confirm and save</button>
            <button class="btn btn-outline-secondary" @click="reset">Upload another file</button>
            <span v-if="batch.status === 'previewed' && batch.summary?.errors" class="text-muted small">
              {{ noun }} with errors will be skipped. Fix them in the file and upload again.
            </span>
          </div>
        </div>
      </div>
    </div>

    <div v-if="history.length" class="card">
      <div class="card-header fw-semibold">Recent uploads</div>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>When</th><th>File</th><th>Status</th><th>New / updated</th><th /></tr></thead>
          <tbody>
            <tr v-for="h in history" :key="h.id">
              <td class="small">{{ when(h.created_at) }}</td>
              <td class="small">{{ h.file }}</td>
              <td><span class="badge" :class="h.status === 'completed' ? 'text-bg-success' : h.status === 'failed' ? 'text-bg-danger' : 'text-bg-secondary'">{{ h.status }}</span></td>
              <td class="small">{{ h.summary ? `${h.summary.created} / ${h.summary.updated}` : '—' }}</td>
              <td><button class="btn btn-link btn-sm p-0" @click="open(h.id)">Open</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <details class="card">
      <summary class="card-header fw-semibold" style="cursor: pointer;">Hints and rules (files, pictures, server setup)</summary>
      <div class="card-body small">
        <h6 class="fw-semibold">1. The file</h6>
        <ul>
          <li>Use the template: it has every column, the required ones marked, an Instructions sheet and a Reference sheet with your own categories (and brands).</li>
          <li>Excel (.xlsx), CSV (UTF-8) or JSON. Up to {{ limits.rows }} rows and {{ limits.megabytes }} MB per file; split bigger files and upload the parts one by one.</li>
          <li>A blank cell keeps the current value. Type <code>none</code> to clear an optional value. Required values cannot be cleared.</li>
          <li>Nothing is saved until you click <b>Confirm and save</b>. The preview is exactly what saving will do.</li>
          <li>A product with a problem is skipped and listed (download the list of problems); the good ones are still saved. Tick "Save nothing if any problem" to make it all or nothing.</li>
          <li>Saving the same file again is safe: products already saved show as "unchanged".</li>
          <li>The three modes: create and update, only create (existing ones are skipped), only update (new ones are skipped).</li>
        </ul>

        <h6 class="fw-semibold">2. Pictures from web links (<code>{{ linkColumn }}</code>)</h6>
        <ul>
          <li>Put a public link that opens the picture itself, for example <code>https://www.example.com/images/rice.jpg</code>. Share pages (Google Drive, Dropbox "view" links) are not pictures and will fail.</li>
          <li>JPG, PNG or WebP (GIF too, except for e-commerce), {{ limits.picture_megabytes }} MB at most each. The link must start with http:// or https://, on the normal web ports.</li>
          <li>Links to private or internal addresses (localhost, 192.168.x.x, 10.x.x.x and similar) are refused for safety, also when a link redirects there.</li>
          <li>Pictures are downloaded after the products are saved, never during the preview. A broken link does not stop the product: it is saved without the picture and listed as a warning.</li>
          <li>Blank keeps the current picture. <code>none</code> removes it (not available for e-commerce). An exported file leaves this column blank on purpose.</li>
          <li>E-commerce: several links separated by <code>|</code> (up to 8, the first is the cover), used only for products that have no pictures yet.</li>
        </ul>

        <h6 class="fw-semibold">3. Pictures from a ZIP</h6>
        <ul>
          <li>Pick the .zip next to the file. Both are checked together, and the preview tells you how many pictures matched and lists any that matched nothing.</li>
          <li>Name each picture after {{ pictureNaming }}. Upper/lower case, the extension and folders inside the ZIP do not matter: <code>photos/rice-5kg.PNG</code> matches <code>RICE-5KG</code>.</li>
          <li>Or write the picture's file name in the <code>image_file</code> column; that always wins over the automatic match. A name that is not in the ZIP is an error for that product, so typos are never silent. E-commerce: several names separated by <code>|</code>.</li>
          <li>If a row also has a picture link, the link is used and the ZIP is ignored for that row.</li>
          <li>Grocery, Pharmacy and Food: a matching picture replaces the current one. E-commerce: only products without pictures get them, so uploading again never duplicates.</li>
          <li>A row with no matching picture keeps its current picture. To add pictures to products that already exist, upload an export of them together with the ZIP.</li>
          <li>JPG, PNG or WebP (GIF too, except e-commerce), {{ limits.picture_megabytes }} MB per picture, up to 10,000 pictures and {{ limits.zip_megabytes }} MB unpacked per ZIP. Anything that is not a real picture, password protected or too large is skipped with a warning and the product is still saved.</li>
          <li>Hidden files (__MACOSX, .DS_Store, Thumbs.db) are ignored. Two pictures with the same name: the first is used, the other is reported.</li>
          <li>The ZIP is never unpacked onto the server's disk, and it is deleted when the import finishes.</li>
        </ul>

        <h6 class="fw-semibold">4. Server setup (for whoever runs the server)</h6>
        <p class="mb-2">
          This server currently accepts uploads up to
          <b>{{ limits.server_upload_megabytes > 0 ? limits.server_upload_megabytes + ' MB' : 'any size (no PHP limit set)' }}</b>
          and ZIP files are <b>{{ limits.zip_supported ? 'supported' : 'NOT supported (PHP zip extension missing)' }}</b>.
          The page checks your files against this limit before sending them.
        </p>
        <ol>
          <li>
            <b>Run the database update once</b> (adds the tables for uploads and ZIPs):
            <pre class="mb-2">php artisan migrate</pre>
          </li>
          <li>
            <b>Allow big uploads in PHP</b> (php.ini or the PHP-FPM pool file), at least as large as your biggest ZIP plus the file, then restart PHP:
            <pre class="mb-2">upload_max_filesize = 256M
post_max_size = 260M
memory_limit = 512M
max_execution_time = 300</pre>
          </li>
          <li>
            <b>Allow big uploads in the web server</b> (the default is often only 1 MB, which shows as "413 Request Entity Too Large"). Nginx, in the server block, then reload:
            <pre class="mb-2">client_max_body_size 260M;</pre>
            Apache: <code>LimitRequestBody 272629760</code>. A proxy or CDN in front (Cloudflare and similar) has its own limit too.
          </li>
          <li>
            <b>Enable the PHP zip extension</b> if ZIPs show as not supported (Debian/Ubuntu: <code>sudo apt install php-zip</code>, then restart PHP). Check with <code>php -m | grep zip</code>.
          </li>
          <li>
            <b>Run the queue worker.</b> Small files (about 200 products) are handled while you wait; bigger ones are processed in the background and stay "waiting" until a worker runs. Example for Supervisor (<code>/etc/supervisor/conf.d/remart-worker.conf</code>):
            <pre class="mb-2">[program:remart-worker]
command=php /path/to/admin-panel/artisan queue:work --sleep=3 --tries=1 --timeout=900
autostart=true
autorestart=true
numprocs=1
stopwaitsecs=900</pre>
            Then <code>sudo supervisorctl reread &amp;&amp; sudo supervisorctl update</code>. Set <code>QUEUE_CONNECTION=database</code> in <code>.env</code> (or redis), and keep <code>retry_after</code> in <code>config/queue.php</code> above 900. After every deploy run <code>php artisan queue:restart</code>.
          </li>
          <li>
            <b>Run the scheduler</b> so finished uploads, ZIPs and reports older than 30 days are removed. One cron line:
            <pre class="mb-2">* * * * * cd /path/to/admin-panel &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</pre>
          </li>
          <li>
            <b>Storage must be writable</b> by the web and worker user (uploads, ZIPs and pictures live in <code>storage/app</code>), and the disk needs room for the ZIP while it is processed.
          </li>
          <li>
            <b>Outbound internet</b> is needed for picture links: the server must be able to reach the websites the links point to (DNS and ports 80/443 open).
          </li>
        </ol>
      </div>
    </details>
  </div>
</template>
