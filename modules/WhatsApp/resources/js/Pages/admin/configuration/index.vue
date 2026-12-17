<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head },
  props: {
    app_for: String,
    addon_enabled: { type: Boolean, default: false },
    webhook_url: { type: String, default: '' },
    pingzaar_webhook_url: { type: String, default: '' },
    account: { type: Object, required: true },
  },
  setup(props) {
    const saving = ref(false);
    const successMessage = ref('');
    const alertMessage = ref('');
    const webhookUrl = ref(props.webhook_url);
    const pingzaarWebhookUrl = ref(props.pingzaar_webhook_url);
    const accountState = ref({ ...props.account });
    const showWhatsAppHints = ref(false);

    const form = ref({
      addon_enabled: !!props.addon_enabled,
      provider: props.account.provider || 'meta',
      name: props.account.name || 'Default',
      business_account_id: props.account.business_account_id || '',
      phone_number_id: props.account.phone_number_id || '',
      display_phone_number: props.account.display_phone_number || '',
      access_token: '',
      app_secret: '',
      verify_token: '',
      mode: props.account.mode || 'test',
      is_active: !!props.account.is_active,
      pingzaar_account: props.account.pingzaar_account || '',
      pingzaar_base_url: props.account.pingzaar_base_url || 'https://wa.pingzaar.com/api/send/whatsapp',
      pingzaar_secret: '',
      pingzaar_webhook_secret: '',
    });

    const copyWebhook = async () => {
      try {
        await navigator.clipboard.writeText(webhookUrl.value);
        Swal.fire('Copied', 'Meta Webhook URL copied to clipboard', 'success');
      } catch (e) {
        Swal.fire('Error', 'Unable to copy', 'error');
      }
    };

    const copyPingzaarWebhook = async () => {
      try {
        await navigator.clipboard.writeText(pingzaarWebhookUrl.value);
        Swal.fire('Copied', 'Pingzaar Webhook URL copied to clipboard', 'success');
      } catch (e) {
        Swal.fire('Error', 'Unable to copy', 'error');
      }
    };

    const save = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      saving.value = true;
      successMessage.value = '';
      alertMessage.value = '';
      try {
        const { data } = await axios.post('/whatsapp/admin/configuration', form.value);
        successMessage.value = data.successMessage || 'Saved';
        if (data.account) accountState.value = data.account;
        if (data.webhook_url) webhookUrl.value = data.webhook_url;
        if (data.pingzaar_webhook_url) pingzaarWebhookUrl.value = data.pingzaar_webhook_url;
        form.value.access_token = '';
        form.value.app_secret = '';
        form.value.verify_token = '';
        form.value.pingzaar_secret = '';
        form.value.pingzaar_webhook_secret = '';
      } catch (error) {
        alertMessage.value = error.response?.data?.alertMessage
          || error.response?.data?.message
          || 'Failed to save configuration';
      } finally {
        saving.value = false;
      }
    };

    return {
      form,
      saving,
      successMessage,
      alertMessage,
      webhookUrl,
      pingzaarWebhookUrl,
      accountState,
      showWhatsAppHints,
      copyWebhook,
      copyPingzaarWebhook,
      save,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="WhatsApp Configuration" />
    <PageHeader title="Configuration" pageTitle="WhatsApp" />

    <div v-if="successMessage" class="alert alert-success alert-dismissible fade show" role="alert">
      {{ successMessage }}
      <button type="button" class="btn-close" @click="successMessage = ''"></button>
    </div>
    <div v-if="alertMessage" class="alert alert-danger alert-dismissible fade show" role="alert">
      {{ alertMessage }}
      <button type="button" class="btn-close" @click="alertMessage = ''"></button>
    </div>

    <div class="row">
      <div class="col-lg-8">
        <div class="card">
          <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">{{ $t('whatsapp_configuration') || 'WhatsApp Configuration' }}</h5>
            <button type="button" class="btn btn-sm btn-soft-info" @click="showWhatsAppHints = !showWhatsAppHints">
              {{ showWhatsAppHints ? 'Hide hints' : 'Show how to get Meta keys' }}
            </button>
          </div>
          <div class="card-body">
            <div v-if="showWhatsAppHints" class="alert alert-info border-info mb-4 key-hint-box">
              <h5 class="alert-heading fs-15">How to get WhatsApp Cloud API credentials from Meta</h5>
              <p class="mb-2">
                Open the
                <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">Meta for Developers → Apps</a>
                dashboard. You need a Meta Business account and a WhatsApp Business Account (WABA) linked to a phone number.
              </p>

              <ol class="mb-3 ps-3">
                <li>
                  <strong>Create or select an app</strong> → type <strong>Business</strong> → add the
                  <strong>WhatsApp</strong> product (WhatsApp → Get started).
                </li>
                <li>
                  <strong>Link a phone number</strong> under WhatsApp → <strong>API Setup</strong>:
                  use Meta’s test number for sandbox, or add your own number and complete OTP verification for production.
                </li>
                <li>
                  <strong>Generate a permanent access token</strong> — see <em>Test vs production tokens</em> below.
                  For live servers you must use a <strong>system user token</strong>; the temporary token on API Setup expires in ~24 hours.
                </li>
                <li>
                  <strong>Configure the webhook</strong> in Developer Console → WhatsApp → <strong>Configuration</strong>:
                  paste the Webhook URL from this page, enter your custom Verify Token (any secret string you choose), subscribe to the <code>messages</code> field, then click Verify and save.
                </li>
              </ol>

              <div class="row g-3">
                <div class="col-md-6">
                  <div class="p-3 bg-white border rounded h-100">
                    <h6 class="fw-semibold">IDs &amp; phone (WhatsApp → API Setup)</h6>
                    <ul class="small mb-0">
                      <li><strong>Business Account ID</strong> — WhatsApp Business Account ID (WABA). Also under Business Settings → Accounts → WhatsApp accounts.</li>
                      <li><strong>Phone Number ID</strong> — Graph API ID for the sending number (not the display phone). Copy from API Setup next to your number.</li>
                      <li><strong>Display Phone Number</strong> — Human-readable number in E.164 format (e.g. <code>+919876543210</code>). Used for admin reference only.</li>
                    </ul>
                  </div>
                </div>
                <div class="col-md-6">
                  <div class="p-3 bg-white border rounded h-100">
                    <h6 class="fw-semibold">Secrets (App settings &amp; webhook)</h6>
                    <ul class="small mb-0">
                      <li><strong>Permanent Access Token</strong> — System user token from step 3. Required for sending messages via Graph API. Stored encrypted; leave blank after first save to keep existing.</li>
                      <li><strong>App Secret</strong> — Developer Console → App → <strong>Settings → Basic</strong> → App Secret (Show). Used to validate <code>X-Hub-Signature-256</code> on inbound webhooks.</li>
                      <li><strong>Verify Token</strong> — Any custom string you invent. Must match exactly what you enter in Meta webhook Configuration when verifying the callback URL.</li>
                    </ul>
                  </div>
                </div>
              </div>

              <div class="mt-3 p-3 border rounded bg-white">
                <h6 class="fw-semibold">Test vs production — which token to use?</h6>
                <div class="row g-3 mt-1">
                  <div class="col-md-6">
                    <div class="p-3 border rounded h-100 border-warning bg-light">
                      <p class="small fw-semibold mb-2 text-warning-emphasis">Sandbox / quick test only</p>
                      <ul class="small mb-2">
                        <li>Use Meta’s <strong>test phone number</strong> from WhatsApp → API Setup.</li>
                        <li>Copy the <strong>temporary access token</strong> shown on that same page.</li>
                        <li>Set <strong>Mode → Test</strong> on this form.</li>
                        <li>Only message the test numbers Meta lists under API Setup.</li>
                      </ul>
                      <p class="small mb-0 text-danger">
                        <strong>Token expires in ~24 hours.</strong> Outbound replies will stop with Graph auth errors until you paste a new temporary token or switch to a system user token.
                      </p>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="p-3 border rounded h-100 border-success bg-light">
                      <p class="small fw-semibold mb-2 text-success-emphasis">Production (recommended for live servers)</p>
                      <ul class="small mb-2">
                        <li>Complete Meta <strong>Business Verification</strong> and add your own verified WhatsApp number.</li>
                        <li>Switch the Meta app to <strong>Live</strong> mode (Developer Console → App mode toggle).</li>
                        <li>Create a <strong>system user permanent token</strong> (steps below) — it does not expire like the API Setup token.</li>
                        <li>Set <strong>Mode → Production</strong> on this form.</li>
                      </ul>
                      <p class="small mb-0 text-muted">
                        Paste the system user token once; it is stored encrypted. Leave the field blank on later saves to keep the existing token.
                      </p>
                    </div>
                  </div>
                </div>

                <p class="small fw-semibold mt-3 mb-1">Create a permanent system user token (production)</p>
                <ol class="small mb-0 ps-3">
                  <li>
                    <a href="https://business.facebook.com/settings/system-users" target="_blank" rel="noopener">Meta Business Settings → Users → System users</a>
                    → Add → create a system user (Admin role).
                  </li>
                  <li>
                    Assign assets: select your app + WhatsApp Business Account → grant
                    <code>whatsapp_business_messaging</code> and <code>whatsapp_business_management</code>.
                  </li>
                  <li>
                    System user → <strong>Generate token</strong> → pick your app → select the same WhatsApp permissions → copy immediately (shown only once).
                  </li>
                  <li>Paste into <strong>Permanent Access Token</strong> below and save. If the token ever stops working, generate a new one and update here.</li>
                </ol>
              </div>

              <div class="mt-3 p-3 border rounded bg-white">
                <h6 class="fw-semibold">Server queue worker (Supervisor)</h6>
                <p class="small mb-2">
                  WhatsApp inbound webhooks queue outbound replies. On a production server, run the queue through
                  <strong>Supervisor</strong> — do not rely on a manual <code>php artisan queue:work</code> terminal session.
                </p>

                <p class="small fw-semibold mb-1">1) Environment</p>
                <ul class="small mb-2">
                  <li>Set <code>QUEUE_CONNECTION=database</code> (or <code>redis</code>) in <code>.env</code> — not <code>sync</code>.</li>
                  <li>Run migrations so the <code>jobs</code> table exists.</li>
                </ul>

                <p class="small fw-semibold mb-1">2) First-time Supervisor setup</p>
                <ol class="small mb-2 ps-3">
                  <li>Install: <code>sudo apt-get install supervisor</code></li>
                  <li>Create <code>/etc/supervisor/conf.d/laravel-worker.conf</code> with your project path:
                    <pre class="small bg-light border rounded p-2 mb-0 mt-1">[program:laravel-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/html/your-project/artisan queue:work --sleep=3 --tries=3
autostart=true
autorestart=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/html/your-project/storage/logs/worker.log</pre>
                  </li>
                  <li>Load config:
                    <code>sudo supervisorctl reread</code> →
                    <code>sudo supervisorctl update</code> →
                    <code>sudo supervisorctl start laravel-worker:*</code>
                  </li>
                </ol>

                <p class="small fw-semibold mb-1">3) After saving WhatsApp configuration (or any queue-related change)</p>
                <p class="small mb-1">Restart workers so they pick up new credentials and code:</p>
                <pre class="small bg-light border rounded p-2 mb-2">sudo supervisorctl stop laravel-worker:*
php artisan optimize:clear
sudo supervisorctl start laravel-worker:*</pre>
                <p class="small mb-0 text-muted">
                  Shortcut: <code>sudo supervisorctl restart laravel-worker:*</code> (still run <code>php artisan optimize:clear</code> if config/cache changed).
                  Check status: <code>sudo supervisorctl status laravel-worker:*</code>.
                  Local development only: run <code>php artisan queue:work</code> in a separate terminal.
                </p>
              </div>

              <div class="mt-3 p-3 border rounded bg-light">
                <p class="mb-1 fw-semibold small">Minimum checklist before going live</p>
                <div class="row small">
                  <div class="col-md-6">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" checked disabled>
                      <label class="form-check-label">WhatsApp product added to Meta app</label>
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" checked disabled>
                      <label class="form-check-label">Phone number verified (production) or test number active</label>
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" checked disabled>
                      <label class="form-check-label">System user token with <code>whatsapp_business_messaging</code></label>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" checked disabled>
                      <label class="form-check-label">Webhook URL verified in Meta (GET challenge)</label>
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" checked disabled>
                      <label class="form-check-label">Subscribed to <code>messages</code> webhook field</label>
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" checked disabled>
                      <label class="form-check-label">Supervisor queue worker running (<code>laravel-worker:*</code>)</label>
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" checked disabled>
                      <label class="form-check-label">Mode set correctly (Test = sandbox token, Production = system user token)</label>
                    </div>
                  </div>
                </div>
              </div>

              <p class="mt-3 mb-0 small text-muted">
                Docs:
                <a href="https://developers.facebook.com/docs/whatsapp/cloud-api/get-started" target="_blank" rel="noopener">Cloud API get started</a>
                ·
                <a href="https://developers.facebook.com/docs/whatsapp/cloud-api/guides/set-up-webhooks" target="_blank" rel="noopener">Set up webhooks</a>
                ·
                <a href="https://developers.facebook.com/docs/whatsapp/business-management-api/get-started#system-user-access-tokens" target="_blank" rel="noopener">System user tokens</a>
              </p>
            </div>

            <div class="form-check form-switch mb-3">
              <input class="form-check-input" type="checkbox" id="addon_enabled" v-model="form.addon_enabled">
              <label class="form-check-label" for="addon_enabled">Enable WhatsApp Addon</label>
            </div>

            <div class="form-check form-switch mb-4">
              <input class="form-check-input" type="checkbox" id="is_active" v-model="form.is_active">
              <label class="form-check-label" for="is_active">Account Active (process webhooks / send)</label>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold">WhatsApp API Provider</label>
              <select class="form-select" v-model="form.provider">
                <option value="meta">Meta WhatsApp Cloud API (Official)</option>
                <option value="pingzaar">Pingzaar WhatsApp API</option>
                <option value="both">Both (Meta Primary + Pingzaar Fallback)</option>
              </select>
              <div class="form-text">
                Use <strong>Meta</strong> for official Cloud API, <strong>Pingzaar</strong> for Pingzaar WhatsApp Gateway, or <strong>Both</strong> so Meta sends first and Pingzaar acts as automatic fallback.
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label">Account Name</label>
              <input type="text" class="form-control" v-model="form.name">
            </div>

            <div class="mb-3">
              <label class="form-label">Display Phone Number</label>
              <input type="text" class="form-control" v-model="form.display_phone_number" placeholder="+92...">
              <div class="form-text">E.164 format for admin reference (e.g. +923001234567).</div>
            </div>

            <div v-if="form.provider === 'pingzaar' || form.provider === 'both'" class="p-3 mb-4 border rounded bg-light">
              <h6 class="fw-semibold mb-3">Pingzaar WhatsApp API Credentials</h6>

              <div class="mb-3">
                <label class="form-label">Pingzaar Account ID</label>
                <input type="text" class="form-control" v-model="form.pingzaar_account" autocomplete="off"
                  placeholder="Pingzaar WhatsApp Account ID (leave blank to reuse SMS Settings)">
                <div class="form-text">Your Pingzaar linked WhatsApp account ID. If left blank, falls back to <code>pingzaar_wa_account</code> in Third-Party SMS Settings.</div>
              </div>

              <div class="mb-3">
                <label class="form-label">Pingzaar API Secret</label>
                <input type="password" class="form-control" v-model="form.pingzaar_secret" autocomplete="new-password"
                  :placeholder="accountState.pingzaar_secret_set ? (accountState.pingzaar_secret_masked || '•••• set — leave blank to keep') : 'Paste Pingzaar API Secret'">
                <div class="form-text">Leave blank to keep existing secret (or fallback to <code>pingzaar_wa_secret</code> in SMS Settings).</div>
              </div>

              <div class="mb-3">
                <label class="form-label">Pingzaar API Endpoint URL</label>
                <input type="url" class="form-control" v-model="form.pingzaar_base_url" placeholder="https://wa.pingzaar.com/api/send/whatsapp">
              </div>

              <div class="mb-0">
                <label class="form-label">Pingzaar Inbound Webhook Secret (Optional)</label>
                <input type="password" class="form-control" v-model="form.pingzaar_webhook_secret" autocomplete="new-password"
                  :placeholder="accountState.pingzaar_webhook_secret_set ? (accountState.pingzaar_webhook_secret_masked || '•••• set — leave blank to keep') : 'Optional secret for inbound webhook'">
                <div class="form-text">If set, append <code>?secret=YOUR_SECRET</code> to Pingzaar Webhook URL or pass header <code>X-Pingzaar-Secret</code>.</div>
              </div>
            </div>

            <div v-if="form.provider === 'meta' || form.provider === 'both'">
              <h6 class="fw-semibold mb-3">Meta WhatsApp Cloud API Credentials</h6>

              <div class="row">
                <div class="col-md-6 mb-3">
                  <label class="form-label">Business Account ID</label>
                  <input type="text" class="form-control" v-model="form.business_account_id" autocomplete="off">
                  <div class="form-text">WhatsApp Business Account ID (WABA) from API Setup.</div>
                </div>
                <div class="col-md-6 mb-3">
                  <label class="form-label">Phone Number ID</label>
                  <input type="text" class="form-control" v-model="form.phone_number_id" autocomplete="off">
                  <div class="form-text">Graph API phone number ID — not the display number.</div>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label">Mode</label>
                <select class="form-select" v-model="form.mode">
                  <option value="test">Test</option>
                  <option value="production">Production</option>
                </select>
                <div class="form-text">
                  <strong>Test</strong> — Meta sandbox + temporary API Setup token (~24h expiry).
                  <strong>Production</strong> — verified business number + permanent system user token.
                </div>
              </div>

              <hr>

              <div class="mb-3">
                <label class="form-label">Permanent Access Token</label>
                <input type="password" class="form-control" v-model="form.access_token" autocomplete="new-password"
                  :placeholder="accountState.access_token_set ? (accountState.access_token_masked || '•••• set — leave blank to keep') : 'Paste token'">
                <div class="form-text">
                  <strong>Sandbox:</strong> temporary token from API Setup (expires ~24h).
                  <strong>Production:</strong> system user token — does not expire. Stored encrypted; leave blank to keep existing.
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label">App Secret (webhook signature)</label>
                <input type="password" class="form-control" v-model="form.app_secret" autocomplete="new-password"
                  :placeholder="accountState.app_secret_set ? (accountState.app_secret_masked || '•••• set — leave blank to keep') : 'Meta App Secret'">
                <div class="form-text">App → Settings → Basic → App Secret. Validates inbound <code>X-Hub-Signature-256</code>.</div>
              </div>

              <div class="mb-3">
                <label class="form-label">Verify Token</label>
                <input type="password" class="form-control" v-model="form.verify_token" autocomplete="new-password"
                  :placeholder="accountState.verify_token_set ? (accountState.verify_token_masked || '•••• set — leave blank to keep') : 'Custom verify token'">
                <div class="form-text">Custom string you set in Meta webhook Configuration — must match exactly.</div>
              </div>
            </div>

            <button type="button" class="btn btn-primary" :disabled="saving" @click="save">
              <span v-if="saving" class="spinner-border spinner-border-sm me-1"></span>
              Save Configuration
            </button>
          </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card">
          <div class="card-header">
            <h5 class="card-title mb-0">Meta Webhook URL</h5>
          </div>
          <div class="card-body">
            <p class="text-muted small">Paste this URL in Meta Developer Console → WhatsApp → Configuration.</p>
            <div class="input-group">
              <input type="text" class="form-control" :value="webhookUrl" readonly>
              <button class="btn btn-outline-secondary" type="button" @click="copyWebhook">Copy</button>
            </div>
            <ul class="mt-3 small text-muted mb-0">
              <li>GET verifies with your Verify Token</li>
              <li>POST requires valid <code>X-Hub-Signature-256</code></li>
              <li>Outbound replies need a queue worker — on server use Supervisor (<code>supervisorctl restart laravel-worker:*</code>)</li>
            </ul>
          </div>
        </div>

        <div class="card mt-3">
          <div class="card-header">
            <h5 class="card-title mb-0">Pingzaar Webhook URL</h5>
          </div>
          <div class="card-body">
            <p class="text-muted small">Paste this URL in your Pingzaar Dashboard → WhatsApp → Webhooks for inbound ride booking messages.</p>
            <div class="input-group">
              <input type="text" class="form-control" :value="pingzaarWebhookUrl" readonly>
              <button class="btn btn-outline-secondary" type="button" @click="copyPingzaarWebhook">Copy</button>
            </div>
            <ul class="mt-3 small text-muted mb-0">
              <li>Accepts POST JSON/form payloads from Pingzaar</li>
              <li>Optional security: set Inbound Webhook Secret and append <code>?secret=...</code></li>
              <li>Automatically routes into the same WhatsApp Booking Agent</li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>

<style scoped>
.key-hint-box ul {
  padding-left: 1.1rem;
}
.key-hint-box code {
  font-size: 0.85em;
}
.key-hint-box pre {
  white-space: pre-wrap;
  word-break: break-word;
  font-size: 0.8em;
}
</style>
