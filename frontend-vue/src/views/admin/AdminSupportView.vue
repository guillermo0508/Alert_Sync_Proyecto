<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import api from '@/services/api'
import SupportChatThread from '@/components/SupportChatThread.vue'

const conversations = ref([])
const loadingList = ref(true)
const error = ref('')
const search = ref('')

const selectedId = ref(null)
const selectedUser = ref(null)
const messages = ref([])
const loadingChat = ref(false)
const sending = ref(false)

let timer = null

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  if (!q) return conversations.value
  return conversations.value.filter((c) =>
    c.user.name.toLowerCase().includes(q) || c.user.email.toLowerCase().includes(q))
})

const totalUnread = computed(() => conversations.value.reduce((n, c) => n + c.unread, 0))

async function loadConversations(silent = false) {
  if (!silent) loadingList.value = true
  try {
    const { data } = await api.get('/admin/support/conversations')
    conversations.value = data.conversations
    if (!silent) error.value = ''
  } catch (e) {
    if (!silent) error.value = e.response?.data?.message || 'No se pudieron cargar las conversaciones.'
  } finally {
    loadingList.value = false
  }
}

async function loadChat(silent = false) {
  if (!selectedId.value) return
  if (!silent) loadingChat.value = true
  try {
    const { data } = await api.get(`/admin/support/conversations/${selectedId.value}`)
    selectedUser.value = data.user
    messages.value = data.messages
    const conv = conversations.value.find((c) => c.user.id === selectedId.value)
    if (conv) conv.unread = 0
  } catch (e) {
    if (!silent) error.value = e.response?.data?.message || 'No se pudo abrir la conversación.'
  } finally {
    loadingChat.value = false
  }
}

function openConversation(conv) {
  selectedId.value = conv.user.id
  selectedUser.value = conv.user
  messages.value = []
  loadChat()
}

async function send(body, clear) {
  sending.value = true
  error.value = ''
  try {
    const { data } = await api.post(`/admin/support/conversations/${selectedId.value}`, { body })
    messages.value.push(data.message)
    clear()
    loadConversations(true)
  } catch (e) {
    error.value = e.response?.data?.message || 'No se pudo enviar la respuesta.'
  } finally {
    sending.value = false
  }
}

function formatWhen(iso) {
  if (!iso) return ''
  const date = new Date(iso)
  return date.toDateString() === new Date().toDateString()
    ? date.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' })
    : date.toLocaleDateString('es-MX', { day: '2-digit', month: 'short' })
}

function initials(name) {
  return (name || '?').split(' ').slice(0, 2).map((w) => w[0]).join('').toUpperCase()
}

onMounted(() => {
  loadConversations()
  timer = setInterval(() => {
    if (document.hidden) return
    loadConversations(true)
    loadChat(true)
  }, 5000)
})
onUnmounted(() => clearInterval(timer))
</script>

<template>
  <div class="support-admin">
    <div class="topbar">
      <div class="topbar-title">
        <h1>Soporte</h1>
        <p>Chat con los clientes · {{ totalUnread }} mensaje(s) sin leer</p>
      </div>
    </div>

    <div class="page-content">
      <div v-if="error" class="toast-banner">{{ error }}</div>

      <div class="inbox" :class="{ 'has-selection': selectedId }">
        <aside class="inbox-list">
          <div class="inbox-search">
            <input v-model="search" class="form-input" placeholder="Buscar cliente..." />
          </div>
          <div v-if="loadingList" class="text-secondary inbox-empty">Cargando...</div>
          <div v-else-if="!filtered.length" class="text-muted inbox-empty">
            {{ conversations.length ? 'Sin resultados.' : 'Todavía ningún cliente ha escrito a soporte.' }}
          </div>
          <button
            v-for="c in filtered" :key="c.user.id" type="button"
            class="conv" :class="{ active: c.user.id === selectedId, unread: c.unread > 0 }"
            @click="openConversation(c)"
          >
            <span class="avatar">{{ initials(c.user.name) }}</span>
            <span class="conv-main">
              <span class="conv-top">
                <strong>{{ c.user.name }}</strong>
                <small>{{ formatWhen(c.last_at) }}</small>
              </span>
              <span class="conv-bottom">
                <span class="conv-preview">{{ c.last_sender === 'admin' ? 'Tú: ' : '' }}{{ c.last_message }}</span>
                <span v-if="c.unread" class="unread-badge">{{ c.unread }}</span>
              </span>
            </span>
          </button>
        </aside>

        <section class="inbox-chat">
          <div v-if="!selectedId" class="chat-placeholder">
            <div style="font-size: 2.5rem">💬</div>
            <p>Selecciona una conversación para responder.</p>
          </div>
          <template v-else>
            <div class="chat-header">
              <button type="button" class="back-btn" @click="selectedId = null">←</button>
              <span class="avatar">{{ initials(selectedUser?.name) }}</span>
              <div>
                <strong>{{ selectedUser?.name }}</strong>
                <div class="text-muted chat-sub">{{ selectedUser?.email }} · Plan {{ selectedUser?.plan }}</div>
              </div>
            </div>
            <div v-if="loadingChat" class="text-secondary" style="padding: var(--space-6)">Cargando conversación...</div>
            <SupportChatThread
              v-else
              :messages="messages"
              mine="admin"
              :sending="sending"
              placeholder="Escribe tu respuesta... (Enter para enviar)"
              @send="send"
            />
          </template>
        </section>
      </div>
    </div>
  </div>
</template>

<style scoped>
.topbar {
  display: flex; align-items: center; justify-content: space-between;
  padding: var(--space-4) var(--space-8);
  background: var(--surface-nav); border-bottom: 1px solid var(--glass-border);
  position: sticky; top: 0; z-index: 40;
}
.topbar-title h1 { font-size: 1.25rem; font-weight: 700; }
.topbar-title p { font-size: 0.8rem; color: var(--text-muted); }
.page-content { padding: var(--space-8); }
.toast-banner {
  margin-bottom: var(--space-4); padding: var(--space-4);
  background: rgba(255,59,59,0.1); border: 1px solid rgba(255,59,59,0.2);
  border-radius: var(--radius-md);
}
.inbox {
  display: grid; grid-template-columns: 320px 1fr;
  height: calc(100vh - 170px); min-height: 460px;
  background: var(--glass-bg); border: 1px solid var(--glass-border); border-radius: var(--radius-xl);
  overflow: hidden;
}
.inbox-list { border-right: 1px solid var(--glass-border); overflow-y: auto; display: flex; flex-direction: column; }
.inbox-search { padding: var(--space-3); border-bottom: 1px solid var(--glass-border); position: sticky; top: 0; background: var(--surface-nav); }
.inbox-empty { padding: var(--space-6); font-size: 0.88rem; text-align: center; }
.conv {
  display: flex; gap: var(--space-3); align-items: center; text-align: left;
  padding: var(--space-3) var(--space-4); border: none; border-bottom: 1px solid var(--glass-border);
  background: none; color: inherit; cursor: pointer; width: 100%;
}
.conv:hover { background: rgba(255,255,255,0.03); }
.conv.active { background: rgba(159,211,45,0.1); }
.conv-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.conv-top, .conv-bottom { display: flex; justify-content: space-between; align-items: center; gap: var(--space-2); }
.conv-top strong { font-size: 0.9rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.conv-top small { font-size: 0.7rem; color: var(--text-muted); flex-shrink: 0; }
.conv-preview { font-size: 0.8rem; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.conv.unread .conv-preview { color: var(--text-primary); font-weight: 600; }
.unread-badge {
  background: var(--brand-lime); color: var(--brand-navy); font-size: 0.7rem; font-weight: 800;
  padding: 1px 7px; border-radius: 999px; flex-shrink: 0;
}
.avatar {
  width: 38px; height: 38px; border-radius: 50%; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: 0.8rem; font-weight: 800;
  background: linear-gradient(135deg, var(--brand-lime), var(--brand-teal-light)); color: var(--brand-navy);
}
.inbox-chat { display: flex; flex-direction: column; min-height: 0; min-width: 0; }
.chat-placeholder { margin: auto; text-align: center; color: var(--text-muted); }
.chat-header {
  display: flex; align-items: center; gap: var(--space-3);
  padding: var(--space-3) var(--space-5); border-bottom: 1px solid var(--glass-border);
}
.chat-sub { font-size: 0.75rem; }
.back-btn { display: none; background: none; border: none; color: var(--text-primary); font-size: 1.3rem; cursor: pointer; }

@media (max-width: 800px) {
  .inbox { grid-template-columns: 1fr; }
  .inbox.has-selection .inbox-list { display: none; }
  .inbox:not(.has-selection) .inbox-chat { display: none; }
  .back-btn { display: block; }
}
</style>
