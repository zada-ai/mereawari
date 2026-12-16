<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import axios from 'axios';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    app_for: String,
    session: { type: Object, required: true },
    messages: { type: Array, default: () => [] },
  },
  setup(props) {
    const preview = (message) => {
      const payload = message.payload || {};
      if (message.direction === 'outbound') {
        return payload.text?.body
          || payload.interactive?.body?.text
          || payload.template?.name
          || message.type;
      }
      return payload.text?.body
        || payload.interactive?.button_reply?.title
        || payload.interactive?.list_reply?.title
        || payload.button?.text
        || (payload.location ? `📍 ${payload.location.latitude},${payload.location.longitude}` : message.type);
    };

    const rows = ref(props.messages);
    const status = ref(props.session.status);
    const busy = ref(false);
    const replyBody = ref('');
    const replyError = ref('');
    let pollTimer = null;

    const inHandoff = computed(() => status.value === 'human_handoff');

    const refresh = async () => {
      try {
        const { data } = await axios.get(`/whatsapp/admin/conversations/${props.session.id}/messages`);
        rows.value = data.messages;
        status.value = data.status;
      } catch (e) {
        // transient network hiccup — next poll will retry
      }
    };

    const takeover = async () => {
      busy.value = true;
      try {
        const { data } = await axios.post(`/whatsapp/admin/conversations/${props.session.id}/takeover`);
        status.value = data.status;
      } finally {
        busy.value = false;
      }
    };

    const resume = async () => {
      busy.value = true;
      try {
        const { data } = await axios.post(`/whatsapp/admin/conversations/${props.session.id}/resume`);
        status.value = data.status;
      } finally {
        busy.value = false;
      }
    };

    const sendReply = async () => {
      if (!replyBody.value.trim()) {
        return;
      }
      busy.value = true;
      replyError.value = '';
      try {
        await axios.post(`/whatsapp/admin/conversations/${props.session.id}/reply`, {
          body: replyBody.value,
        });
        replyBody.value = '';
        await refresh();
      } catch (e) {
        replyError.value = e.response?.data?.errors?.body?.[0] || e.response?.data?.message || 'Could not send reply.';
      } finally {
        busy.value = false;
      }
    };

    onMounted(() => {
      pollTimer = setInterval(refresh, 5000);
    });

    onBeforeUnmount(() => {
      if (pollTimer) {
        clearInterval(pollTimer);
      }
    });

    return { preview, rows, status, inHandoff, busy, replyBody, replyError, takeover, resume, sendReply };
  },
};
</script>

<template>
  <Layout>
    <Head :title="`Conversation #${session.id}`" />
    <PageHeader :title="`Conversation · ${session.phone}`" pageTitle="WhatsApp" />

    <div class="mb-3 d-flex align-items-center justify-content-between">
      <Link href="/whatsapp/admin/conversations" class="btn btn-soft-secondary btn-sm">Back</Link>
      <div class="d-flex align-items-center gap-2">
        <span class="badge" :class="inHandoff ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success'">
          {{ inHandoff ? 'Human handoff' : status }}
        </span>
        <button v-if="!inHandoff" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="takeover">
          Take over
        </button>
        <button v-else class="btn btn-outline-secondary btn-sm" :disabled="busy" @click="resume">
          Resume bot
        </button>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <div v-for="msg in rows" :key="msg.id"
          class="d-flex mb-3"
          :class="msg.direction === 'outbound' ? 'justify-content-end' : 'justify-content-start'">
          <div class="p-3 rounded-3"
            :class="msg.direction === 'outbound' ? 'bg-primary-subtle' : 'bg-light'"
            style="max-width: 70%">
            <div class="small text-muted mb-1">
              {{ msg.direction }} · {{ msg.type }} · {{ msg.status }}
              <span v-if="msg.direction === 'outbound'" class="badge ms-1" :class="msg.is_agent ? 'bg-warning-subtle text-warning' : 'bg-info-subtle text-info'">
                {{ msg.is_agent ? 'Agent' : 'Bot' }}
              </span>
              <span v-if="msg.wamid"> · {{ msg.wamid }}</span>
            </div>
            <div>{{ preview(msg) }}</div>
            <div v-if="msg.error" class="text-danger small mt-1">{{ msg.error }}</div>
            <div class="small text-muted mt-1">{{ msg.created_at }}</div>
          </div>
        </div>
        <p v-if="!rows.length" class="text-muted text-center mb-0">No messages in this session</p>
      </div>

      <div v-if="inHandoff" class="card-footer">
        <div class="d-flex gap-2">
          <input
            v-model="replyBody"
            type="text"
            class="form-control"
            placeholder="Reply as agent..."
            :disabled="busy"
            @keyup.enter="sendReply"
          />
          <button class="btn btn-primary" :disabled="busy || !replyBody.trim()" @click="sendReply">Send</button>
        </div>
        <div v-if="replyError" class="text-danger small mt-1">{{ replyError }}</div>
      </div>
    </div>
  </Layout>
</template>
