<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave, RouterLink } from 'vue-router'
import api from '@/services/api'

const loading = ref(true)
const saving = ref(false)
const error = ref('')
const toast = ref('')
const activeTab = ref('hero')

const emptyContent = () => ({
  hero_badge: '',
  hero_title: '',
  hero_subtitle: '',
  features: [],
  steps: [],
  plans_subtitle: '',
  faqs: [],
  cta_title: '',
  cta_subtitle: '',
  footer_text: '',
  support_email: '',
  support_phone: '',
})

const form = ref(emptyContent())
const saved = ref(JSON.stringify(emptyContent()))

const tabs = [
  { id: 'hero', icon: '🏠', label: 'Portada' },
  { id: 'features', icon: '✨', label: 'Características' },
  { id: 'steps', icon: '⚡', label: 'Cómo funciona' },
  { id: 'plans', icon: '⭐', label: 'Planes' },
  { id: 'faqs', icon: '❓', label: 'Preguntas' },
  { id: 'cta', icon: '🚀', label: 'Llamado final' },
  { id: 'footer', icon: '📞', label: 'Contacto y pie' },
]

const dirty = computed(() => JSON.stringify(form.value) !== saved.value)

const LIMITS = { features: 6, steps: 6, faqs: 10 }

function normalize(content) {
  return { ...emptyContent(), ...content }
}

function setContent(content) {
  form.value = normalize(content)
  saved.value = JSON.stringify(form.value)
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/site-content')
    setContent(data.content)
  } catch (e) {
    error.value = e.response?.data?.message || 'No se pudo cargar el contenido del sitio.'
  } finally {
    loading.value = false
  }
}

onMounted(load)

function showToast(message) {
  toast.value = message
  setTimeout(() => { toast.value = '' }, 4000)
}

// Lists (features, steps, FAQs)
function addItem(list, item) {
  if (form.value[list].length >= LIMITS[list]) return
  form.value[list].push(item)
}
function removeItem(list, idx) {
  if (form.value[list].length <= 1) return
  form.value[list].splice(idx, 1)
}
function moveItem(list, idx, delta) {
  const items = form.value[list]
  const target = idx + delta
  if (target < 0 || target >= items.length) return
  const [item] = items.splice(idx, 1)
  items.splice(target, 0, item)
}

function discardChanges() {
  if (!confirm('¿Descartar los cambios que no has guardado?')) return
  form.value = normalize(JSON.parse(saved.value))
}

async function restoreDefaults() {
  if (!confirm('¿Cargar los textos originales de AlertSync? Podrás revisarlos antes de guardar.')) return
  try {
    const { data } = await api.get('/admin/site-content/defaults')
    form.value = normalize(data.content)
  } catch (e) {
    error.value = e.response?.data?.message || 'No se pudieron cargar los textos originales.'
  }
}

async function save() {
  saving.value = true
  error.value = ''
  try {
    const { data } = await api.put('/admin/site-content', form.value)
    setContent(data.content)
    showToast('✅ Contenido guardado. Ya se ve en la página pública.')
  } catch (e) {
    error.value = e.response?.data?.message
      || Object.values(e.response?.data?.errors || {}).flat().join(' ')
      || 'No se pudo guardar el contenido.'
  } finally {
    saving.value = false
  }
}

// Same split the public page uses for the two-color title.
function splitTitle(title) {
  const words = (title || '').trim().split(' ')
  const mid = Math.ceil(words.length / 2)
  return { first: words.slice(0, mid).join(' '), rest: words.slice(mid).join(' ') }
}

function formatPhone(phone) {
  const digits = (phone || '').replace(/\D/g, '')
  return digits.length === 10 ? `${digits.slice(0, 2)} ${digits.slice(2, 6)} ${digits.slice(6)}` : phone
}

// Warn before leaving with unsaved changes.
function beforeUnload(e) {
  if (dirty.value) { e.preventDefault(); e.returnValue = '' }
}
window.addEventListener('beforeunload', beforeUnload)
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload))
onBeforeRouteLeave(() => !dirty.value || confirm('Tienes cambios sin guardar. ¿Salir de todos modos?'))
</script>

<template>
  <div>
    <div class="topbar">
      <div class="topbar-title">
        <h1>Contenido Web</h1>
        <p>Edita lo que ven los visitantes en la página pública, con vista previa en vivo</p>
      </div>
      <div class="flex gap-3">
        <button type="button" class="btn btn-secondary btn-sm" @click="restoreDefaults">↺ Textos originales</button>
        <a href="/" target="_blank" class="btn btn-secondary btn-sm">Ver página pública ↗</a>
      </div>
    </div>

    <div class="page-content">
      <div v-if="toast" class="toast-banner success">{{ toast }}</div>
      <div v-if="error" class="toast-banner">{{ error }}</div>
      <div v-if="loading" class="text-secondary">Cargando contenido...</div>

      <form v-else class="editor" @submit.prevent="save">
        <nav class="section-tabs" aria-label="Secciones de la página">
          <button
            v-for="tab in tabs" :key="tab.id" type="button"
            class="section-tab" :class="{ active: activeTab === tab.id }"
            @click="activeTab = tab.id"
          >
            <span>{{ tab.icon }}</span> {{ tab.label }}
          </button>
        </nav>

        <div class="editor-grid">
          <!-- ===== Fields ===== -->
          <div class="fields">
            <!-- Portada -->
            <section v-show="activeTab === 'hero'" class="form-section">
              <h3>Portada</h3>
              <p class="section-help">Lo primero que se ve al entrar a la página.</p>
              <div class="form-group">
                <label class="form-label">Insignia <span class="counter">{{ form.hero_badge.length }}/80</span></label>
                <input v-model="form.hero_badge" class="form-input" maxlength="80" required />
              </div>
              <div class="form-group">
                <label class="form-label">Título <span class="counter">{{ form.hero_title.length }}/150</span></label>
                <input v-model="form.hero_title" class="form-input" maxlength="150" required />
                <p class="field-hint">La segunda mitad del título se muestra en color degradado.</p>
              </div>
              <div class="form-group">
                <label class="form-label">Subtítulo <span class="counter">{{ form.hero_subtitle.length }}/400</span></label>
                <textarea v-model="form.hero_subtitle" class="form-input" rows="4" maxlength="400" required></textarea>
              </div>
            </section>

            <!-- Características -->
            <section v-show="activeTab === 'features'" class="form-section">
              <h3>Características <span class="count-pill">{{ form.features.length }}/{{ LIMITS.features }}</span></h3>
              <p class="section-help">Tarjetas con ícono que explican lo que hace AlertSync.</p>
              <div v-for="(f, idx) in form.features" :key="idx" class="item-card">
                <div class="item-head">
                  <strong>Tarjeta {{ idx + 1 }}</strong>
                  <div class="item-actions">
                    <button type="button" class="icon-btn" :disabled="idx === 0" title="Subir" @click="moveItem('features', idx, -1)">↑</button>
                    <button type="button" class="icon-btn" :disabled="idx === form.features.length - 1" title="Bajar" @click="moveItem('features', idx, 1)">↓</button>
                    <button type="button" class="icon-btn danger" :disabled="form.features.length <= 1" title="Eliminar" @click="removeItem('features', idx)">✕</button>
                  </div>
                </div>
                <div class="feature-row">
                  <input v-model="f.icon" class="form-input icon-input" maxlength="10" placeholder="🔒" required aria-label="Ícono" />
                  <input v-model="f.title" class="form-input" maxlength="80" placeholder="Título" required />
                </div>
                <textarea v-model="f.text" class="form-input" rows="2" maxlength="200" placeholder="Descripción" required></textarea>
              </div>
              <button v-if="form.features.length < LIMITS.features" type="button" class="btn btn-secondary btn-sm"
                @click="addItem('features', { icon: '⭐', title: '', text: '' })">+ Agregar tarjeta</button>
            </section>

            <!-- Cómo funciona -->
            <section v-show="activeTab === 'steps'" class="form-section">
              <h3>Cómo funciona <span class="count-pill">{{ form.steps.length }}/{{ LIMITS.steps }}</span></h3>
              <p class="section-help">Pasos numerados para empezar a usar AlertSync.</p>
              <div v-for="(step, idx) in form.steps" :key="idx" class="item-card">
                <div class="item-head">
                  <strong>Paso {{ idx + 1 }}</strong>
                  <div class="item-actions">
                    <button type="button" class="icon-btn" :disabled="idx === 0" title="Subir" @click="moveItem('steps', idx, -1)">↑</button>
                    <button type="button" class="icon-btn" :disabled="idx === form.steps.length - 1" title="Bajar" @click="moveItem('steps', idx, 1)">↓</button>
                    <button type="button" class="icon-btn danger" :disabled="form.steps.length <= 1" title="Eliminar" @click="removeItem('steps', idx)">✕</button>
                  </div>
                </div>
                <input v-model="step.title" class="form-input" maxlength="60" placeholder="Título del paso" required />
                <input v-model="step.text" class="form-input" maxlength="160" placeholder="Descripción corta" required />
              </div>
              <button v-if="form.steps.length < LIMITS.steps" type="button" class="btn btn-secondary btn-sm"
                @click="addItem('steps', { title: '', text: '' })">+ Agregar paso</button>
            </section>

            <!-- Planes -->
            <section v-show="activeTab === 'plans'" class="form-section">
              <h3>Planes</h3>
              <p class="section-help">
                Texto que acompaña a las tarjetas de planes. Los precios y beneficios se editan en
                <RouterLink to="/admin/plans" class="inline-link">Planes</RouterLink>.
              </p>
              <div class="form-group">
                <label class="form-label">Subtítulo de la sección <span class="counter">{{ form.plans_subtitle.length }}/300</span></label>
                <textarea v-model="form.plans_subtitle" class="form-input" rows="3" maxlength="300" required></textarea>
              </div>
            </section>

            <!-- Preguntas -->
            <section v-show="activeTab === 'faqs'" class="form-section">
              <h3>Preguntas frecuentes <span class="count-pill">{{ form.faqs.length }}/{{ LIMITS.faqs }}</span></h3>
              <p class="section-help">Se muestran como acordeón; el visitante toca la pregunta para ver la respuesta.</p>
              <div v-for="(item, idx) in form.faqs" :key="idx" class="item-card">
                <div class="item-head">
                  <strong>Pregunta {{ idx + 1 }}</strong>
                  <div class="item-actions">
                    <button type="button" class="icon-btn" :disabled="idx === 0" title="Subir" @click="moveItem('faqs', idx, -1)">↑</button>
                    <button type="button" class="icon-btn" :disabled="idx === form.faqs.length - 1" title="Bajar" @click="moveItem('faqs', idx, 1)">↓</button>
                    <button type="button" class="icon-btn danger" :disabled="form.faqs.length <= 1" title="Eliminar" @click="removeItem('faqs', idx)">✕</button>
                  </div>
                </div>
                <input v-model="item.q" class="form-input" maxlength="150" placeholder="Pregunta" required />
                <textarea v-model="item.a" class="form-input" rows="3" maxlength="500" placeholder="Respuesta" required></textarea>
              </div>
              <button v-if="form.faqs.length < LIMITS.faqs" type="button" class="btn btn-secondary btn-sm"
                @click="addItem('faqs', { q: '', a: '' })">+ Agregar pregunta</button>
            </section>

            <!-- Llamado final -->
            <section v-show="activeTab === 'cta'" class="form-section">
              <h3>Llamado a la acción final</h3>
              <p class="section-help">Banner antes del pie de página que invita a registrarse.</p>
              <div class="form-group">
                <label class="form-label">Título <span class="counter">{{ form.cta_title.length }}/150</span></label>
                <input v-model="form.cta_title" class="form-input" maxlength="150" required />
              </div>
              <div class="form-group">
                <label class="form-label">Subtítulo <span class="counter">{{ form.cta_subtitle.length }}/300</span></label>
                <textarea v-model="form.cta_subtitle" class="form-input" rows="3" maxlength="300" required></textarea>
              </div>
            </section>

            <!-- Contacto y pie -->
            <section v-show="activeTab === 'footer'" class="form-section">
              <h3>Contacto y pie de página</h3>
              <p class="section-help">Datos de soporte que aparecen en el pie de la página pública.</p>
              <div class="form-group">
                <label class="form-label">Descripción de AlertSync <span class="counter">{{ form.footer_text.length }}/300</span></label>
                <textarea v-model="form.footer_text" class="form-input" rows="3" maxlength="300" required></textarea>
              </div>
              <div class="form-row">
                <div class="form-group flex-1">
                  <label class="form-label">Correo de soporte</label>
                  <input v-model="form.support_email" type="email" class="form-input" maxlength="255" required />
                </div>
                <div class="form-group flex-1">
                  <label class="form-label">Teléfono de soporte</label>
                  <input v-model="form.support_phone" class="form-input" inputmode="numeric" pattern="\d{10}" maxlength="10"
                    title="10 dígitos" required />
                </div>
              </div>
            </section>
          </div>

          <!-- ===== Live preview ===== -->
          <aside class="preview">
            <div class="preview-label">Vista previa</div>
            <div class="preview-frame">
              <div v-if="activeTab === 'hero'" class="pv-hero">
                <span class="pv-badge"><span class="dot"></span>{{ form.hero_badge }}</span>
                <h2>{{ splitTitle(form.hero_title).first }} <span class="gradient-text">{{ splitTitle(form.hero_title).rest }}</span></h2>
                <p>{{ form.hero_subtitle }}</p>
              </div>

              <div v-else-if="activeTab === 'features'" class="pv-cards">
                <div v-for="(f, idx) in form.features" :key="idx" class="pv-card">
                  <div class="pv-icon">{{ f.icon }}</div>
                  <strong>{{ f.title || 'Título' }}</strong>
                  <p>{{ f.text || 'Descripción' }}</p>
                </div>
              </div>

              <div v-else-if="activeTab === 'steps'" class="pv-cards">
                <div v-for="(step, idx) in form.steps" :key="idx" class="pv-card pv-step">
                  <div class="pv-num">{{ idx + 1 }}</div>
                  <strong>{{ step.title || 'Paso' }}</strong>
                  <p>{{ step.text }}</p>
                </div>
              </div>

              <div v-else-if="activeTab === 'plans'" class="pv-hero">
                <h2>Elige el plan que se ajuste <span class="gradient-text">a tu tranquilidad</span></h2>
                <p>{{ form.plans_subtitle }}</p>
              </div>

              <div v-else-if="activeTab === 'faqs'" class="pv-faqs">
                <details v-for="(item, idx) in form.faqs" :key="idx" class="pv-faq" :open="idx === 0">
                  <summary>{{ item.q || 'Pregunta' }}</summary>
                  <p>{{ item.a }}</p>
                </details>
              </div>

              <div v-else-if="activeTab === 'cta'" class="pv-hero pv-cta">
                <h2>{{ form.cta_title }}</h2>
                <p>{{ form.cta_subtitle }}</p>
                <span class="pv-btn">🚀 Comenzar ahora</span>
              </div>

              <div v-else class="pv-footer">
                <strong>ALERTSYNC</strong>
                <p>{{ form.footer_text }}</p>
                <p>✉️ {{ form.support_email }}</p>
                <p>📞 {{ formatPhone(form.support_phone) }}</p>
              </div>
            </div>
          </aside>
        </div>

        <!-- Sticky save bar -->
        <div class="save-bar" :class="{ dirty }">
          <span class="save-status">
            {{ dirty ? '● Tienes cambios sin guardar' : '✓ Todo guardado' }}
          </span>
          <div class="flex gap-3">
            <button v-if="dirty" type="button" class="btn btn-secondary btn-sm" @click="discardChanges">Descartar</button>
            <button type="submit" class="btn btn-primary btn-sm" :disabled="saving || !dirty">
              {{ saving ? 'Guardando...' : 'Guardar cambios' }}
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
</template>

<style scoped>
.topbar {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-4);
  padding: var(--space-4) var(--space-8);
  background: var(--surface-nav); border-bottom: 1px solid var(--glass-border);
  position: sticky; top: 0; z-index: 40; flex-wrap: wrap;
}
.topbar-title h1 { font-size: 1.25rem; font-weight: 700; }
.topbar-title p { font-size: 0.8rem; color: var(--text-muted); }
.page-content { padding: var(--space-8); }
.toast-banner {
  margin-bottom: var(--space-4); padding: var(--space-4);
  background: rgba(255,59,59,0.1); border: 1px solid rgba(255,59,59,0.2);
  border-radius: var(--radius-md);
}
.toast-banner.success { background: rgba(159,211,45,0.12); border-color: rgba(159,211,45,0.3); }

.editor { display: flex; flex-direction: column; gap: var(--space-6); }

.section-tabs { display: flex; gap: var(--space-2); flex-wrap: wrap; }
.section-tab {
  display: flex; align-items: center; gap: var(--space-2);
  padding: var(--space-2) var(--space-4); border-radius: 999px;
  background: var(--glass-bg); border: 1px solid var(--glass-border);
  color: var(--text-secondary); font-size: 0.85rem; font-weight: 600; cursor: pointer;
}
.section-tab:hover { color: var(--text-primary); }
.section-tab.active {
  background: rgba(159,211,45,0.15); border-color: rgba(159,211,45,0.45); color: var(--brand-lime);
}

.editor-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 0.9fr); gap: var(--space-6); align-items: start; }

.form-section {
  background: var(--glass-bg); border: 1px solid var(--glass-border);
  border-radius: var(--radius-xl); padding: var(--space-6);
  display: flex; flex-direction: column; gap: var(--space-4);
}
.form-section h3 { font-size: 1.05rem; font-weight: 800; display: flex; align-items: center; gap: var(--space-2); }
.section-help { font-size: 0.85rem; color: var(--text-muted); margin-top: calc(var(--space-3) * -1); }
.form-label { display: flex; justify-content: space-between; align-items: baseline; }
.counter { font-size: 0.72rem; color: var(--text-muted); font-weight: 500; }
.field-hint { font-size: 0.78rem; color: var(--text-muted); margin-top: var(--space-1); }
.count-pill {
  font-size: 0.72rem; font-weight: 700; padding: 2px 10px; border-radius: 999px;
  background: rgba(159,211,45,0.15); color: var(--brand-lime);
}
.inline-link { color: var(--brand-teal-light); font-weight: 600; }

.item-card {
  display: flex; flex-direction: column; gap: var(--space-2);
  padding: var(--space-4); border: 1px solid var(--glass-border); border-radius: var(--radius-lg);
  background: rgba(255,255,255,0.02);
}
.item-head { display: flex; justify-content: space-between; align-items: center; font-size: 0.85rem; color: var(--text-secondary); }
.item-actions { display: flex; gap: var(--space-1); }
.icon-btn {
  width: 28px; height: 28px; border-radius: var(--radius-md);
  background: var(--glass-bg); border: 1px solid var(--glass-border);
  color: var(--text-secondary); cursor: pointer; font-weight: 700;
}
.icon-btn:hover:not(:disabled) { color: var(--brand-lime); border-color: rgba(159,211,45,0.45); }
.icon-btn.danger:hover:not(:disabled) { color: var(--red-500); border-color: rgba(255,59,59,0.45); }
.icon-btn:disabled { opacity: 0.35; cursor: not-allowed; }

.feature-row { display: grid; grid-template-columns: 64px 1fr; gap: var(--space-2); }
.icon-input { text-align: center; font-size: 1.2rem; }
.form-row { display: flex; gap: var(--space-4); flex-wrap: wrap; }
.flex-1 { flex: 1; min-width: 200px; }

/* Preview */
.preview { position: sticky; top: 90px; }
.preview-label {
  font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.08em;
  color: var(--text-muted); margin-bottom: var(--space-2);
}
.preview-frame {
  border: 1px solid var(--glass-border); border-radius: var(--radius-xl);
  padding: var(--space-6); background: var(--bg-surface, var(--glass-bg));
  max-height: calc(100vh - 220px); overflow-y: auto;
}
.pv-hero { text-align: center; display: flex; flex-direction: column; align-items: center; gap: var(--space-3); }
.pv-hero h2 { font-size: 1.5rem; font-weight: 800; line-height: 1.2; }
.pv-hero p { color: var(--text-secondary); font-size: 0.9rem; line-height: 1.6; }
.pv-badge {
  display: inline-flex; align-items: center; gap: var(--space-2); font-size: 0.75rem; font-weight: 600;
  padding: 4px 12px; border-radius: 999px; background: rgba(159,211,45,0.12); color: var(--brand-lime);
}
.pv-badge .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--brand-lime); }
.pv-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--space-3); }
.pv-card {
  border: 1px solid var(--glass-border); border-radius: var(--radius-lg); padding: var(--space-4);
  background: var(--glass-bg); display: flex; flex-direction: column; gap: var(--space-2);
}
.pv-card strong { font-size: 0.9rem; }
.pv-card p { font-size: 0.78rem; color: var(--text-secondary); line-height: 1.5; }
.pv-icon { font-size: 1.5rem; }
.pv-step { text-align: center; align-items: center; }
.pv-num {
  width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
  background: linear-gradient(135deg, var(--brand-lime), var(--brand-teal-light)); color: var(--brand-navy); font-weight: 800;
}
.pv-faqs { display: flex; flex-direction: column; gap: var(--space-2); }
.pv-faq { border: 1px solid var(--glass-border); border-radius: var(--radius-md); padding: var(--space-3) var(--space-4); }
.pv-faq summary { font-weight: 700; font-size: 0.88rem; cursor: pointer; }
.pv-faq p { font-size: 0.82rem; color: var(--text-secondary); margin-top: var(--space-2); line-height: 1.5; }
.pv-cta { background: linear-gradient(135deg, rgba(159,211,45,0.1), rgba(29,93,110,0.15)); border-radius: var(--radius-lg); padding: var(--space-6); }
.pv-btn {
  display: inline-block; padding: var(--space-2) var(--space-5); border-radius: var(--radius-md);
  background: var(--brand-lime); color: var(--brand-navy); font-weight: 700; font-size: 0.85rem;
}
.pv-footer { display: flex; flex-direction: column; gap: var(--space-2); }
.pv-footer p { font-size: 0.85rem; color: var(--text-secondary); line-height: 1.6; }

/* Save bar */
.save-bar {
  position: sticky; bottom: var(--space-4); z-index: 30;
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-4);
  padding: var(--space-3) var(--space-5); border-radius: var(--radius-xl);
  background: var(--surface-nav); border: 1px solid var(--glass-border); box-shadow: var(--shadow-lg);
}
.save-bar.dirty { border-color: rgba(255,170,0,0.45); }
.save-status { font-size: 0.85rem; color: var(--text-secondary); }
.save-bar.dirty .save-status { color: #ffb648; font-weight: 600; }

@media (max-width: 1000px) {
  .editor-grid { grid-template-columns: 1fr; }
  .preview { position: static; }
}
</style>
