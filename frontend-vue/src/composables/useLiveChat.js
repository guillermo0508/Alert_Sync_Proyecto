import { ref, onMounted, onUnmounted } from 'vue'
import api from '@/services/api'

const POLL_MS = 1000

/**
 * Chat en tiempo real: consulta solo los mensajes nuevos cada segundo (?after=<último id>)
 * y muestra al instante lo que uno envía, antes de que responda el servidor.
 *
 * @param {() => string|null} messagesUrl  URL para leer los mensajes (null = sin conversación abierta)
 * @param {() => string|null} sendUrl      URL para enviar
 * @param {string} mine                    'user' | 'admin'
 */
export function useLiveChat(messagesUrl, sendUrl, mine, { onNewMessages } = {}) {
  const messages = ref([])
  const readUpTo = ref(0)
  // Estado del chat: { state: 'open' | 'resolved' | 'unresolved', closed_by, closed_at } o null.
  const ticket = ref(null)
  const loading = ref(false)
  const sending = ref(false)
  const error = ref('')

  let timer = null
  let inFlight = false
  let generation = 0
  let tempSeq = 0

  function lastServerId() {
    for (let i = messages.value.length - 1; i >= 0; i--) {
      if (!messages.value[i].pending) return Number(messages.value[i].id)
    }
    return 0
  }

  function merge(incoming) {
    if (!incoming.length) return
    const known = new Set(messages.value.map((m) => m.id))
    const fresh = incoming.filter((m) => !known.has(m.id))
    if (!fresh.length) return
    // Los mensajes pendientes (aún enviándose) se quedan al final.
    const pending = messages.value.filter((m) => m.pending)
    const confirmed = messages.value.filter((m) => !m.pending)
    messages.value = [...confirmed, ...fresh, ...pending]
    if (fresh.some((m) => m.sender !== mine)) onNewMessages?.()
  }

  async function fetchMessages({ initial = false } = {}) {
    const url = messagesUrl()
    if (!url || inFlight) return
    inFlight = true
    const gen = generation
    if (initial) loading.value = true
    try {
      const after = initial ? 0 : lastServerId()
      const { data } = await api.get(url, { params: after ? { after } : {} })
      if (gen !== generation) return // se cambió de conversación mientras tanto
      if (initial) messages.value = data.messages
      else merge(data.messages)
      readUpTo.value = Number(data.read_up_to || 0)
      ticket.value = data.ticket || null
      error.value = ''
    } catch (e) {
      if (initial) error.value = e.response?.data?.message || 'No se pudo cargar el chat.'
    } finally {
      inFlight = false
      if (gen === generation) loading.value = false
    }
  }

  function reset() {
    generation++
    inFlight = false
    messages.value = []
    readUpTo.value = 0
    ticket.value = null
    fetchMessages({ initial: true })
  }

  async function send(body, clear) {
    const url = sendUrl()
    if (!url) return
    const temp = {
      id: `tmp-${++tempSeq}`,
      sender: mine,
      body,
      pending: true,
      created_at: new Date().toISOString(),
    }
    messages.value = [...messages.value, temp]
    clear()
    sending.value = true
    error.value = ''
    try {
      const { data } = await api.post(url, { body })
      if (data.ticket) ticket.value = data.ticket
      const already = messages.value.some((m) => m.id === data.message.id)
      messages.value = messages.value
        .filter((m) => m.id !== temp.id)
        .concat(already ? [] : [data.message])
      // Mantiene el orden por id por si una consulta trajo mensajes mientras se enviaba.
      messages.value.sort((a, b) => (a.pending ? 1 : 0) - (b.pending ? 1 : 0) || Number(a.id) - Number(b.id))
    } catch (e) {
      if (e.response?.status === 409) {
        // Soporte finalizó el chat: el mensaje no se envía y se muestra el chat como cerrado.
        messages.value = messages.value.filter((m) => m.id !== temp.id)
        if (e.response.data?.ticket) ticket.value = e.response.data.ticket
        error.value = e.response.data?.message || 'Este chat fue finalizado.'
        return
      }
      messages.value = messages.value.map((m) => (m.id === temp.id ? { ...m, pending: false, failed: true } : m))
      error.value = e.response?.data?.message || 'No se pudo enviar el mensaje.'
    } finally {
      sending.value = false
    }
  }

  function onVisibility() {
    if (!document.hidden) fetchMessages()
  }

  onMounted(() => {
    timer = setInterval(() => { if (!document.hidden) fetchMessages() }, POLL_MS)
    document.addEventListener('visibilitychange', onVisibility)
  })
  onUnmounted(() => {
    clearInterval(timer)
    document.removeEventListener('visibilitychange', onVisibility)
  })

  /** Agrega un mensaje que devolvió otra acción (p. ej. "chat finalizado"). */
  function applyResult(data) {
    if (data.ticket) ticket.value = data.ticket
    if (data.message) merge([data.message])
  }

  return { messages, readUpTo, ticket, loading, sending, error, fetchMessages, reset, send, applyResult }
}
