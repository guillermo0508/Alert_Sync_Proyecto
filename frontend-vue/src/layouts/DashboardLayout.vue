<script setup>
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import LogoBrand from '@/components/LogoBrand.vue'
import ThemeToggle from '@/components/ThemeToggle.vue'
import DeviceLinkModal from '@/components/DeviceLinkModal.vue'
import MobileTopBar from '@/components/MobileTopBar.vue'
import { useMobileMenu } from '@/composables/useMobileMenu'
import { useSessionHeartbeat } from '@/composables/useSessionHeartbeat'
import { useSupportUnread } from '@/composables/useSupportUnread'

import { computed, ref, watch, onMounted, onUnmounted } from 'vue'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const menu = useMobileMenu()

// La revisión de sesión también trae el usuario: si el plan cambió (desde la app, el reloj u otra
// pestaña), el menú y el dashboard cambian solos (DashboardView elige el panel según el plan).
const { start: startHeartbeat, stop: stopHeartbeat } = useSessionHeartbeat({
  onUser: (fresh) => {
    if (JSON.stringify(fresh) !== JSON.stringify(auth.user)) auth.applyUserUpdate(fresh)
  },
})
onMounted(() => { startHeartbeat(); auth.refreshPhoto() })
onUnmounted(stopHeartbeat)

// Aviso "Ahora tienes el plan …" al detectar el cambio.
const planNotice = ref('')
let planNoticeTimer = null
watch(() => auth.user?.plan, (plan, previous) => {
  if (!previous || plan === previous) return
  planNotice.value = plan && plan !== 'Demo' ? `Ahora tienes el plan ${plan}` : 'Tu plan terminó: estás en modo Demo'
  clearTimeout(planNoticeTimer)
  planNoticeTimer = setTimeout(() => { planNotice.value = '' }, 4000)
  // En modo Demo las secciones del plan ya no están disponibles: se vuelve al menú.
  if (!plan || plan === 'Demo') router.push('/dashboard')
})
onUnmounted(() => clearTimeout(planNoticeTimer))

const isDemo = computed(() => auth.user?.plan === 'Demo' || !auth.user?.plan)
const isPremium = computed(() => auth.user?.plan === 'Premium')

const navItems = computed(() => {
  const items = []

  if (isDemo.value) {
    items.push(
      { to: '/dashboard/sos', name: 'sos', icon: '👀', label: 'Explorar Planes', badge: 'DEMO' },
      { to: '/dashboard/smartwatch-code', name: 'smartwatch-code', icon: '⌚', label: 'Código Reloj' },
    )
  } else {
    items.push(
      { to: '/dashboard', name: 'dashboard', icon: '🏠', label: 'Menú' },
      { to: '/dashboard/monitor', name: 'monitor', icon: '📡', label: 'En vivo' },
      { to: '/dashboard/smartwatch-code', name: 'smartwatch-code', icon: '⌚', label: 'Código Reloj' },
      { to: '/dashboard/contacts', name: 'contacts', icon: '👥', label: 'Contactos' },
      { to: '/dashboard/alerts', name: 'my-alerts', icon: '📋', label: 'Historial' },
    )
  }

  items.push({ to: '/dashboard/plans', name: 'plans', icon: '⭐', label: 'Suscripción' })
  return items
})

// Respuestas del administrador sin leer: globo en "Soporte".
const { unread: supportUnread, refresh: refreshSupportUnread } = useSupportUnread('/support/unread')
watch(() => route.name, refreshSupportUnread)

const activeDeviceModal = ref(null) // null | 'watch'

const DEVICE_META = {
  watch: { label: 'Apple Watch', icon: '⌚' },
}

const activeDeviceMeta = computed(() => activeDeviceModal.value ? DEVICE_META[activeDeviceModal.value] : null)
const activeDeviceLinked = computed(() => !!auth.user?.devices?.[activeDeviceModal.value])
const activeDeviceName = computed(() => auth.user?.device_names?.[activeDeviceModal.value] || null)

function openDeviceModal(device) {
  activeDeviceModal.value = device
}

async function logout() {
  await auth.logout()
  router.push('/login')
}
</script>

<template>
  <div class="dashboard-layout">
    <div v-if="menu.open.value" class="sidebar-backdrop" @click="menu.close" />
    <aside id="app-sidebar" class="sidebar" :class="{ open: menu.open.value }">
      <div class="sidebar-header">
        <RouterLink to="/" class="sidebar-brand">
          <LogoBrand size="xl" />
        </RouterLink>
        <ThemeToggle />
      </div>

      <div class="sidebar-nav-section">
        <div class="nav-section-label">Principal</div>
        <ul class="sidebar-nav-list">
          <li v-for="item in navItems" :key="item.name">
            <RouterLink
              :to="item.to"
              class="sidebar-link"
              :class="{ active: route.name === item.name }"
            >
              <span class="nav-icon">{{ item.icon }}</span>
              {{ item.label }}
              <span v-if="item.badge" class="nav-badge">{{ item.badge }}</span>
            </RouterLink>
          </li>
        </ul>

        <template v-if="!isDemo">
          <div class="nav-section-label" style="margin-top: var(--space-5)">Dispositivos</div>
          <ul class="sidebar-nav-list">
            <li>
              <button class="sidebar-link device-link" @click="openDeviceModal('watch')">
                <span class="nav-icon">⌚</span> Apple Watch
                <span style="margin-left: auto" :class="{ 'dot-off': !auth.user?.devices?.watch }">
                  {{ auth.user?.devices?.watch ? '🟢' : '⚪' }}
                </span>
              </button>
            </li>
          </ul>
        </template>

        <div class="nav-section-label" style="margin-top: var(--space-5)">Cuenta</div>
        <ul class="sidebar-nav-list">
          <li v-if="auth.user?.role === 'admin'">
            <RouterLink to="/admin" class="sidebar-link">
              <span class="nav-icon">🛠️</span> Panel Admin
            </RouterLink>
          </li>
          <li>
            <RouterLink
              to="/dashboard/support"
              class="sidebar-link"
              :class="{ active: route.name === 'support' }"
            >
              <span class="nav-icon">💬</span> Soporte
              <span v-if="supportUnread" class="nav-badge">{{ supportUnread }}</span>
            </RouterLink>
          </li>
          <li>
            <RouterLink
              to="/dashboard/manual"
              class="sidebar-link"
              :class="{ active: route.name === 'manual' }"
            >
              <span class="nav-icon">📖</span> Manual de uso
            </RouterLink>
          </li>
          <li>
            <RouterLink
              to="/dashboard/change-password"
              class="sidebar-link"
              :class="{ active: route.name === 'change-password' }"
            >
              <span class="nav-icon">🔑</span> Cambiar contraseña
            </RouterLink>
          </li>
          <li>
            <button class="sidebar-link" style="width:100%; border:none; background:none; cursor:pointer" @click="logout">
              <span class="nav-icon">🚪</span> Cerrar sesión
            </button>
          </li>
        </ul>
      </div>

      <div class="sidebar-footer">
        <RouterLink
          to="/dashboard/profile"
          class="user-pill"
          :class="{ active: route.name === 'profile' }"
        >
          <div class="user-avatar">
            <img v-if="auth.photo" :src="auth.photo" alt="Foto de perfil" class="user-avatar-img" />
            <template v-else>👤</template>
          </div>
          <div class="user-info">
            <div class="user-name">{{ auth.user?.name || 'Usuario' }}</div>
            <div class="user-role">Plan {{ auth.user?.plan || 'Demo' }}</div>
          </div>
        </RouterLink>
      </div>
    </aside>

    <main class="main-content">
      <MobileTopBar :open="menu.open.value" home="/dashboard" title="ALERTSYNC" @toggle="menu.toggle" />
      <Transition name="plan-toast">
        <div v-if="planNotice" class="plan-toast" :class="{ premium: isPremium }" role="status" @click="planNotice = ''">
          {{ planNotice }}
        </div>
      </Transition>
      <RouterView />
    </main>

    <DeviceLinkModal
      v-if="activeDeviceModal"
      :device="activeDeviceModal"
      :label="activeDeviceMeta.label"
      :icon="activeDeviceMeta.icon"
      :linked="activeDeviceLinked"
      :device-name="activeDeviceName"
      @close="activeDeviceModal = null"
    />
  </div>
</template>

<style scoped>
.dashboard-layout { display: flex; min-height: 100vh; }
.sidebar {
  position: fixed; left: 0; top: 0; bottom: 0; width: 240px;
  background: var(--surface-nav); backdrop-filter: blur(20px);
  border-right: 1px solid var(--glass-border);
  display: flex; flex-direction: column; z-index: 50;
  /* El menú completo se desliza hacia arriba y abajo en pantallas bajas. */
  overflow-y: auto; overscroll-behavior: contain;
  scrollbar-width: thin; scrollbar-color: var(--glass-border) transparent;
}
.sidebar::-webkit-scrollbar { width: 6px; }
.sidebar::-webkit-scrollbar-thumb { background: var(--glass-border); border-radius: 999px; }
.sidebar-header {
  padding: var(--space-6); border-bottom: 1px solid var(--glass-border);
  display: flex; align-items: center; justify-content: space-between;
}
.sidebar-brand { display: flex; align-items: center; text-decoration: none; }
.sidebar-nav-section { padding: var(--space-4) var(--space-3); flex: 1 0 auto; }
.nav-section-label {
  font-size: 0.7rem; font-weight: 700; color: var(--text-muted);
  letter-spacing: 0.1em; text-transform: uppercase;
  padding: var(--space-2) var(--space-3); margin-bottom: var(--space-1);
}
.sidebar-nav-list { list-style: none; display: flex; flex-direction: column; gap: 2px; }
.sidebar-link {
  display: flex; align-items: center; gap: var(--space-3);
  padding: var(--space-3) var(--space-4); border-radius: var(--radius-md);
  font-size: 0.875rem; font-weight: 500; color: var(--text-secondary);
  text-decoration: none; transition: all var(--transition-fast); position: relative;
}
.sidebar-link:hover { color: var(--text-primary); background: var(--glass-bg); }
.device-link { width: 100%; border: none; background: none; cursor: pointer; }
.dot-off { opacity: 0.5; }
.sidebar-link.active {
  color: var(--brand-lime); background: rgba(159,211,45,0.08); font-weight: 600;
}
.sidebar-link.active::before {
  content: ''; position: absolute; left: 0; top: 20%; bottom: 20%;
  width: 2px; background: var(--brand-lime); border-radius: 0 2px 2px 0;
}
.nav-icon { font-size: 1rem; width: 20px; text-align: center; }
.nav-badge {
  margin-left: auto; background: var(--red-500); color: #fff;
  font-size: 0.7rem; font-weight: 700; padding: 1px 7px; border-radius: var(--radius-full);
}
.sidebar-footer { padding: var(--space-4) var(--space-3); border-top: 1px solid var(--glass-border); }
.user-pill {
  display: flex; align-items: center; gap: var(--space-3);
  padding: var(--space-3); border-radius: var(--radius-md); background: var(--glass-bg);
  text-decoration: none; color: inherit; transition: all var(--transition-fast);
  border: 1px solid transparent;
}
.user-pill:hover {
  border-color: var(--glass-border);
  background: rgba(255,255,255,0.04);
}
.user-pill.active {
  border-color: rgba(159,211,45,0.35);
  background: rgba(159,211,45,0.08);
}
.user-avatar {
  width: 36px; height: 36px;
  background: linear-gradient(135deg, var(--brand-teal), var(--brand-teal-light));
  border-radius: 50%; display: flex; align-items: center; justify-content: center;
}
.user-name { font-size: 0.85rem; font-weight: 600; }
.user-role { font-size: 0.75rem; color: var(--text-muted); }
.main-content { margin-left: 240px; flex: 1; min-width: 0; min-height: 100vh; }

/* ── Celular / tableta: menú deslizable ─────────────────── */
.sidebar-backdrop { display: none; }
@media (max-width: 1024px) {
  .sidebar {
    transform: translateX(-100%); width: min(280px, 85vw);
    transition: transform 0.25s ease; box-shadow: 0 0 40px rgba(0,0,0,0.4);
  }
  .sidebar.open { transform: translateX(0); }
  .sidebar-backdrop {
    display: block; position: fixed; inset: 0; z-index: 49;
    background: rgba(0,0,0,0.5); backdrop-filter: blur(2px);
  }
  .main-content { margin-left: 0; padding: 0; }
}
@media (prefers-reduced-motion: reduce) { .sidebar { transition: none; } }
.plan-toast {
  position: fixed; top: 16px; left: 50%; transform: translateX(-50%); z-index: 100;
  padding: 0.6rem 1.2rem; border-radius: 999px; font-weight: 800; cursor: pointer;
  background: var(--brand-lime); color: #10140A; box-shadow: 0 8px 24px rgba(0,0,0,0.35);
}
.plan-toast.premium { background: linear-gradient(135deg, #F5C542, #D99A1E); color: #1A1300; }
.plan-toast-enter-active, .plan-toast-leave-active { transition: opacity 0.3s ease, transform 0.3s ease; }
.plan-toast-enter-from, .plan-toast-leave-to { opacity: 0; transform: translate(-50%, -10px); }
.user-avatar-img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
</style>
