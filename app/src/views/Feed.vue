<template>
  <div class="page-container feed-page">
    <!-- Sticky Glass Header -->
    <header class="feed-header" :class="{ 'is-scrolled': isScrolled }">
      <div class="header-top">
        <div class="logo-container">
          <img src="/img/logo.png" alt="U-Tell" class="header-logo" />
          <span class="logo-text">U-Tell</span>
        </div>
        <div class="header-actions">
          <button class="icon-btn" @click="themeStore.toggle()" :title="themeStore.isDark ? 'Activar modo claro' : 'Activar modo oscuro'" aria-label="Cambiar tema">
            <svg v-if="themeStore.isDark" xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
            <svg v-else xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
          </button>
          <button class="icon-btn" @click="showSearch = !showSearch" aria-label="Buscar">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          </button>
          <router-link to="/mensajes" class="icon-btn" aria-label="Mensajes">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
          </router-link>
        </div>
      </div>

      <!-- Expandable Search Bar -->
      <transition name="slide-fade">
        <div v-if="showSearch" class="search-wrap">
          <div class="search-input-box">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" v-model="searchQuery" placeholder="Buscar por tema, carrera o universidad..." autofocus />
            <button v-if="searchQuery" @click="searchQuery = ''" class="clear-search">✕</button>
          </div>
        </div>
      </transition>

      <!-- Segmented Control Tabs -->
      <div class="tabs-container">
        <button class="tab-btn" :class="{ active: activeTab === 'parati' }" @click="switchTab('parati')">
          <span>Para ti</span>
        </button>
        <button class="tab-btn" :class="{ active: activeTab === 'tured' }" @click="switchTab('tured')">
          <span>Tu red</span>
        </button>
      </div>

      <!-- Quick Type Filter Chips -->
      <div class="filter-chips">
        <button 
          class="chip-btn" 
          :class="{ active: filterType === 'todos' }" 
          @click="filterType = 'todos'"
        >
          <span>Todos</span>
        </button>
        <button 
          class="chip-btn" 
          :class="{ active: filterType === 'Consulta' }" 
          @click="filterType = 'Consulta'"
        >
          <span class="type-dot type-dot-consulta"></span>
          <span>Consultas</span>
        </button>
        <button 
          class="chip-btn" 
          :class="{ active: filterType === 'Experiencia' }" 
          @click="filterType = 'Experiencia'"
        >
          <span class="type-dot type-dot-experiencia"></span>
          <span>Experiencias</span>
        </button>
        <button
          class="chip-btn filter-toggle-chip"
          :class="{ active: showAdvancedFilters || activeFiltersCount > 0 }"
          @click="showAdvancedFilters = !showAdvancedFilters"
        >
          <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
          <span>Filtros</span>
          <span v-if="activeFiltersCount > 0" class="filter-count-pill">{{ activeFiltersCount }}</span>
        </button>
      </div>

      <!-- Expandable Advanced Filters Panel -->
      <transition name="slide-fade">
        <div v-if="showAdvancedFilters" class="advanced-filters-panel">
          <div class="filters-grid">
            <div class="filter-field">
              <label>Universidad</label>
              <select v-model="selectedUniversidad" @change="selectedSede = ''" class="filter-select">
                <option value="">Todas las universidades</option>
                <option v-for="uni in universidadOptions" :key="uni.id" :value="uni.id">
                  {{ uni.nombre }}
                </option>
              </select>
            </div>

            <div class="filter-field">
              <label>Sede</label>
              <select v-model="selectedSede" class="filter-select">
                <option value="">Todas las sedes</option>
                <option v-for="sede in sedeOptions" :key="sede.id" :value="sede.id">
                  {{ sede.nombre }}
                </option>
              </select>
            </div>

            <div class="filter-field">
              <label>Carrera</label>
              <select v-model="selectedCarrera" class="filter-select">
                <option value="">Todas las carreras</option>
                <option v-for="car in carreraOptions" :key="car.id" :value="car.id">
                  {{ car.nombre }}
                </option>
              </select>
            </div>

            <div class="filter-field">
              <label>Ordenar por</label>
              <select v-model="sortBy" class="filter-select">
                <option value="relevancia">Afinidad / Relevancia</option>
                <option value="recientes">Más recientes</option>
                <option value="likes">Más valoradas (Likes)</option>
                <option value="comentarios">Más comentadas</option>
                <option value="puntaje">Mejor puntaje</option>
              </select>
            </div>
          </div>

          <div class="filters-footer">
            <span class="filters-summary">
              Mostrando <strong>{{ filteredPosts.length }}</strong> de <strong>{{ posts.length }}</strong> publicaciones
            </span>
            <button
              v-if="activeFiltersCount > 0 || searchQuery.trim() || filterType !== 'todos'"
              type="button"
              class="clear-filters-btn"
              @click="resetFilters"
            >
              Limpiar filtros
            </button>
          </div>
        </div>
      </transition>
    </header>

    <!-- Feed Content -->
    <div class="feed-content">
      <!-- Loading Skeleton -->
      <div v-if="isLoading" class="skeleton-container">
        <div v-for="n in 3" :key="n" class="skeleton-card">
          <div class="skeleton-header">
            <div class="skeleton-avatar"></div>
            <div class="skeleton-meta">
              <div class="skeleton-line short"></div>
              <div class="skeleton-line tiny"></div>
            </div>
          </div>
          <div class="skeleton-body">
            <div class="skeleton-line medium"></div>
            <div class="skeleton-line full"></div>
            <div class="skeleton-line three-quarters"></div>
          </div>
        </div>
      </div>

      <!-- Empty State -->
      <div v-else-if="filteredPosts.length === 0" class="empty-state-wrap">
        <EmptyState
          :icon="activeTab === 'tured' ? 'users' : 'post'"
          :title="hasActiveFilters && posts.length > 0 ? 'Sin coincidencias para estos filtros' : (activeTab === 'tured' ? 'Tu red está vacía' : 'Sin publicaciones')"
          :subtitle="hasActiveFilters && posts.length > 0 ? 'Prueba ampliando la universidad, sede, carrera o limpiando la búsqueda.' : (activeTab === 'tured' ? 'Conecta con otros estudiantes para ver sus consultas y experiencias en este espacio.' : 'No encontramos publicaciones para mostrar en este momento.')"
          :buttonText="hasActiveFilters && posts.length > 0 ? 'Limpiar filtros' : ''"
          @action="resetFilters"
        />
      </div>

      <!-- Posts Feed List -->
      <div v-else class="posts-list">
        <article
          v-for="(post, index) in filteredPosts"
          :key="post.idPublicacion"
          class="post-card animate-fadein-up"
          :style="{ animationDelay: `${index * 0.04}s` }"
          @click="goToPost(post.idPublicacion)"
        >
          <!-- Post Author Header -->
          <div class="post-header">
            <router-link :to="`/perfil/${post.idUsuario}`" class="avatar-wrap" @click.stop>
              <img :src="getProfilePic(post.fotoPerfil)" alt="Avatar" class="avatar" />
            </router-link>
            <div class="post-meta">
              <div class="meta-primary">
                <router-link :to="`/perfil/${post.idUsuario}`" class="user-name clickable-author" @click.stop>
                  {{ post.nombre }} {{ post.apellido }}
                </router-link>
                <span v-if="post.tipoPublicacion" class="type-badge" :class="post.tipoPublicacion === 'Consulta' ? 'badge-consulta' : 'badge-xp'">
                  <span class="type-dot" :class="post.tipoPublicacion === 'Consulta' ? 'type-dot-consulta' : 'type-dot-experiencia'"></span>
                  {{ post.tipoPublicacion }}
                </span>
              </div>
              <div class="meta-secondary">
                <span class="post-time">{{ timeAgo(post.fecha, post.hora) }}</span>
                <router-link 
                  v-if="post.nombreUniversidad && post.idUniversidad" 
                  :to="`/universidad/${post.idUniversidad}`" 
                  class="uni-tag" 
                  @click.stop
                >
                  <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                  <span>{{ post.nombreUniversidad }}</span>
                </router-link>
                <span v-else-if="post.nombreUniversidad" class="uni-tag">
                  <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                  <span>{{ post.nombreUniversidad }}</span>
                </span>
                <span v-if="post.nombreSede" class="uni-tag sede-tag" :title="`Sede: ${post.nombreSede}`">
                  <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                  <span>{{ post.nombreSede }}</span>
                </span>
                <span v-if="post.nombreCarrera" class="uni-tag carrera-tag" :title="`Carrera: ${post.nombreCarrera}`">
                  <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                  <span>{{ post.nombreCarrera }}</span>
                </span>
              </div>
            </div>
          </div>

          <!-- Post Main Text -->
          <div class="post-body">
            <h3 v-if="post.titulo" class="post-title">{{ post.titulo }}</h3>
            <p class="post-text">{{ parsePostContent(post.texto).text }}</p>
            <div v-if="parsePostContent(post.texto).image" class="post-image-attachment">
              <img :src="parsePostContent(post.texto).image" alt="Imagen adjunta" loading="lazy" />
            </div>
          </div>

          <!-- Post Footer & Engagement -->
          <div class="post-footer">
            <button class="action-btn like-btn" @click.stop="toggleLike(post)" :class="{ liked: post.hasLiked > 0 }">
              <div class="icon-wrap">
                <svg class="heart-icon" xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" :fill="post.hasLiked > 0 ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
              </div>
              <span class="count">{{ post.likes || 0 }}</span>
            </button>

            <button class="action-btn comment-btn" @click.stop="goToPost(post.idPublicacion)">
              <div class="icon-wrap">
                <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
              </div>
              <span class="count">{{ post.cantidadRespuestas || 0 }}</span>
            </button>

            <button class="action-btn share-btn" @click.stop="sharePost(post)" aria-label="Compartir">
              <div class="icon-wrap">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
              </div>
            </button>
          </div>
        </article>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../store/auth'
import { useToastStore } from '../store/toast'
import { useThemeStore } from '../store/theme'
import { timeAgo, getProfilePic, parsePostContent } from '../utils'
import api from '../api'
import EmptyState from '../components/EmptyState.vue'

const router     = useRouter()
const authStore  = useAuthStore()
const toastStore = useToastStore()
const themeStore = useThemeStore()

const posts       = ref([])
const isLoading   = ref(true)
const activeTab   = ref('parati')
const filterType  = ref('todos')
const showSearch  = ref(false)
const searchQuery = ref('')
const isScrolled  = ref(false)

const showAdvancedFilters = ref(false)
const selectedUniversidad = ref('')
const selectedSede        = ref('')
const selectedCarrera     = ref('')
const sortBy              = ref('relevancia')

const catalogUnis     = ref([])
const catalogSedes    = ref([])
const catalogCarreras = ref([])

const fetchCatalogFilters = async () => {
  try {
    const [rUni, rSede, rCar] = await Promise.allSettled([
      api.get('/universidades'),
      api.get('/sedes'),
      api.get('/carreras')
    ])
    if (rUni.status === 'fulfilled' && Array.isArray(rUni.value.data)) {
      catalogUnis.value = rUni.value.data
    }
    if (rSede.status === 'fulfilled' && Array.isArray(rSede.value.data)) {
      catalogSedes.value = rSede.value.data
    }
    if (rCar.status === 'fulfilled' && Array.isArray(rCar.value.data)) {
      catalogCarreras.value = rCar.value.data
    }
  } catch (_) {}
}

const universidadOptions = computed(() => {
  if (catalogUnis.value.length > 0) {
    return catalogUnis.value
      .filter(u => !u.estado || u.estado === 'activo')
      .map(u => ({ id: String(u.idUniversidad), nombre: u.nombre }))
  }
  const map = new Map()
  posts.value.forEach(p => {
    if (p.idUniversidad && p.nombreUniversidad) {
      map.set(String(p.idUniversidad), p.nombreUniversidad)
    }
  })
  return Array.from(map, ([id, nombre]) => ({ id, nombre })).sort((a, b) => a.nombre.localeCompare(b.nombre))
})

const sedeOptions = computed(() => {
  let base = catalogSedes.value
  if (base.length > 0) {
    if (selectedUniversidad.value) {
      base = base.filter(s => String(s.idUniversidad) === String(selectedUniversidad.value))
    }
    return base
      .filter(s => !s.estado || s.estado === 'activo')
      .map(s => ({
        id: String(s.idSede),
        nombre: !selectedUniversidad.value && s.nombreUniversidad ? `${s.nombre} (${s.nombreUniversidad})` : s.nombre
      }))
  }
  const map = new Map()
  posts.value.forEach(p => {
    if (p.idSede && p.nombreSede && (!selectedUniversidad.value || String(p.idUniversidad) === String(selectedUniversidad.value))) {
      map.set(String(p.idSede), p.nombreSede)
    }
  })
  return Array.from(map, ([id, nombre]) => ({ id, nombre })).sort((a, b) => a.nombre.localeCompare(b.nombre))
})

const carreraOptions = computed(() => {
  if (catalogCarreras.value.length > 0) {
    return catalogCarreras.value.map(c => ({ id: String(c.idCarrera), nombre: c.nombre }))
  }
  const map = new Map()
  posts.value.forEach(p => {
    if (p.idCarrera && p.nombreCarrera) {
      map.set(String(p.idCarrera), p.nombreCarrera)
    }
  })
  return Array.from(map, ([id, nombre]) => ({ id, nombre })).sort((a, b) => a.nombre.localeCompare(b.nombre))
})

const activeFiltersCount = computed(() => {
  let count = 0
  if (selectedUniversidad.value) count++
  if (selectedSede.value) count++
  if (selectedCarrera.value) count++
  if (sortBy.value !== 'relevancia') count++
  return count
})

const hasActiveFilters = computed(() => {
  return activeFiltersCount.value > 0 || filterType.value !== 'todos' || searchQuery.value.trim() !== ''
})

const resetFilters = () => {
  filterType.value          = 'todos'
  searchQuery.value         = ''
  selectedUniversidad.value = ''
  selectedSede.value        = ''
  selectedCarrera.value     = ''
  sortBy.value              = 'relevancia'
}

const getPostAvgScore = (p) => {
  const vals = [p.puntuacionAcademica, p.puntuacionClima, p.puntuacionInfraestructura]
    .map(v => Number(v))
    .filter(v => !isNaN(v) && v > 0)
  if (vals.length === 0) return 0
  return vals.reduce((acc, v) => acc + v, 0) / vals.length
}

const handleScroll = () => {
  isScrolled.value = (window.scrollY || document.documentElement.scrollTop || 0) > 8
}

const fetchFeed = async () => {
  isLoading.value = true
  try {
    const userId   = authStore.user?.idUsuario || 0
    const endpoint = activeTab.value === 'parati' ? '/parati' : '/tured'
    const res      = await api.get(`${endpoint}?idUsuario=${userId}`)
    posts.value    = Array.isArray(res.data) ? res.data : []
    
    // Si el algoritmo de recomendación devuelve vacío (sin afinidad aún o error silencioso), mostrar consultas globales
    if (activeTab.value === 'parati' && posts.value.length === 0) {
      const fallback = await api.get(`/consultas`)
      if (Array.isArray(fallback.data) && fallback.data.length > 0) {
        posts.value = fallback.data
      }
    }
  } catch (error) {
    console.error('Error loading feed:', error)
    try {
      const fallback = await api.get(`/consultas`)
      posts.value = Array.isArray(fallback.data) ? fallback.data : []
    } catch (_) {
      posts.value = []
    }
  } finally {
    isLoading.value = false
  }
}

watch(() => authStore.user, () => {
  fetchFeed()
})

const switchTab = (tab) => {
  if (activeTab.value === tab) return
  activeTab.value = tab
  fetchFeed()
}

const filteredPosts = computed(() => {
  let list = posts.value

  if (filterType.value !== 'todos') {
    list = list.filter(p => p.tipoPublicacion === filterType.value)
  }

  if (selectedUniversidad.value) {
    list = list.filter(p => String(p.idUniversidad || '') === String(selectedUniversidad.value))
  }

  if (selectedSede.value) {
    list = list.filter(p => String(p.idSede || '') === String(selectedSede.value))
  }

  if (selectedCarrera.value) {
    list = list.filter(p => String(p.idCarrera || '') === String(selectedCarrera.value))
  }

  if (searchQuery.value.trim()) {
    const q = searchQuery.value.toLowerCase()
    list = list.filter(p =>
      (p.titulo && p.titulo.toLowerCase().includes(q)) ||
      (p.texto && p.texto.toLowerCase().includes(q)) ||
      (p.nombre && p.nombre.toLowerCase().includes(q)) ||
      (p.apellido && p.apellido.toLowerCase().includes(q)) ||
      (p.nombreUniversidad && p.nombreUniversidad.toLowerCase().includes(q)) ||
      (p.nombreSede && p.nombreSede.toLowerCase().includes(q)) ||
      (p.nombreCarrera && p.nombreCarrera.toLowerCase().includes(q))
    )
  }

  const result = [...list]
  if (sortBy.value === 'recientes') {
    result.sort((a, b) => `${b.fecha || ''} ${b.hora || ''}`.localeCompare(`${a.fecha || ''} ${a.hora || ''}`))
  } else if (sortBy.value === 'likes') {
    result.sort((a, b) => Number(b.likes || 0) - Number(a.likes || 0))
  } else if (sortBy.value === 'comentarios') {
    result.sort((a, b) => Number(b.cantidadRespuestas || 0) - Number(a.cantidadRespuestas || 0))
  } else if (sortBy.value === 'puntaje') {
    result.sort((a, b) => getPostAvgScore(b) - getPostAvgScore(a))
  }
  return result
})

const goToPost = (id) => {
  if (id) router.push(`/post/${id}`)
}

const toggleLike = async (post) => {
  if (!authStore.user) return

  const originalLiked = post.hasLiked
  const originalLikes = post.likes

  // Optimistic update
  post.hasLiked = originalLiked > 0 ? 0 : 1
  post.likes    = originalLiked > 0 ? Math.max(0, post.likes - 1) : (post.likes + 1)

  try {
    const fd = new FormData()
    fd.append('idUsuario', authStore.user.idUsuario)
    const res = await api.post(`/publicacion/${post.idPublicacion}/like`, fd)
    if (res.data && res.data.totalLikes !== undefined) {
      post.likes    = res.data.totalLikes
      post.hasLiked = res.data.likedByUser ? 1 : 0
    }
  } catch (error) {
    console.error('Error toggling like:', error)
    post.hasLiked = originalLiked
    post.likes    = originalLikes
  }
}

const sharePost = async (post) => {
  const shareUrl = window.location.origin + `/post/${post.idPublicacion}`
  if (navigator.share) {
    try {
      await navigator.share({
        title: post.titulo || 'Publicación en U-Tell',
        text: post.texto,
        url: shareUrl
      })
      return
    } catch (_) {}
  }

  // Fallback: Copy to clipboard
  try {
    await navigator.clipboard.writeText(shareUrl)
    toastStore.success('Enlace de la publicación copiado al portapapeles.', 2500)
  } catch (_) {
    toastStore.info(`Enlace: ${shareUrl}`, 4000)
  }
}

onMounted(() => {
  fetchFeed()
  fetchCatalogFilters()
  window.addEventListener('scroll', handleScroll, { passive: true })
})

onUnmounted(() => {
  window.removeEventListener('scroll', handleScroll)
})

</script>

<style scoped>
.feed-page {
  padding: 0;
  padding-bottom: 84px;
  background-color: var(--bg-main);
  overflow: visible;
}

/* Header */
.feed-header {
  background: var(--bg-glass);
  backdrop-filter: blur(20px);
  -webkit-backdrop-filter: blur(20px);
  position: sticky;
  top: 0;
  z-index: 100;
  border-bottom: 1px solid var(--border-light);
  padding-top: env(safe-area-inset-top, 0px);
  transition: all var(--duration-fast) var(--ease-out);
}

.feed-header.is-scrolled {
  background: var(--bg-glass);
  box-shadow: var(--shadow-sm);
  border-bottom-color: var(--border-light);
}

@media (min-width: 768px) {
  .feed-header {
    top: 16px;
    border-radius: var(--radius-lg);
    border: 1px solid var(--border-light);
    margin-bottom: 14px;
    box-shadow: var(--shadow-xs);
  }

  .feed-content {
    padding: 0;
  }
}

@media (min-width: 1280px) {
  .feed-header {
    top: 20px;
    margin-bottom: 16px;
  }
}

.header-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 10px 16px 8px;
}

.logo-container {
  display: flex;
  align-items: center;
  gap: 8px;
}

.header-logo {
  height: 26px;
  width: auto;
}

.logo-text {
  font-family: var(--font-family);
  font-size: 19px;
  font-weight: 800;
  color: var(--text-strong);
  letter-spacing: -0.03em;
}

.header-actions {
  display: flex;
  gap: 4px;
}

/* Search Bar */
.search-wrap {
  padding: 0 16px 10px;
}

.search-input-box {
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--bg-subtle);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-full);
  padding: 8px 14px;
  color: var(--text-secondary);
}

.search-input-box input {
  flex: 1;
  border: none;
  background: transparent;
  outline: none;
  font-size: 13.5px;
  color: var(--text-strong);
  font-family: var(--font-body);
}

.search-input-box input::placeholder {
  color: var(--text-muted);
}

.clear-search {
  background: none;
  border: none;
  color: var(--text-muted);
  cursor: pointer;
  font-size: 12px;
}

.slide-fade-enter-active,
.slide-fade-leave-active {
  transition: all 0.2s var(--ease-out);
}
.slide-fade-enter-from,
.slide-fade-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

/* Tabs Segmented Control */
.tabs-container {
  display: flex;
  margin: 0 16px 10px;
  background-color: var(--bg-subtle);
  border-radius: var(--radius-full);
  padding: 3px;
}

.tab-btn {
  flex: 1;
  padding: 7px 16px;
  background: none;
  border: none;
  border-radius: var(--radius-full);
  font-family: var(--font-family);
  font-size: 13.5px;
  font-weight: 500;
  color: var(--text-secondary);
  cursor: pointer;
  transition: all var(--duration-normal) var(--ease-out);
}

.tab-btn.active {
  background-color: var(--bg-card);
  color: var(--text-strong);
  font-weight: 700;
  box-shadow: var(--shadow-xs);
}

/* Content */
.feed-content {
  padding: 12px 16px;
}

/* Skeleton Loading */
.skeleton-container {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.skeleton-card {
  background: var(--bg-card);
  border-radius: var(--radius-lg);
  padding: 16px;
  border: 1px solid var(--border-light);
}

.skeleton-header {
  display: flex;
  gap: 10px;
  margin-bottom: 14px;
}

.skeleton-avatar {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  background: var(--bg-subtle);
  animation: pulse 1.5s infinite;
}

.skeleton-meta {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 6px;
  justify-content: center;
}

.skeleton-body {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.skeleton-line {
  height: 12px;
  background: var(--bg-subtle);
  border-radius: 4px;
  animation: pulse 1.5s infinite;
}

.skeleton-line.tiny { width: 30%; }
.skeleton-line.short { width: 50%; }
.skeleton-line.medium { width: 70%; }
.skeleton-line.full { width: 100%; }
.skeleton-line.three-quarters { width: 85%; }

@keyframes pulse {
  0%, 100% { opacity: 0.6; }
  50% { opacity: 1; }
}

/* Post Cards */
.posts-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.post-card {
  background-color: var(--bg-card);
  border-radius: var(--radius-lg);
  padding: 16px;
  box-shadow: var(--shadow-sm);
  border: 1px solid var(--border-light);
  cursor: pointer;
  transition: transform var(--duration-fast) ease,
              box-shadow var(--duration-fast) ease,
              border-color var(--duration-fast) ease;
}

.post-card:hover {
  border-color: rgba(255, 107, 53, 0.25);
  box-shadow: var(--shadow-md);
}

.post-card:active {
  transform: scale(0.988);
  box-shadow: var(--shadow-xs);
}

.post-header {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin-bottom: 12px;
}

.avatar-wrap {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  padding: 1.5px;
  background: linear-gradient(135deg, var(--primary-light), var(--primary-ghost));
  flex-shrink: 0;
}

.avatar {
  width: 100%;
  height: 100%;
  border-radius: 50%;
  object-fit: cover;
}

.post-meta {
  flex: 1;
  min-width: 0;
}

.meta-primary {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.user-name {
  font-family: var(--font-family);
  font-weight: 700;
  font-size: 14.5px;
  color: var(--text-strong);
  letter-spacing: -0.01em;
}

.type-badge {
  font-size: 11px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: var(--radius-full);
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.badge-consulta {
  background-color: var(--accent-ghost);
  color: #B45309;
  border: 1px solid rgba(245, 158, 11, 0.2);
}

.badge-xp {
  background-color: var(--primary-ghost);
  color: var(--primary);
  border: 1px solid rgba(255, 107, 53, 0.2);
}

.meta-secondary {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 2px;
}

.post-time {
  font-size: 12px;
  color: var(--text-muted);
}

.uni-tag {
  font-size: 11px;
  font-weight: 500;
  padding: 1px 7px;
  border-radius: var(--radius-full);
  background-color: var(--bg-subtle);
  color: var(--text-secondary);
  max-width: 170px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

/* Post Body */
.post-title {
  font-size: 15.5px;
  font-weight: 700;
  color: var(--text-strong);
  margin-bottom: 5px;
  line-height: 1.35;
  letter-spacing: -0.01em;
  overflow-wrap: anywhere;
}

.post-text {
  font-size: 14px;
  line-height: 1.55;
  color: var(--text-body);
  margin-bottom: 12px;
  display: -webkit-box;
  -webkit-line-clamp: 4;
  -webkit-box-orient: vertical;
  overflow: hidden;
  overflow-wrap: anywhere;
}

/* Post Footer Actions */
.post-footer {
  display: flex;
  align-items: center;
  gap: 8px;
  padding-top: 10px;
  border-top: 1px solid var(--border-subtle);
}

.action-btn {
  display: flex;
  align-items: center;
  gap: 6px;
  cursor: pointer;
  background: var(--bg-subtle);
  border: none;
  border-radius: var(--radius-full);
  padding: 6px 12px;
  font-size: 12.5px;
  font-weight: 600;
  color: var(--text-secondary);
  transition: all var(--duration-fast) ease;
}

.action-btn:hover {
  background: var(--bg-muted);
  color: var(--text-strong);
}

.action-btn:active {
  transform: scale(0.92);
}

.action-btn.liked {
  background-color: var(--error-bg);
  color: var(--error);
}

.heart-icon {
  transition: transform 0.22s var(--ease-spring);
}

.action-btn.liked .heart-icon {
  transform: scale(1.18);
}

.share-btn {
  margin-left: auto;
  padding: 6px 9px;
}

/* Advanced Filters Panel */
.filter-chips {
  display: flex;
  gap: 6px;
  overflow-x: auto;
  flex-wrap: nowrap;
  padding: 4px 16px 10px;
  scrollbar-width: none;
  -webkit-overflow-scrolling: touch;
}

.filter-chips::-webkit-scrollbar {
  display: none;
}

.filter-chips .chip-btn {
  flex-shrink: 0;
}

.filter-toggle-chip {
  margin-left: auto;
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.filter-count-pill {
  background: rgba(255, 255, 255, 0.25);
  border-radius: 9999px;
  font-size: 10.5px;
  font-weight: 800;
  padding: 0 6px;
  line-height: 1.5;
}

.advanced-filters-panel {
  margin: 0 16px 12px;
  padding: 12px;
  background: var(--bg-card);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-xs);
}

.filters-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 10px;
}

@media (max-width: 480px) {
  .filters-grid {
    grid-template-columns: 1fr;
  }

  .advanced-filters-panel {
    margin: 0 12px 12px;
  }

  .uni-tag {
    max-width: 135px;
  }
}

@media (min-width: 768px) {
  .filters-grid {
    grid-template-columns: repeat(4, 1fr);
  }
}

.filter-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.filter-field label {
  font-size: 10.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.4px;
  color: var(--text-muted);
}

.filter-select {
  width: 100%;
  padding: 7px 10px;
  border-radius: var(--radius-sm);
  border: 1px solid var(--border-light);
  background: var(--bg-subtle);
  color: var(--text-strong);
  font-size: 12.5px;
  font-family: var(--font-body);
  outline: none;
  cursor: pointer;
}

.filter-select:focus {
  border-color: var(--primary);
}

.filters-footer {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  margin-top: 10px;
  padding-top: 8px;
  border-top: 1px solid var(--border-subtle);
}

.filters-summary {
  font-size: 12px;
  color: var(--text-secondary);
}

.clear-filters-btn {
  background: none;
  border: 1px solid var(--border-light);
  color: var(--primary);
  font-size: 11.5px;
  font-weight: 700;
  padding: 4px 10px;
  border-radius: var(--radius-full);
  cursor: pointer;
}

.clear-filters-btn:hover {
  background: var(--primary-ghost);
  border-color: var(--primary);
}
</style>
