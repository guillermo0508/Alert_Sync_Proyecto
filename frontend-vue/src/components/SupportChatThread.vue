<script setup>
import { ref, watch, nextTick, onMounted } from 'vue'

// Hilo de chat compartido por la sección "Soporte" del cliente y la bandeja del administrador.
const props = defineProps({
  messages: { type: Array, default: () => [] },
  mine: { type: String, required: true }, // 'user' | 'admin'
  sending: { type: Boolean, default: false },
  readUpTo: { type: Number, default: 0 },
  // Chat finalizado: se oculta la caja de texto y se muestra el contenido del slot "locked".
  locked: { type: Boolean, default: false },
  placeholder: { type: String, default: 'Escribe tu mensaje...' },
  emptyText: { type: String, default: 'Aún no hay mensajes.' },
})
const emit = defineEmits(['send'])

const draft = ref('')
const listRef = ref(null)

function scrollToBottom() {
  nextTick(() => {
    if (listRef.value) listRef.value.scrollTop = listRef.value.scrollHeight
  })
}

onMounted(scrollToBottom)
watch(() => props.messages.length, scrollToBottom)

function submit() {
  const body = draft.value.trim()
  if (!body) return
  emit('send', body, () => { draft.value = '' })
}

function onKeydown(e) {
  if (e.key === 'Enter' && !e.shiftKey) {
    e.preventDefault()
    submit()
  }
}

function isRead(m) {
  return m.read || (props.readUpTo > 0 && Number(m.id) <= props.readUpTo)
}

function formatTime(iso) {
  if (!iso) return ''
  const date = new Date(iso)
  const today = new Date()
  const sameDay = date.toDateString() === today.toDateString()
  return sameDay
    ? date.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' })
    : date.toLocaleString('es-MX', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
}
</script>

<template>
  <div class="chat">
    <div ref="listRef" class="chat-list" role="log" aria-live="polite">
      <div v-if="!messages.length" class="chat-empty">{{ emptyText }}</div>
      <template v-for="m in messages" :key="m.id">
      <div v-if="m.sender === 'system'" class="system-row">
        <span class="system-pill">{{ m.body }} · {{ formatTime(m.created_at) }}</span>
      </div>
      <div
        v-else
        class="bubble-row" :class="{ mine: m.sender === mine }"
      >
        <div class="bubble" :class="{ 'is-pending': m.pending, 'is-failed': m.failed }">
          <div v-if="m.sender === 'admin' && mine === 'user'" class="bubble-author">🛠️ {{ m.admin_name || 'Soporte AlertSync' }}</div>
          <div v-else-if="m.sender === 'admin' && mine === 'admin'" class="bubble-author">{{ m.admin_name }}</div>
          <div class="bubble-body">{{ m.body }}</div>
          <div class="bubble-meta">
            <template v-if="m.failed">⚠️ No se envió</template>
            <template v-else-if="m.pending">Enviando…</template>
            <template v-else>
              {{ formatTime(m.created_at) }}
              <span v-if="m.sender === mine">{{ isRead(m) ? ' · ✓✓ Visto' : ' · ✓' }}</span>
            </template>
          </div>
        </div>
      </div>
      </template>
      <slot name="after-messages" />
    </div>

    <div v-if="locked" class="chat-input chat-locked"><slot name="locked" /></div>
    <form v-else class="chat-input" @submit.prevent="submit">
      <textarea
        v-model="draft" class="form-input" rows="2" maxlength="2000"
        :placeholder="placeholder" @keydown="onKeydown"
      ></textarea>
      <button type="submit" class="btn btn-primary" :disabled="!draft.trim()">Enviar</button>
    </form>
  </div>
</template>

<style scoped>
.chat { display: flex; flex-direction: column; height: 100%; min-height: 0; }
.chat-list {
  flex: 1; min-height: 0; overflow-y: auto; padding: var(--space-5);
  display: flex; flex-direction: column; gap: var(--space-3);
}
.chat-empty { margin: auto; color: var(--text-muted); font-size: 0.9rem; text-align: center; }
.bubble-row { display: flex; }
.bubble-row.mine { justify-content: flex-end; }
.bubble {
  max-width: min(75%, 520px); padding: var(--space-3) var(--space-4);
  border-radius: 16px 16px 16px 4px;
  background: var(--glass-bg); border: 1px solid var(--glass-border);
}
.bubble-row.mine .bubble {
  border-radius: 16px 16px 4px 16px;
  background: rgba(159,211,45,0.16); border-color: rgba(159,211,45,0.35);
}
.bubble-author { font-size: 0.72rem; font-weight: 700; color: var(--brand-teal-light); margin-bottom: 2px; }
.bubble-body { white-space: pre-wrap; word-break: break-word; font-size: 0.92rem; line-height: 1.5; }
.bubble.is-pending { opacity: 0.7; }
.bubble.is-failed { border-color: rgba(255,59,59,0.5); }
.bubble-meta { font-size: 0.7rem; color: var(--text-muted); margin-top: 4px; text-align: right; }
.system-row { display: flex; justify-content: center; margin: var(--space-2) 0; }
.system-pill {
  font-size: 0.75rem; font-weight: 600; color: var(--text-secondary); text-align: center;
  padding: 4px 14px; border-radius: 999px; background: var(--glass-bg); border: 1px solid var(--glass-border);
}
.chat-input {
  display: flex; gap: var(--space-3); align-items: flex-end;
  padding: var(--space-4); border-top: 1px solid var(--glass-border);
}
.chat-locked { flex-direction: column; align-items: center; gap: var(--space-2); text-align: center; }
.chat-input textarea { flex: 1; resize: none; }
</style>
