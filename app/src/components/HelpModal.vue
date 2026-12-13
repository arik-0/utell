<template>
  <div v-if="modelValue" class="help-overlay" @click.self="close" role="dialog" aria-modal="true" aria-labelledby="help-modal-title">
    <div class="help-modal">
      <header class="help-header">
        <div class="help-header-title">
          <img src="/img/ayuda.svg" alt="Ayuda en línea" class="help-header-icon" />
          <div>
            <h2 id="help-modal-title">Ayuda en Línea — U-Tell</h2>
            <p class="help-subtitle">Guía rápida interactiva sobre módulos y flujos principales</p>
          </div>
        </div>
        <button type="button" class="help-close-btn" @click="close" aria-label="Cerrar ayuda">✕</button>
      </header>

      <div class="help-search-wrap">
        <input
          v-model="query"
          type="search"
          class="help-search-input"
          placeholder="Buscar por tema (ej. experiencia, mensaje, tablero, backup, permisos)..."
        />
      </div>

      <div class="help-body">
        <div v-if="filteredSections.length === 0" class="help-empty">
          No se encontraron temas que coincidan con "{{ query }}".
        </div>

        <article v-for="sec in filteredSections" :key="sec.id" class="help-card">
          <button type="button" class="help-card-toggle" @click="toggleSection(sec.id)">
            <span class="help-card-title">{{ sec.title }}</span>
            <span class="help-card-arrow">{{ openId === sec.id ? '▼' : '▶' }}</span>
          </button>
          <div v-if="openId === sec.id || query.trim() !== ''" class="help-card-content">
            <p class="help-card-summary">{{ sec.summary }}</p>
            <ul class="help-card-steps">
              <li v-for="(step, idx) in sec.steps" :key="idx">{{ step }}</li>
            </ul>
          </div>
        </article>
      </div>

      <footer class="help-footer">
        <span>Plataforma U-Tell • Orientación Universitaria (D02 Ayuda en Línea)</span>
        <button type="button" class="btn btn-primary btn-sm" @click="close">Entendido</button>
      </footer>
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'

defineProps({
  modelValue: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['update:modelValue'])

const query = ref('')
const openId = ref('core1')

const sections = [
  {
    id: 'perfiles',
    title: '1. Primeros Pasos, Registro y Perfiles',
    summary: 'Cada cuenta posee capacidades diferenciadas según su rol y perfil académico verificado.',
    steps: [
      'Postulante / Aspirante: puede explorar muros, publicar Consultas vocacionales, responder y usar Mensajes Directos con miembros habilitados.',
      'Estudiante, Graduado y Docente: habilitados para publicar Experiencias calificadas (1 a 5 estrellas en Clima, Infraestructura y Nivel Académico).',
      'Institución / Universidad: publica consultas y avisos oficiales con insignia verificada y accede al Tablero Ejecutivo BI.',
      'Confirmación de cuenta y recuperación: las altas nuevas confirman su correo con código OTP de 6 dígitos; para recuperar clave se valida correo y fecha de nacimiento.'
    ]
  },
  {
    id: 'core1',
    title: '2. CORE 1 — Publicaciones, Feed Strategy y Respuestas',
    summary: 'Crea reseñas estructuradas o dudas abiertas y filtra el muro comunitario en tiempo real.',
    steps: [
      'En Feed (/feed), alterna entre "Para Ti" (afinidad académica e interacciones) y "Tu Red" (amigos aceptados y pares universitarios).',
      'Usa el panel de Filtros para acotar por Tipo (Experiencia o Consulta), Universidad, Sede, Carrera y criterio de ordenamiento.',
      'Ingresa al detalle de cualquier publicación (/post/:id) para leer el hilo completo, responder o reaccionar con Me gusta.'
    ]
  },
  {
    id: 'core2',
    title: '3. CORE 2 — Mensajería Privada Directa y Privacidad',
    summary: 'Comunicación 1 a 1 regulada por Vínculo Habilitante y borrado lógico unilateral.',
    steps: [
      'Desde Mensajes (/mensajes) o el perfil de un contacto puedes iniciar un chat directo si son amigos aceptados o si tu perfil es Postulante/Institución.',
      'Al abrir una conversación, los mensajes recibidos se marcan automáticamente como leídos registrando su fecha y hora de lectura.',
      'La acción "Eliminar para mí" oculta el mensaje exclusivamente en tu vista sin borrarlo para el otro participante.'
    ]
  },
  {
    id: 'bi',
    title: '4. Tablero Ejecutivo BI y Exportación CSV / PDF',
    summary: 'Analítica multinivel en 3 niveles (Drill-Down) para autoridades, docentes y staff.',
    steps: [
      'Nivel 1 (Global): KPIs generales, gráfico comparativo por dimensión y ranking semaforizado (VERDE >= 4.50, AMARILLO 3.50-4.49, ROJO < 3.50).',
      'Nivel 2 (Universidad) y Nivel 3 (Carrera en Sede): haz clic en una fila para descender hasta las reseñas reales que explican el puntaje.',
      'Exporta cualquier nivel visible a CSV UTF-8 o PDF nativo imprimible desde los botones superiores.'
    ]
  },
  {
    id: 'moderacion',
    title: '5. Moderación, Seguridad RBAC Composite, Auditoría y Backups',
    summary: 'Consola de gobierno (/moderacion) para Staff autorizado.',
    steps: [
      'Moderador: accede a Moderación de Publicaciones (cerrar, dar de baja lógica, reactivar) y consulta de Auditoría.',
      'Administrador y Dueño: gestionan Usuarios, Árbol de Grupos y Permisos Composite, Catálogos ABM, Recomposición de estado previo desde Auditoría y descarga de Backup SQL con huella SHA-256.'
    ]
  }
]

const filteredSections = computed(() => {
  const q = query.value.trim().toLowerCase()
  if (!q) return sections
  return sections.filter(s =>
    s.title.toLowerCase().includes(q)
    || s.summary.toLowerCase().includes(q)
    || s.steps.some(st => st.toLowerCase().includes(q))
  )
})

const toggleSection = (id) => {
  openId.value = openId.value === id ? '' : id
}

const close = () => {
  emit('update:modelValue', false)
}
</script>

<style scoped>
.help-overlay {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.58);
  backdrop-filter: blur(4px);
  z-index: 2000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
}

.help-modal {
  width: 100%;
  max-width: 720px;
  max-height: 88vh;
  background: var(--bg-card);
  color: var(--text-primary);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-lg);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.help-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 16px 20px;
  border-bottom: 1px solid var(--border-light);
  background: var(--bg-subtle);
}

.help-header-title {
  display: flex;
  align-items: center;
  gap: 12px;
}

.help-header-icon {
  width: 28px;
  height: 28px;
  object-fit: contain;
}

.help-header h2 {
  margin: 0;
  font-size: 1.05rem;
  color: var(--text-strong);
}

.help-subtitle {
  margin: 2px 0 0;
  font-size: 0.78rem;
  color: var(--text-muted);
}

.help-close-btn {
  border: 1px solid var(--border-light);
  background: var(--bg-card);
  color: var(--text-primary);
  width: 32px;
  height: 32px;
  border-radius: var(--radius-sm);
  cursor: pointer;
  font-size: 0.9rem;
}

.help-search-wrap {
  padding: 12px 20px;
  border-bottom: 1px solid var(--border-light);
}

.help-search-input {
  width: 100%;
  padding: 9px 12px;
  border-radius: var(--radius-sm);
  border: 1px solid var(--border-light);
  background: var(--bg-subtle);
  color: var(--text-primary);
  font-size: 0.88rem;
}

.help-body {
  padding: 14px 20px;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.help-card {
  border: 1px solid var(--border-light);
  border-radius: var(--radius-md);
  background: var(--bg-subtle);
  overflow: hidden;
}

.help-card-toggle {
  width: 100%;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  padding: 12px 14px;
  background: transparent;
  border: none;
  color: var(--text-strong);
  font-weight: 700;
  font-size: 0.9rem;
  text-align: left;
  cursor: pointer;
}

.help-card-arrow {
  font-size: 0.72rem;
  color: var(--primary);
}

.help-card-content {
  padding: 0 14px 14px;
  border-top: 1px dashed var(--border-light);
}

.help-card-summary {
  margin: 10px 0 8px;
  font-size: 0.83rem;
  color: var(--text-secondary);
}

.help-card-steps {
  margin: 0;
  padding-left: 18px;
  display: flex;
  flex-direction: column;
  gap: 6px;
  font-size: 0.82rem;
  color: var(--text-primary);
}

.help-empty {
  text-align: center;
  padding: 24px;
  color: var(--text-muted);
  font-size: 0.88rem;
}

.help-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 12px 20px;
  border-top: 1px solid var(--border-light);
  background: var(--bg-subtle);
  font-size: 0.75rem;
  color: var(--text-muted);
}
</style>
