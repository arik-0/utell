<template>
  <div class="post-detail-page">
    <!-- Sticky Glass Header -->
    <header class="detail-header">
      <button class="back-btn" @click="goBack" aria-label="Volver">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
      </button>
      <h2 class="header-title">Publicación</h2>
      <div class="header-right">
        <button class="icon-btn" @click="shareCurrentPost" aria-label="Compartir">
          <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
        </button>
      </div>
    </header>

    <!-- Loading state -->
    <div v-if="isLoadingPost" class="loading-state">
      <div class="spinner"></div>
      <p class="text-secondary text-sm mt-2">Cargando publicación...</p>
    </div>

    <!-- Content -->
    <div v-else-if="post" class="detail-content">
      <!-- Original Post Card -->
      <article class="original-post animate-fadein-up">
        <div class="post-header">
          <router-link :to="`/perfil/${post.idUsuario}`" class="avatar-wrap">
            <img :src="getProfilePic(post.fotoPerfil)" alt="Avatar" class="avatar" />
          </router-link>
          <div class="post-meta">
            <div class="meta-primary">
              <router-link :to="`/perfil/${post.idUsuario}`" class="user-name clickable-author">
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

        <div class="post-body">
          <h2 v-if="post.titulo" class="post-title">{{ post.titulo }}</h2>
          <p class="post-text">{{ parsePostContent(post.texto).text }}</p>
          <div v-if="parsePostContent(post.texto).image" class="post-image-attachment">
            <img :src="parsePostContent(post.texto).image" alt="Imagen adjunta" loading="lazy" />
          </div>
        </div>

        <div class="post-actions">
          <button class="action-btn like-btn" @click="toggleLike(post)" :class="{ liked: post.hasLiked > 0 }">
            <div class="icon-wrap">
              <svg class="heart-icon" xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" :fill="post.hasLiked > 0 ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
            </div>
            <span>{{ post.likes || 0 }} Me gusta</span>
          </button>
          <div class="action-btn comment-count">
            <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <span>{{ respuestas.length }} respuestas</span>
          </div>
          <template v-if="canManageItem(post.idUsuario)">
            <button class="action-btn" @click="openEditPostModal" style="margin-left:auto;">
              Editar
            </button>
            <button class="action-btn danger-action-btn" @click="deleteCurrentPost">
              Eliminar
            </button>
          </template>
        </div>
      </article>

      <!-- Edit Post Modal -->
      <div v-if="showEditPostModal" class="detail-modal-backdrop" @click.self="showEditPostModal = false">
        <div class="detail-modal-card">
          <h3 style="margin:0 0 12px; font-size:16px; font-weight:700;">Editar Publicación</h3>
          <form @submit.prevent="savePostEdit">
            <div style="margin-bottom:10px;">
              <label style="display:block; font-size:12px; font-weight:600; margin-bottom:4px;">Título</label>
              <input type="text" v-model="editPostForm.titulo" class="detail-edit-input" />
            </div>
            <div style="margin-bottom:12px;">
              <label style="display:block; font-size:12px; font-weight:600; margin-bottom:4px;">Texto</label>
              <textarea v-model="editPostForm.texto" rows="4" required class="detail-edit-input"></textarea>
            </div>
            <div v-if="post.tipoPublicacion === 'Experiencia'" style="display:grid; grid-template-columns:repeat(3,1fr); gap:8px; margin-bottom:12px;">
              <div>
                <label style="display:block; font-size:11px; font-weight:600;">Clima (1-5)</label>
                <input type="number" min="1" max="5" v-model.number="editPostForm.puntuacionClima" class="detail-edit-input" />
              </div>
              <div>
                <label style="display:block; font-size:11px; font-weight:600;">Infra (1-5)</label>
                <input type="number" min="1" max="5" v-model.number="editPostForm.puntuacionInfraestructura" class="detail-edit-input" />
              </div>
              <div>
                <label style="display:block; font-size:11px; font-weight:600;">Académica (1-5)</label>
                <input type="number" min="1" max="5" v-model.number="editPostForm.puntuacionAcademica" class="detail-edit-input" />
              </div>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:8px;">
              <button type="button" class="action-btn" @click="showEditPostModal = false">Cancelar</button>
              <button type="submit" class="action-btn primary-action-btn">Guardar Cambios</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Responses Section -->
      <section class="responses-section">
        <div class="section-header">
          <h3 class="section-title">
            <span>Comentarios</span>
            <span class="count-badge">{{ respuestas.length }}</span>
          </h3>
        </div>

        <div v-if="isLoadingRespuestas" class="loading-state compact">
          <div class="spinner"></div>
        </div>

        <div v-else-if="respuestas.length === 0" class="empty-responses-card">
          <div class="empty-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          </div>
          <p class="empty-title">Aún no hay respuestas</p>
          <p class="empty-sub">Sé el primero en compartir tu punto de vista con la comunidad.</p>
        </div>

        <div v-else class="responses-list">
          <div
            v-for="(res, index) in respuestas"
            :key="res.idRespuesta"
            class="response-card animate-fadein-up"
            :style="{ animationDelay: `${index * 0.04}s` }"
          >
            <router-link :to="`/perfil/${res.idUsuario}`" class="res-avatar-wrap">
              <img :src="getProfilePic(res.fotoPerfil)" alt="Avatar" class="res-avatar" />
            </router-link>
            <div class="res-bubble">
              <div class="res-header">
                <router-link :to="`/perfil/${res.idUsuario}`" class="res-user clickable-author">
                  {{ res.nombre }} {{ res.apellido }}
                </router-link>
                <div style="display:flex; align-items:center; gap:8px;">
                  <span class="res-time">{{ timeAgo(res.fecha, res.hora) }}</span>
                  <template v-if="canManageItem(res.idUsuario) && editingReplyId !== res.idRespuesta">
                    <button class="res-inline-btn" @click="startEditReply(res)" title="Editar respuesta" aria-label="Editar respuesta">
                      <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    </button>
                    <button class="res-inline-btn res-inline-danger" @click="deleteReply(res)" title="Eliminar respuesta" aria-label="Eliminar respuesta">
                      <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                    </button>
                  </template>
                </div>
              </div>
              <div v-if="editingReplyId === res.idRespuesta" style="margin-top:6px;">
                <input type="text" v-model="editReplyText" class="detail-edit-input" @keyup.enter="saveEditReply(res)" />
                <div style="display:flex; gap:6px; justify-content:flex-end; margin-top:6px;">
                  <button type="button" class="res-inline-btn" @click="editingReplyId = null">Cancelar</button>
                  <button type="button" class="res-inline-btn res-inline-primary" @click="saveEditReply(res)">Guardar</button>
                </div>
              </div>
              <p v-else class="res-text">{{ res.texto }}</p>
            </div>
          </div>
        </div>
      </section>
    </div>

    <!-- Error state -->
    <div v-else class="loading-state">
      <p class="text-secondary">No se pudo cargar la publicación.</p>
      <button class="btn btn-secondary mt-3" @click="fetchPost" style="width: auto;">Reintentar</button>
    </div>

    <!-- Modern Fixed Reply Bar -->
    <div class="reply-bar" v-if="post">
      <div class="reply-input-wrap">
        <input
          type="text"
          v-model="newReply"
          class="reply-input"
          placeholder="Escribe una respuesta..."
          @keyup.enter="submitReply"
          :disabled="isSubmitting"
        />
        <button
          class="send-btn"
          @click="submitReply"
          :disabled="!newReply.trim() || isSubmitting"
          aria-label="Enviar respuesta"
        >
          <svg v-if="!isSubmitting" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
          <div v-else class="btn-spinner"></div>
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, nextTick, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../store/auth'
import { useToastStore } from '../store/toast'
import { timeAgo, getProfilePic, parsePostContent } from '../utils'
import api from '../api'

const route      = useRoute()
const router     = useRouter()
const goBack = () => {
  if (window.history.length > 1) router.back()
  else router.push('/feed')
}
const authStore  = useAuthStore()
const toastStore = useToastStore()

const post                = ref(null)
const respuestas          = ref([])
const newReply            = ref('')
const isLoadingPost       = ref(true)
const isLoadingRespuestas = ref(true)
const isSubmitting        = ref(false)

const showEditPostModal   = ref(false)
const editPostForm        = ref({ titulo: '', texto: '', puntuacionClima: 5, puntuacionInfraestructura: 5, puntuacionAcademica: 5 })
const editingReplyId      = ref(null)
const editReplyText       = ref('')

const canManageItem = (ownerId) => {
  const user = authStore.user
  if (!user) return false
  const isOwner = Number(user.idUsuario) === Number(ownerId)
  return isOwner || authStore.isModeratorOrAdmin
}

const openEditPostModal = () => {
  if (!post.value) return
  editPostForm.value = {
    titulo: post.value.titulo || '',
    texto: post.value.texto || '',
    puntuacionClima: post.value.puntuacionClima ? Number(post.value.puntuacionClima) : 5,
    puntuacionInfraestructura: post.value.puntuacionInfraestructura ? Number(post.value.puntuacionInfraestructura) : 5,
    puntuacionAcademica: post.value.puntuacionAcademica ? Number(post.value.puntuacionAcademica) : 5
  }
  showEditPostModal.value = true
}

const savePostEdit = async () => {
  try {
    await api.put(`/publicaciones/${post.value.idPublicacion}`, editPostForm.value)
    toastStore.success('Publicación actualizada correctamente.')
    showEditPostModal.value = false
    await fetchPost()
  } catch (e) {
    toastStore.error(e?.response?.data?.mensaje || 'No se pudo actualizar la publicación.')
  }
}

const deleteCurrentPost = async () => {
  if (!confirm('¿Estás seguro de eliminar esta publicación?')) return
  try {
    await api.delete(`/publicaciones/${post.value.idPublicacion}`)
    toastStore.success('Publicación eliminada.')
    router.push('/feed')
  } catch (e) {
    toastStore.error(e?.response?.data?.mensaje || 'No se pudo eliminar la publicación.')
  }
}

const startEditReply = (res) => {
  editingReplyId.value = res.idRespuesta
  editReplyText.value  = res.texto || ''
}

const saveEditReply = async (res) => {
  const txt = editReplyText.value.trim()
  if (!txt) return
  try {
    await api.put(`/respuestas/${res.idRespuesta}`, { texto: txt })
    toastStore.success('Respuesta actualizada.')
    editingReplyId.value = null
    await fetchRespuestas()
  } catch (e) {
    toastStore.error(e?.response?.data?.mensaje || 'No se pudo actualizar la respuesta.')
  }
}

const deleteReply = async (res) => {
  if (!confirm('¿Eliminar esta respuesta?')) return
  try {
    await api.delete(`/respuestas/${res.idRespuesta}`)
    toastStore.success('Respuesta eliminada.')
    await fetchRespuestas()
  } catch (e) {
    toastStore.error(e?.response?.data?.mensaje || 'No se pudo eliminar la respuesta.')
  }
}

const fetchPost = async () => {
  isLoadingPost.value = true
  try {
    const userId = authStore.user?.idUsuario || 0
    let res
    try {
      res = await api.get(`/publicacion/${route.params.id}?idUsuario=${userId}`)
    } catch (err) {
      res = await api.get(`/publicaciones/${route.params.id}?idUsuario=${userId}`)
    }
    if (res?.data && typeof res.data === 'object' && !res.data.error) {
      post.value = res.data
    }
  } catch (error) {
    console.error('Error fetching post:', error)
  } finally {
    isLoadingPost.value = false
  }
}

const fetchRespuestas = async () => {
  isLoadingRespuestas.value = true
  try {
    let res
    try {
      res = await api.get(`/publicacion/${route.params.id}/respuestas`)
    } catch (err) {
      res = await api.get(`/publicaciones/${route.params.id}/respuestas`)
    }
    if (Array.isArray(res?.data)) {
      respuestas.value = res.data
    }
  } catch (error) {
    console.error('Error fetching responses:', error)
  } finally {
    isLoadingRespuestas.value = false
  }
}

const toggleLike = async (postItem) => {
  if (!authStore.user) return
  const originalLiked = postItem.hasLiked
  const originalLikes = postItem.likes
  postItem.hasLiked   = originalLiked > 0 ? 0 : 1
  postItem.likes      = originalLiked > 0 ? Math.max(0, postItem.likes - 1) : (postItem.likes + 1)

  try {
    const fd = new FormData()
    fd.append('idUsuario', authStore.user.idUsuario)
    let res
    try {
      res = await api.post(`/publicacion/${postItem.idPublicacion}/like`, fd)
    } catch (err) {
      res = await api.post(`/publicaciones/${postItem.idPublicacion}/like`, fd)
    }
    if (res?.data && res.data.totalLikes !== undefined) {
      postItem.likes    = res.data.totalLikes
      postItem.hasLiked = res.data.likedByUser ? 1 : 0
    }
  } catch (error) {
    postItem.hasLiked = originalLiked
    postItem.likes    = originalLikes
  }
}

const submitReply = async () => {
  const replyText = newReply.value.trim()
  if (!replyText || isSubmitting.value) return
  isSubmitting.value = true

  // Optimistic reply object
  const tempId = Date.now()
  const optimisticReply = {
    idRespuesta: tempId,
    idUsuario: authStore.user?.idUsuario,
    nombre: authStore.user?.nombre || 'Tú',
    apellido: authStore.user?.apellido || '',
    fotoPerfil: authStore.user?.fotoPerfil,
    texto: replyText,
    fecha: new Date().toISOString().split('T')[0],
    hora: new Date().toTimeString().split(' ')[0]
  }
  respuestas.value.push(optimisticReply)
  newReply.value = ''

  nextTick(() => {
    window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' })
  })

  try {
    const fd = new FormData()
    fd.append('idPublicacion', route.params.id)
    fd.append('idUsuario', authStore.user?.idUsuario || 0)
    fd.append('texto', replyText)
    await api.post(`/respuesta/nuevo`, fd)
    toastStore.success('Comentario enviado con éxito.', 2000)
    await fetchRespuestas()
  } catch (error) {
    console.error('Error submitting reply:', error)
    toastStore.error('No se pudo enviar la respuesta.')
    respuestas.value = respuestas.value.filter(r => r.idRespuesta !== tempId)
    newReply.value = replyText
  } finally {
    isSubmitting.value = false
  }
}

const shareCurrentPost = async () => {
  const shareUrl = window.location.href
  if (navigator.share && post.value) {
    try {
      await navigator.share({
        title: post.value.titulo || 'Publicación en U-Tell',
        text: post.value.texto,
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

watch(() => route.params.id, (newId) => {
  if (newId) {
    fetchPost()
    fetchRespuestas()
  }
})

onMounted(() => {
  fetchPost()
  fetchRespuestas()
})

</script>

<style scoped>
.post-detail-page {
  display: flex;
  flex-direction: column;
  height: 100vh;
  height: 100dvh;
  background-color: var(--bg-main);
  padding-bottom: 74px;
}

/* Header */
.detail-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 16px;
  padding-top: max(10px, env(safe-area-inset-top));
  background: var(--bg-glass);
  backdrop-filter: blur(18px);
  -webkit-backdrop-filter: blur(18px);
  border-bottom: 1px solid var(--border-light);
  position: sticky;
  top: 0;
  z-index: 20;
}

@media (min-width: 768px) {
  .detail-header {
    top: 16px;
    border-radius: var(--radius-lg);
    border: 1px solid var(--border-light);
    box-shadow: var(--shadow-xs);
    margin-bottom: 14px;
  }
}

@media (min-width: 1280px) {
  .detail-header {
    top: 20px;
    margin-bottom: 16px;
  }
}

.back-btn {
  background: none;
  border: none;
  padding: 6px;
  cursor: pointer;
  color: var(--text-strong);
  border-radius: var(--radius-sm);
  display: flex;
  align-items: center;
  transition: background var(--duration-fast);
}

.back-btn:active { background: var(--bg-subtle); }

.header-title {
  font-family: var(--font-family);
  font-size: 16.5px;
  font-weight: 700;
  color: var(--text-strong);
  margin: 0;
}

.header-right {
  display: flex;
  align-items: center;
}

/* Loading / Error */
.loading-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  flex: 1;
  padding: 40px 0;
}

.loading-state.compact { padding: 20px 0; }

.spinner {
  width: 32px;
  height: 32px;
  border: 3px solid var(--border-light);
  border-top-color: var(--primary);
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}

.btn-spinner {
  width: 14px;
  height: 14px;
  border: 2px solid rgba(255, 255, 255, 0.4);
  border-top-color: #FFFFFF;
  border-radius: 50%;
  animation: spin 0.7s linear infinite;
}

@keyframes spin { to { transform: rotate(360deg); } }

/* Content */
.detail-content {
  flex: 1;
  overflow-y: auto;
}

.original-post {
  padding: 20px 16px;
  background-color: var(--bg-card);
  border-bottom: 1px solid var(--border-light);
}

.post-header {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 14px;
}

.avatar-wrap {
  width: 44px;
  height: 44px;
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

.post-meta { flex: 1; min-width: 0; }

.meta-primary {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.user-name {
  font-family: var(--font-family);
  font-weight: 700;
  font-size: 15px;
  color: var(--text-strong);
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

.post-time { font-size: 12px; color: var(--text-muted); }

.uni-tag {
  font-size: 11px;
  font-weight: 500;
  padding: 1px 7px;
  border-radius: var(--radius-full);
  background-color: var(--bg-subtle);
  color: var(--text-secondary);
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.post-title {
  font-size: 18px;
  font-weight: 800;
  color: var(--text-strong);
  margin: 0 0 10px;
  line-height: 1.35;
  letter-spacing: -0.015em;
}

.post-text {
  font-size: 15px;
  line-height: 1.6;
  color: var(--text-body);
  margin-bottom: 18px;
}

.post-actions {
  display: flex;
  align-items: center;
  gap: 12px;
  padding-top: 14px;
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
  padding: 7px 14px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-secondary);
  transition: all var(--duration-fast) ease;
}

.action-btn:hover { background: var(--bg-muted); color: var(--text-strong); }
.action-btn:active { transform: scale(0.92); }

.action-btn.liked {
  background-color: var(--error-bg);
  color: var(--error);
}

.heart-icon { transition: transform 0.22s var(--ease-spring); }
.action-btn.liked .heart-icon { transform: scale(1.2); }

.comment-count {
  background: transparent;
  cursor: default;
}

/* Responses Section */
.responses-section {
  padding: 18px 16px;
}

.section-header {
  margin-bottom: 14px;
}

.section-title {
  font-family: var(--font-family);
  font-size: 15px;
  font-weight: 700;
  color: var(--text-strong);
  display: flex;
  align-items: center;
  gap: 8px;
}

.count-badge {
  background-color: var(--primary-ghost);
  color: var(--primary);
  font-size: 11px;
  font-weight: 700;
  padding: 1px 8px;
  border-radius: var(--radius-full);
}

.empty-responses-card {
  text-align: center;
  background: var(--bg-card);
  border-radius: var(--radius-lg);
  border: 1px dashed var(--border-light);
  padding: 28px 16px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
}

.empty-icon {
  width: 44px;
  height: 44px;
  border-radius: 50%;
  background: var(--bg-subtle);
  color: var(--text-muted);
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 4px;
}

.empty-title {
  font-size: 14.5px;
  font-weight: 700;
  color: var(--text-strong);
  margin: 0;
}

.empty-sub {
  font-size: 13px;
  color: var(--text-secondary);
  max-width: 240px;
  margin: 0;
  line-height: 1.4;
}

.responses-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.response-card {
  display: flex;
  gap: 10px;
}

.res-avatar-wrap {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  flex-shrink: 0;
}

.res-avatar {
  width: 100%;
  height: 100%;
  border-radius: 50%;
  object-fit: cover;
  border: 1px solid var(--border-light);
}

.res-bubble {
  flex: 1;
  background-color: var(--bg-card);
  border: 1px solid var(--border-light);
  padding: 10px 14px;
  border-radius: 4px var(--radius-md) var(--radius-md) var(--radius-md);
  box-shadow: var(--shadow-xs);
}

.res-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 4px;
}

.res-user {
  font-family: var(--font-family);
  font-weight: 700;
  font-size: 13px;
  color: var(--text-strong);
}

.res-time { font-size: 11px; color: var(--text-muted); }

.res-text {
  font-size: 13.5px;
  color: var(--text-body);
  line-height: 1.5;
  margin: 0;
}

/* Reply Bar */
.reply-bar {
  position: fixed;
  bottom: 0;
  left: 50%;
  transform: translateX(-50%);
  width: 100%;
  max-width: 680px;
  background: var(--bg-glass);
  backdrop-filter: blur(18px);
  -webkit-backdrop-filter: blur(18px);
  border-top: 1px solid var(--border-light);
  padding: 10px 16px;
  padding-bottom: calc(10px + env(safe-area-inset-bottom, 0px));
  z-index: 30;
  box-shadow: 0 -4px 16px rgba(15, 23, 42, 0.04);
}

@media (min-width: 1200px) {
  .reply-bar {
    max-width: 720px;
  }
}

.reply-input-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
}

.reply-input {
  flex: 1;
  border: 1.5px solid var(--border-light);
  border-radius: var(--radius-full);
  padding: 10px 16px;
  font-size: 14px;
  font-family: var(--font-body);
  outline: none;
  background-color: var(--bg-subtle);
  color: var(--text-strong);
  transition: all var(--duration-fast) ease;
}

.reply-input:focus {
  border-color: var(--primary);
  background-color: var(--bg-card);
  box-shadow: 0 0 0 3px var(--primary-ghost);
}

.reply-input::placeholder { color: var(--text-muted); }

.send-btn {
  background: linear-gradient(135deg, var(--primary) 0%, var(--primary-hover) 100%);
  color: white;
  border: none;
  width: 38px;
  height: 38px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  flex-shrink: 0;
  box-shadow: var(--shadow-primary);
  transition: all var(--duration-fast) ease;
}

.send-btn:hover:not(:disabled) {
  transform: scale(1.05);
}

.send-btn:active:not(:disabled) { transform: scale(0.92); }
.send-btn:disabled { opacity: 0.4; cursor: not-allowed; box-shadow: none; }

.danger-action-btn { color: var(--error); background: var(--error-bg); }
.danger-action-btn:hover { background: rgba(239, 68, 68, 0.24); color: #DC2626; }
.primary-action-btn { background: var(--primary); color: #FFFFFF; }
.primary-action-btn:hover { opacity: 0.92; color: #FFFFFF; }

.detail-modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.55);
  backdrop-filter: blur(4px);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
  z-index: 1200;
}

.detail-modal-card {
  background: var(--bg-card);
  border: 1px solid var(--border-light);
  border-radius: var(--radius-md);
  padding: 20px;
  width: 100%;
  max-width: 460px;
  box-shadow: var(--shadow-lg);
}

.detail-edit-input {
  width: 100%;
  border: 1px solid var(--border-light);
  border-radius: var(--radius-sm);
  padding: 8px 10px;
  font-size: 13.5px;
  background: var(--bg-subtle);
  color: var(--text-strong);
  outline: none;
}

.detail-edit-input:focus {
  border-color: var(--primary);
  background: var(--bg-card);
}

.res-inline-btn {
  background: var(--bg-subtle);
  border: 1px solid var(--border-light);
  border-radius: 6px;
  padding: 2px 7px;
  font-size: 11px;
  font-weight: 600;
  cursor: pointer;
  color: var(--text-secondary);
}
.res-inline-danger { color: #DC2626; }
.res-inline-primary { background: var(--primary); color: #FFFFFF; border-color: var(--primary); }
</style>
