import { ref, onMounted, onUnmounted } from 'vue'
import api from '@/services/api'

/** Cuenta los mensajes de soporte sin leer (cliente o administrador) cada 10 segundos. */
export function useSupportUnread(endpoint) {
  const unread = ref(0)
  let timer = null

  async function refresh() {
    if (document.hidden) return
    try {
      const { data } = await api.get(endpoint)
      unread.value = data.unread || 0
    } catch {
      // Sin conexión o sesión expirada: el contador se queda como estaba.
    }
  }

  onMounted(() => {
    refresh()
    timer = setInterval(refresh, 10000)
  })
  onUnmounted(() => clearInterval(timer))

  return { unread, refresh }
}
