<script setup>
import { ref, onMounted, computed } from 'vue'
import api from '@/services/api'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

// ── Datos personales (se ven también en la app del iPhone y en el reloj) ──
const name = ref('')
const email = ref('')
const phone = ref('')
const profileLoading = ref(false)
const profileError = ref('')
const profileToast = ref('')

// ── Ficha médica (va en el correo SOS y se muestra en el iPhone y el reloj) ──
const BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']
const bloodType = ref('')
const allergies = ref([])
const medicalLoading = ref(false)
const medicalError = ref('')
const medicalToast = ref('')

const initials = computed(() => (auth.user?.name || 'U').split(' ').filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase())

/** "Polen, Asma" ↔ ['Polen', 'Asma'] (mismo formato que usan el iPhone y el reloj). */
function parseAllergies(text) {
  return String(text || '').split(/[,;\n]/).map((x) => x.trim()).filter((x) => x && x.toLowerCase() !== 'ninguna')
}
const allergiesText = computed(() => allergies.value.map((a) => a.replace(/,/g, ' ').trim()).filter(Boolean).join(', '))
const allergiesTooLong = computed(() => allergiesText.value.length > 500)

onMounted(async () => {
  try {
    await auth.fetchMe()
  } catch {
    // se usa el usuario guardado
  }
  syncFromUser()
  auth.refreshPhoto()
})

function syncFromUser() {
  name.value = auth.user?.name || ''
  email.value = auth.user?.email || ''
  phone.value = auth.user?.phone || ''
  bloodType.value = auth.user?.blood_type || ''
  allergies.value = parseAllergies(auth.user?.allergies)
}

async function saveProfile() {
  profileError.value = ''
  profileToast.value = ''
  profileLoading.value = true
  try {
    const { data } = await api.put('/auth/profile', {
      name: name.value.trim(),
      email: email.value.trim(),
      phone: phone.value.trim() || null,
    })
    auth.applyUserUpdate(data.user)
    profileToast.value = `${data.message || 'Datos guardados.'} Se verán también en tu iPhone y tu reloj.`
  } catch (e) {
    profileError.value = e.response?.data?.message
      || e.response?.data?.errors?.email?.[0]
      || 'No se pudieron guardar tus datos.'
  } finally {
    profileLoading.value = false
  }
}

function addAllergy() {
  if (allergies.value.length && !allergies.value[allergies.value.length - 1].trim()) return
  allergies.value.push('')
}
function removeAllergy(index) {
  allergies.value.splice(index, 1)
}

async function saveMedical() {
  medicalError.value = ''
  medicalToast.value = ''
  if (allergiesTooLong.value) {
    medicalError.value = 'Es demasiado texto en alergias (máximo 500 caracteres).'
    return
  }
  medicalLoading.value = true
  try {
    const { data } = await api.put('/auth/medical', {
      blood_type: bloodType.value || null,
      allergies: allergiesText.value || null,
    })
    auth.applyUserUpdate(data.user)
    allergies.value = parseAllergies(data.user?.allergies)
    medicalToast.value = 'Ficha médica guardada. Se verá en tu iPhone, tu reloj y el correo de alerta SOS.'
  } catch (e) {
    medicalError.value = e.response?.data?.message || 'No se pudo guardar la ficha médica.'
  } finally {
    medicalLoading.value = false
  }
}
</script>

<template>
  <div>
    <div class="topbar">
      <div class="topbar-title">
        <h1>Mi perfil</h1>
        <p>Tus datos y tu ficha médica, sincronizados con tu iPhone y tu reloj</p>
      </div>
    </div>

    <div class="page-content">
      <!-- Foto de perfil (la misma del iPhone y el reloj) -->
      <section class="profile-card profile-hero">
        <div class="profile-photo">
          <img v-if="auth.photo" :src="auth.photo" alt="Foto de perfil" />
          <span v-else>{{ initials }}</span>
        </div>
        <div>
          <h2 class="hero-name">{{ auth.user?.name || 'Usuario' }}</h2>
          <p class="section-desc">Plan {{ auth.user?.plan || 'Demo' }}</p>
          <p class="hint-text">La foto de perfil se cambia desde la app del iPhone (Más → Cuenta).</p>
        </div>
      </section>

      <section class="profile-card">
        <h2>Datos personales</h2>
        <p class="section-desc">Actualiza tu nombre, correo o teléfono. Los cambios se ven también en la app del iPhone y en el reloj.</p>

        <div v-if="profileToast" class="toast success">{{ profileToast }}</div>
        <div v-if="profileError" class="toast error">{{ profileError }}</div>

        <form class="profile-form" @submit.prevent="saveProfile">
          <div class="form-group">
            <label class="form-label">Nombre completo</label>
            <input v-model="name" type="text" class="form-input" required maxlength="120" />
          </div>
          <div class="form-group">
            <label class="form-label">Correo electrónico</label>
            <input v-model="email" type="email" class="form-input" required maxlength="255" />
          </div>
          <div class="form-group">
            <label class="form-label">Teléfono</label>
            <input v-model="phone" type="tel" class="form-input" maxlength="20" placeholder="+52 55 1234 5678" />
          </div>
          <button type="submit" class="btn btn-primary" :disabled="profileLoading">
            {{ profileLoading ? 'Guardando…' : 'Guardar datos personales' }}
          </button>
        </form>
      </section>

      <section class="profile-card">
        <h2>🩺 Ficha médica</h2>
        <p class="section-desc">Para quien te atienda en una emergencia. Va en el correo de alerta SOS y se muestra en tu iPhone y tu reloj.</p>

        <div v-if="medicalToast" class="toast success">{{ medicalToast }}</div>
        <div v-if="medicalError" class="toast error">{{ medicalError }}</div>

        <form class="profile-form" @submit.prevent="saveMedical">
          <div class="form-group">
            <label class="form-label">Tipo de sangre</label>
            <div class="blood-grid">
              <button
                v-for="t in BLOOD_TYPES" :key="t" type="button"
                class="blood-chip" :class="{ active: bloodType === t }"
                @click="bloodType = bloodType === t ? '' : t"
              >{{ t }}</button>
            </div>
          </div>

          <div class="form-group">
            <div class="allergies-head">
              <label class="form-label">Alergias y condiciones médicas</label>
              <button type="button" class="add-btn" title="Agregar alergia o condición" @click="addAllergy">+</button>
            </div>
            <p v-if="!allergies.length" class="hint-text">Ninguna registrada. Toca + para agregar.</p>
            <div v-for="(item, i) in allergies" :key="i" class="allergy-row">
              <input v-model="allergies[i]" type="text" class="form-input" maxlength="80"
                     placeholder="Ej. Penicilina, asma, diabetes…" @keydown.enter.prevent="addAllergy" />
              <button type="button" class="remove-btn" title="Quitar" @click="removeAllergy(i)">−</button>
            </div>
            <p v-if="allergiesTooLong" class="hint-text error-text">Es demasiado texto (máximo 500 caracteres en total).</p>
          </div>

          <button type="submit" class="btn btn-primary" :disabled="medicalLoading || allergiesTooLong">
            {{ medicalLoading ? 'Guardando…' : 'Guardar ficha médica' }}
          </button>
        </form>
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
.page-content {
  padding: var(--space-8);
  max-width: 640px;
  margin: 0 auto; /* tarjetas centradas en el área de la derecha */
  display: flex;
  flex-direction: column;
  gap: var(--space-6);
}
.profile-card {
  background: var(--glass-bg); border: 1px solid var(--glass-border);
  border-radius: var(--radius-xl); padding: var(--space-8);
}
.profile-card h2 { font-size: 1.15rem; font-weight: 700; margin-bottom: var(--space-2); }
.section-desc { color: var(--text-secondary); font-size: 0.9rem; margin-bottom: var(--space-5); line-height: 1.6; }
.profile-form { display: flex; flex-direction: column; gap: var(--space-4); }
.form-row { display: flex; gap: var(--space-4); flex-wrap: wrap; }
.flex-1 { flex: 1; min-width: 140px; }
.toast {
  padding: var(--space-3) var(--space-4);
  border-radius: var(--radius-md);
  margin-bottom: var(--space-4);
  font-size: 0.9rem;
}
.toast.success {
  background: rgba(159,211,45,0.12);
  border: 1px solid rgba(159,211,45,0.35);
  color: var(--brand-lime);
}
.toast.error {
  background: rgba(239,68,68,0.1);
  border: 1px solid rgba(239,68,68,0.25);
  color: #fca5a5;
}
.saved-card {
  display: flex; flex-direction: column; gap: var(--space-1);
  padding: var(--space-4); margin-bottom: var(--space-4);
  background: rgba(29,93,110,0.15); border: 1px solid rgba(29,93,110,0.35);
  border-radius: var(--radius-md); font-weight: 600;
}
.saved-card-label { font-size: 0.75rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; }
.checkbox-row {
  display: flex; align-items: flex-start; gap: var(--space-3);
  color: var(--text-secondary); font-size: 0.9rem; cursor: pointer;
}
.hint-text { margin-top: var(--space-2); font-size: 0.8rem; color: var(--text-muted); }
.card-brand-hint { display: block; margin-top: 0.35rem; font-size: 0.75rem; font-weight: 700; color: var(--text-muted); }
.card-brand-hint[data-brand="visa"] { color: #4F7DF3; }
.card-brand-hint[data-brand="mastercard"] { color: #F79E1B; }
.card-brand-hint[data-brand="amex"] { color: #2E9BD6; }
.card-brand-hint[data-brand="discover"] { color: #FF6000; }
.profile-hero { display: flex; align-items: center; gap: var(--space-6); }
.profile-photo {
  width: 96px; height: 96px; border-radius: 50%; flex-shrink: 0; overflow: hidden;
  display: flex; align-items: center; justify-content: center;
  background: var(--brand-lime); color: #10140A; font-size: 2rem; font-weight: 900;
  border: 3px solid rgba(159,211,45,0.5);
}
.profile-photo img { width: 100%; height: 100%; object-fit: cover; }
.hero-name { margin-bottom: 0.15rem; }
.hint-text { font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem; }
.error-text { color: #FCA5A5; }
.blood-grid { display: flex; flex-wrap: wrap; gap: 0.5rem; }
.blood-chip {
  min-width: 56px; padding: 0.55rem 0.9rem; border-radius: 999px; cursor: pointer; font-weight: 800;
  background: var(--glass-bg); border: 1px solid var(--glass-border); color: var(--text-primary);
}
.blood-chip.active { background: #E53935; border-color: #E53935; color: #fff; }
.allergies-head { display: flex; align-items: center; justify-content: space-between; }
.add-btn, .remove-btn {
  width: 34px; height: 34px; border-radius: 50%; border: none; cursor: pointer;
  font-size: 1.3rem; font-weight: 900; line-height: 1; flex-shrink: 0;
}
.add-btn { background: var(--brand-lime); color: #10140A; }
.remove-btn { background: rgba(239,68,68,0.15); color: #F87171; }
.allergy-row { display: flex; align-items: center; gap: 0.5rem; margin-top: 0.5rem; }
@media (max-width: 640px) { .profile-hero { flex-direction: column; text-align: center; } }
</style>
