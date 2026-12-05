<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '@/services/api'
import SupportChatThread from '@/components/SupportChatThread.vue'
import { useLiveChat } from '@/composables/useLiveChat'

const SUPPORT_EMAIL = 'alertsync26@gmail.com'
const SUPPORT_PHONE = '3322895974'

// Tiempo real: los mensajes nuevos aparecen en cuanto llegan (consulta cada segundo).
const { messages, readUpTo, ticket, loading, error, fetchMessages, reset, send } = useLiveChat(
  () => '/support/messages',
  () => '/support/messages',
  'user',
)

// Un chat finalizado por soporte ya no acepta mensajes: para otra duda se inicia uno nuevo.
const isClosed = computed(() => !!ticket.value && ticket.value.state !== 'open')
const startingNew = ref(false)

async function startNewChat() {
  startingNew.value = true
  try {
    await api.post('/support/new-chat')
    error.value = ''
    reset()
  } catch (e) {
    error.value = e.response?.data?.message || 'No se pudo iniciar un chat nuevo.'
  } finally {
    startingNew.value = false
  }
}

onMounted(() => fetchMessages({ initial: true }))
</script>

<template>
  <div class="support-page">
    <div class="topbar">
      <div class="topbar-title">
        <h1>Soporte</h1>
        <p>Escríbenos y un administrador de AlertSync te responderá aquí mismo</p>
      </div>
    </div>

    <div class="page-content">
      <div class="contact-cards">
        <a :href="`mailto:${SUPPORT_EMAIL}`" class="contact-card">
          <span class="contact-icon">✉️</span>
          <span><small>Correo</small>{{ SUPPORT_EMAIL }}</span>
        </a>
        <a :href="`tel:+52${SUPPORT_PHONE}`" class="contact-card">
          <span class="contact-icon">📞</span>
          <span><small>Teléfono</small>33 2289 5974</span>
        </a>
        <div class="contact-card">
          <span class="contact-icon">🕒</span>
          <span><small>Horario</small>24 horas, los 365 días</span>
        </div>
      </div>

      <div v-if="error" class="toast-banner">{{ error }}</div>

      <div class="chat-card">
        <div class="chat-header">
          <span class="dot dot-pulse"></span>
          <strong>Chat con soporte</strong>
          <span class="text-muted text-sm">En tiempo real</span>
        </div>
        <div v-if="loading && !messages.length" class="text-secondary" style="padding: var(--space-6)">Cargando conversación...</div>
        <SupportChatThread
          v-else
          :messages="messages"
          mine="user"
          :read-up-to="readUpTo"
          :locked="isClosed"
          placeholder="Cuéntanos en qué te podemos ayudar... (Enter para enviar)"
          empty-text="👋 ¿Tienes alguna duda o problema? Escríbenos y te responderemos lo antes posible."
          @send="send"
        >
          <template #after-messages>
            <div v-if="isClosed" class="closed-note" :class="ticket.state">
              <strong>{{ ticket.state === 'resolved' ? '✅ Chat finalizado: problema resuelto' : '❌ Chat finalizado: problema no resuelto' }}</strong>
              <span>Este chat ya está cerrado. Si tienes otra duda, inicia un chat nuevo.</span>
            </div>
          </template>
          <template #locked>
            <span class="text-muted locked-text">Este chat fue finalizado por soporte y ya no acepta mensajes.</span>
            <button type="button" class="btn btn-primary" :disabled="startingNew" @click="startNewChat">
              {{ startingNew ? 'Abriendo...' : '💬 Iniciar un chat nuevo' }}
            </button>
          </template>
        </SupportChatThread>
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
.page-content { padding: var(--space-8); max-width: 900px; }
.toast-banner {
  margin-bottom: var(--space-4); padding: var(--space-4);
  background: rgba(255,59,59,0.1); border: 1px solid rgba(255,59,59,0.2);
  border-radius: var(--radius-md);
}
.contact-cards {
  display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: var(--space-3); margin-bottom: var(--space-6);
}
.contact-card {
  display: flex; align-items: center; gap: var(--space-3);
  padding: var(--space-4); border-radius: var(--radius-lg);
  background: var(--glass-bg); border: 1px solid var(--glass-border);
  color: var(--text-primary); text-decoration: none; font-weight: 600; font-size: 0.9rem;
}
a.contact-card:hover { border-color: rgba(159,211,45,0.45); }
.contact-card small { display: block; font-size: 0.72rem; color: var(--text-muted); font-weight: 500; }
.contact-icon { font-size: 1.4rem; }
.chat-card {
  display: flex; flex-direction: column; height: min(620px, calc(100vh - 300px)); min-height: 380px;
  background: var(--glass-bg); border: 1px solid var(--glass-border); border-radius: var(--radius-xl);
  overflow: hidden;
}
.chat-header {
  display: flex; align-items: center; gap: var(--space-3);
  padding: var(--space-4) var(--space-5); border-bottom: 1px solid var(--glass-border);
}
.closed-note {
  display: flex; flex-direction: column; gap: 4px; text-align: center; font-size: 0.85rem;
  margin: var(--space-2) auto 0; padding: var(--space-3) var(--space-5); border-radius: var(--radius-lg);
  background: rgba(159,211,45,0.1); border: 1px solid rgba(159,211,45,0.3); max-width: 460px;
}
.closed-note.unresolved { background: rgba(255,59,59,0.08); border-color: rgba(255,59,59,0.3); }
.closed-note span { color: var(--text-secondary); }
.locked-text { font-size: 0.82rem; }
.chat-header .text-sm { margin-left: auto; font-size: 0.75rem; }
</style>
