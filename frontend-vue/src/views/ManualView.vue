<script setup>
import { computed, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import LogoBrand from '@/components/LogoBrand.vue'
import ThemeToggle from '@/components/ThemeToggle.vue'
import { useAuthStore } from '@/stores/auth'
import sections from '@/data/manual.json'

const route = useRoute()
const auth = useAuthStore()
/** Página pública (/manual) o dentro del panel (/dashboard/manual). */
const standalone = computed(() => !!route.meta.standalone)

const query = ref('')
const activeId = ref('todos')
const openItems = ref(new Set())

function normalize(text) {
  return (text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
}

function itemText(item) {
  return normalize([item.title, item.text, item.tip, ...(item.steps || [])].join(' '))
}

const filtered = computed(() => {
  const q = normalize(query.value.trim())
  return sections
    .filter((s) => activeId.value === 'todos' || s.id === activeId.value || q)
    .map((s) => ({
      ...s,
      items: q ? s.items.filter((i) => itemText(i).includes(q) || normalize(s.title).includes(q)) : s.items,
    }))
    .filter((s) => s.items.length)
})

const resultCount = computed(() => filtered.value.reduce((n, s) => n + s.items.length, 0))

function key(section, item) {
  return `${section.id}:${item.title}`
}
function isOpen(section, item) {
  return query.value.trim() !== '' || openItems.value.has(key(section, item))
}
function toggle(section, item) {
  const k = key(section, item)
  const next = new Set(openItems.value)
  next.has(k) ? next.delete(k) : next.add(k)
  openItems.value = next
}
function expandAll(open) {
  openItems.value = open
    ? new Set(filtered.value.flatMap((s) => s.items.map((i) => key(s, i))))
    : new Set()
}
</script>

<template>
  <div :class="{ 'manual-public': standalone }">
    <nav v-if="standalone" class="navbar">
      <RouterLink to="/" class="navbar-brand">
        <LogoBrand size="md" />
      </RouterLink>
      <div class="flex gap-3 items-center">
        <RouterLink to="/" class="back-home-link">← Volver al inicio</RouterLink>
        <ThemeToggle />
        <RouterLink v-if="auth.isAuthenticated" to="/dashboard" class="btn btn-primary btn-sm">Mi panel</RouterLink>
        <RouterLink v-else to="/login" class="btn btn-secondary btn-sm">Iniciar Sesión</RouterLink>
      </div>
    </nav>
    <div v-else class="topbar">
      <div class="topbar-title">
        <h1>Manual de uso</h1>
        <p>Todas las funciones de la web, el iPhone y el Apple Watch</p>
      </div>
    </div>

    <div class="manual-content">
      <header v-if="standalone" class="manual-hero">
        <div class="section-label">📖 Ayuda</div>
        <h1>Manual de uso de ALERTSYNC</h1>
        <p>Todas las funciones de la página web, la app del iPhone y el Apple Watch, y qué hacer con cada una.</p>
      </header>

      <div class="manual-search">
        <span class="search-icon">🔍</span>
        <input
          v-model="query"
          type="search"
          class="form-input"
          placeholder="Busca una función: contactos, SOS, contraseña, caídas…"
          aria-label="Buscar en el manual"
        />
      </div>

      <div class="manual-tabs" role="tablist">
        <button
          class="manual-tab"
          :class="{ active: activeId === 'todos' }"
          role="tab"
          @click="activeId = 'todos'"
        >📚 Todo</button>
        <button
          v-for="s in sections"
          :key="s.id"
          class="manual-tab"
          :class="{ active: activeId === s.id }"
          role="tab"
          @click="activeId = s.id"
        >{{ s.icon }} {{ s.title }}</button>
      </div>

      <div class="manual-toolbar">
        <span class="text-muted text-sm">
          {{ query.trim() ? `${resultCount} resultado(s)` : 'Toca un tema para ver cómo usarlo' }}
        </span>
        <div v-if="!query.trim()" class="flex gap-2">
          <button class="link-btn" @click="expandAll(true)">Abrir todo</button>
          <button class="link-btn" @click="expandAll(false)">Cerrar todo</button>
        </div>
      </div>

      <p v-if="!filtered.length" class="manual-empty">
        No encontramos «{{ query }}». Prueba con otra palabra.
      </p>

      <section v-for="s in filtered" :key="s.id" class="manual-section">
        <div class="section-head">
          <span class="section-icon">{{ s.icon }}</span>
          <div>
            <h2>{{ s.title }}</h2>
            <p>{{ s.intro }}</p>
          </div>
        </div>

        <div class="manual-items">
          <article
            v-for="item in s.items"
            :key="item.title"
            class="manual-item"
            :class="{ open: isOpen(s, item) }"
          >
            <button class="item-head" :aria-expanded="isOpen(s, item)" @click="toggle(s, item)">
              <span>{{ item.title }}</span>
              <span class="chevron">⌄</span>
            </button>
            <div v-if="isOpen(s, item)" class="item-body">
              <p v-if="item.text">{{ item.text }}</p>
              <ol v-if="item.steps">
                <li v-for="step in item.steps" :key="step">{{ step }}</li>
              </ol>
              <p v-if="item.tip" class="item-tip">💡 {{ item.tip }}</p>
            </div>
          </article>
        </div>
      </section>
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

.back-home-link {
  display: inline-flex; align-items: center; gap: var(--space-2);
  color: var(--text-secondary); font-size: 0.9rem; font-weight: 600; text-decoration: none;
}
.back-home-link:hover { color: var(--brand-lime); }

.manual-content { padding: var(--space-8); max-width: 860px; margin: 0 auto; }
.manual-public .manual-content { padding-top: var(--space-10); }
.manual-hero { margin-bottom: var(--space-6); }
.manual-hero h1 { font-size: 2rem; font-weight: 800; margin: var(--space-2) 0; }
.manual-hero p { color: var(--text-secondary); }

.manual-search { position: relative; margin-bottom: var(--space-4); }
.manual-search .search-icon {
  position: absolute; left: 14px; top: 50%; transform: translateY(-50%); pointer-events: none;
}
.manual-search .form-input { padding-left: 42px; width: 100%; }

.manual-tabs { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-bottom: var(--space-4); }
.manual-tab {
  border: 1px solid var(--glass-border); background: var(--glass-bg); color: var(--text-secondary);
  padding: 6px 14px; border-radius: 999px; font-size: 0.85rem; font-weight: 600; cursor: pointer;
}
.manual-tab:hover { color: var(--text-primary); }
.manual-tab.active { background: var(--brand-lime); border-color: var(--brand-lime); color: #0b1220; }

.manual-toolbar {
  display: flex; justify-content: space-between; align-items: center; gap: var(--space-3);
  margin-bottom: var(--space-5); flex-wrap: wrap;
}
.link-btn {
  background: none; border: none; color: var(--brand-lime); font-weight: 600; cursor: pointer; font-size: 0.85rem;
}
.manual-empty { color: var(--text-muted); text-align: center; padding: var(--space-10) 0; }

.manual-section { margin-bottom: var(--space-8); }
.section-head { display: flex; gap: var(--space-3); align-items: flex-start; margin-bottom: var(--space-4); }
.section-icon { font-size: 1.6rem; line-height: 1.2; }
.section-head h2 { font-size: 1.2rem; font-weight: 800; color: var(--brand-lime); }
.section-head p { color: var(--text-secondary); font-size: 0.9rem; line-height: 1.6; }

.manual-items { display: flex; flex-direction: column; gap: var(--space-2); }
.manual-item {
  background: var(--glass-bg); border: 1px solid var(--glass-border);
  border-radius: var(--radius-lg); overflow: hidden;
}
.manual-item.open { border-color: color-mix(in srgb, var(--brand-lime) 45%, transparent); }
.item-head {
  width: 100%; display: flex; justify-content: space-between; align-items: center; gap: var(--space-3);
  background: none; border: none; color: var(--text-primary); text-align: left;
  padding: var(--space-4) var(--space-5); font-size: 0.95rem; font-weight: 700; cursor: pointer;
}
.chevron { transition: transform 0.2s; color: var(--text-muted); }
.manual-item.open .chevron { transform: rotate(180deg); }
.item-body { padding: 0 var(--space-5) var(--space-5); }
.item-body p, .item-body li { color: var(--text-secondary); line-height: 1.7; font-size: 0.92rem; }
.item-body ol { padding-left: var(--space-6); margin-top: var(--space-2); }
.item-body li { margin-bottom: var(--space-1); }
.item-tip {
  margin-top: var(--space-3); padding: var(--space-3) var(--space-4);
  background: color-mix(in srgb, var(--brand-lime) 10%, transparent);
  border-radius: var(--radius-md);
}

@media (max-width: 640px) {
  .manual-content { padding: var(--space-5) var(--space-4); }
  .topbar { padding: var(--space-4); }
  .manual-hero h1 { font-size: 1.5rem; }
  .back-home-link { display: none; }
}
</style>
