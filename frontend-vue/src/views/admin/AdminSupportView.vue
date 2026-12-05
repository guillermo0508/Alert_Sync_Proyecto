<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import api from '@/services/api'
import SupportChatThread from '@/components/SupportChatThread.vue'
import { useLiveChat } from '@/composables/useLiveChat'

const conversations = ref([])
const loadingList = ref(true)
const listError = ref('')
const search = ref('')
const statusFilter = ref('open') // 'open' | 'closed' | 'all'

const STATE_LABELS = {
  open: { text: 'Abierto', cls: 'state-open' },
  resolved: { text: '✅ Resuelto', cls: 'state-resolved' },
  unresolved: { text: '❌ No resuelto', cls: 'state-unresolved' },
}

// Finalizar chat
const showCloseModal = ref(false)
const closing = ref(false)

const selectedId = ref(null)
const selectedUser = ref(null)

let listTimer = null

const counts = computed(() => ({
  open: conversations.value.filter((c) => c.state === 'open').length,
  closed: conversations.value.filter((c) => c.state !== 'open').length,
  all: conversations.value.length,
}))

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  return conversations.value
    .filter((c) => statusFilter.value === 'all'
      || (statusFilter.value === 'open' ? c.state === 'open' : c.state !== 'open'))
    .filter((c) => !q || c.user.name.toLowerCase().includes(q) || c.user.email.toLowerCase().includes(q))
})

const totalUnread = computed(() => conversations.value.reduce((n, c) => n + c.unread, 0))

async function loadConversations(silent = false) {
  if (!silent) loadingList.value = true
  try {
    const { data } = await api.get('/admin/support/conversations')
    // La conversación abierta se lee en vivo: no se marca como pendiente.
    conversations.value = data.conversations.map((c) =>
      c.user.id === selectedId.value ? { ...c, unread: 0 } : c)
    if (!silent) listError.value = ''
  } catch (e) {
    if (!silent) listError.value = e.response?.data?.message || 'No se pudieron cargar las conversaciones.'
  } finally {
    loadingList.value = false
  }
}

// Tiempo real: el chat abierto consulta solo mensajes nuevos cada segundo.
const chat = useLiveChat(
  () => (selectedId.value ? `/admin/support/conversations/${selectedId.value}` : null),
  () => (selectedId.value ? `/admin/support/conversations/${selectedId.value}` : null),
  'admin',
  { onNewMessages: () => loadConversations(true) },
)
const { messages, readUpTo, ticket, loading: loadingChat } = chat
const chatState = computed(() => ticket.value?.state || 'open')

async function closeChat(resolved) {
  closing.value = true
  try {
    const { data } = await api.post(`/admin/support/conversations/${selectedId.value}/close`, { resolved })
    chat.applyResult(data)
    showCloseModal.value = false
    loadConversations(true)
  } catch (e) {
    listError.value = e.response?.data?.message || 'No se pudo finalizar el chat.'
    showCloseModal.value = false
  } finally {
    closing.value = false
  }
}
const error = computed(() => listError.value || chat.error.value)

function openConversation(conv) {
  selectedId.value = conv.user.id
  selectedUser.value = conv.user
  conv.unread = 0
  chat.reset()
}

async function send(body, clear) {
  await chat.send(body, clear)
  loadConversations(true)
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
  // La lista de conversaciones (mensajes de otros clientes) se revisa cada 2 segundos.
  listTimer = setInterval(() => { if (!document.hidden) loadConversations(true) }, 2000)
})
onUnmounted(() => clearInterval(listTimer))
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
            <div class="status-tabs">
              <button type="button" :class="{ active: statusFilter === 'open' }" @click="statusFilter = 'open'">Abiertos ({{ counts.open }})</button>
              <button type="button" :class="{ active: statusFilter === 'closed' }" @click="statusFilter = 'closed'">Finalizados ({{ counts.closed }})</button>
              <button type="button" :class="{ active: statusFilter === 'all' }" @click="statusFilter = 'all'">Todos</button>
            </div>
          </div>
          <div v-if="loadingList" class="text-secondary inbox-empty">Cargando...</div>
          <div v-else-if="!filtered.length" class="text-muted inbox-empty">
            {{ !conversations.length ? 'Todavía ningún cliente ha escrito a soporte.'
              : (statusFilter === 'open' && !search ? 'No hay chats abiertos. 🎉' : 'Sin resultados.') }}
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
                <span v-else-if="c.state !== 'open'" class="state-badge" :class="STATE_LABELS[c.state].cls">{{ STATE_LABELS[c.state].text }}</span>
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
              <div class="chat-actions">
                <span class="state-badge" :class="STATE_LABELS[chatState].cls">{{ STATE_LABELS[chatState].text }}</span>
                <button v-if="chatState === 'open' && messages.length" type="button" class="btn btn-secondary btn-sm"
                  @click="showCloseModal = true">🏁 Finalizar chat</button>
              </div>
            </div>
            <div v-if="chatState !== 'open'" class="closed-banner" :class="STATE_LABELS[chatState].cls">
              Chat finalizado por {{ ticket?.closed_by || 'un administrador' }} · {{ STATE_LABELS[chatState].text }}.
              Si respondes o el cliente vuelve a escribir, se abre un chat nuevo.
            </div>
            <div v-if="loadingChat && !messages.length" class="text-secondary" style="padding: var(--space-6)">Cargando conversación...</div>
            <SupportChatThread
              v-else
              :messages="messages"
              mine="admin"
              :read-up-to="readUpTo"
              placeholder="Escribe tu respuesta... (Enter para enviar)"
              @send="send"
            />
          </template>
        </section>
      </div>

      <!-- Finalizar chat: ¿se resolvió? -->
      <div v-if="showCloseModal" class="modal-backdrop" @click.self="showCloseModal = false">
        <div class="modal-box">
          <h2>🏁 Finalizar chat</h2>
          <p class="modal-text">¿Se resolvió el problema de <strong>{{ selectedUser?.name }}</strong>?</p>
          <div class="modal-actions">
            <button type="button" class="btn btn-primary" :disabled="closing" @click="closeChat(true)">✅ Sí, resuelto</button>
            <button type="button" class="btn btn-danger-soft" :disabled="closing" @click="closeChat(false)">❌ No se resolvió</button>
          </div>
          <button type="button" class="link-cancel" :disabled="closing" @click="showCloseModal = false">Cancelar</button>
        </div>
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
.chat-actions { margin-left: auto; display: flex; align-items: center; gap: var(--space-3); }
.status-tabs { display: flex; gap: 4px; margin-top: var(--space-2); }
.status-tabs button {
  flex: 1; padding: 4px 6px; font-size: 0.72rem; font-weight: 600; border-radius: 999px; cursor: pointer;
  background: transparent; border: 1px solid var(--glass-border); color: var(--text-secondary);
}
.status-tabs button.active { background: rgba(159,211,45,0.15); border-color: rgba(159,211,45,0.45); color: var(--brand-lime); }
.state-badge { font-size: 0.68rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; flex-shrink: 0; white-space: nowrap; }
.state-open { background: rgba(56,151,170,0.18); color: var(--brand-teal-light); }
.state-resolved { background: rgba(159,211,45,0.15); color: var(--brand-lime); }
.state-unresolved { background: rgba(255,59,59,0.14); color: #ff7b7b; }
.closed-banner { padding: var(--space-3) var(--space-5); font-size: 0.82rem; border-bottom: 1px solid var(--glass-border); border-radius: 0; }
.modal-backdrop {
  position: fixed; inset: 0; background: rgba(10,15,30,0.7); backdrop-filter: blur(8px);
  display: flex; align-items: center; justify-content: center; z-index: 100; padding: var(--space-6);
}
.modal-box {
  background: var(--bg-surface); border: 1px solid var(--glass-border); border-radius: var(--radius-xl);
  padding: var(--space-8); max-width: 420px; width: 100%; text-align: center; box-shadow: var(--shadow-lg);
}
.modal-box h2 { font-size: 1.25rem; font-weight: 800; margin-bottom: var(--space-3); }
.modal-text { color: var(--text-secondary); margin-bottom: var(--space-6); }
.modal-actions { display: flex; gap: var(--space-3); justify-content: center; flex-wrap: wrap; }
.btn-danger-soft { background: rgba(255,59,59,0.14); color: #ff7b7b; border: 1px solid rgba(255,59,59,0.4); }
.link-cancel { margin-top: var(--space-4); background: none; border: none; color: var(--text-muted); cursor: pointer; font-size: 0.85rem; }
.back-btn { display: none; background: none; border: none; color: var(--text-primary); font-size: 1.3rem; cursor: pointer; }

@media (max-width: 800px) {
  .inbox { grid-template-columns: 1fr; }
  .inbox.has-selection .inbox-list { display: none; }
  .inbox:not(.has-selection) .inbox-chat { display: none; }
  .back-btn { display: block; }
}
</style>
