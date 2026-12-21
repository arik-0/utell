import { defineStore } from 'pinia'
import api from '../api'

const FALLBACK_ES = {
  'nav.feed': 'Feed',
  'nav.descubrir': 'Descubrir',
  'nav.mensajes': 'Mensajes',
  'nav.amigos': 'Amigos',
  'nav.tablero': 'Tablero',
  'nav.moderacion': 'Moderación',
  'action.nueva_consulta': 'Nueva Consulta',
  'action.nueva_experiencia': 'Nueva Experiencia',
  'action.ayuda': 'Ayuda en Línea',
  'action.cerrar_sesion': 'Cerrar sesión'
}

const FALLBACK_EN = {
  'nav.feed': 'Feed',
  'nav.descubrir': 'Discover',
  'nav.mensajes': 'Messages',
  'nav.amigos': 'Friends',
  'nav.tablero': 'Dashboard',
  'nav.moderacion': 'Moderation',
  'action.nueva_consulta': 'New Question',
  'action.nueva_experiencia': 'New Review',
  'action.ayuda': 'Online Help',
  'action.cerrar_sesion': 'Sign out'
}

/**
 * Store Pinia Subject (Patrón Observer T05) para cambio dinámico de idioma en la UI.
 */
export const useIdiomaStore = defineStore('idioma', {
  state: () => {
    let saved = 'es'
    try {
      saved = localStorage.getItem('utell_lang') || 'es'
    } catch (_) {}
    return {
      codigo: saved,
      idiomas: [
        { codigo: 'es', nombre: 'Español' },
        { codigo: 'en', nombre: 'English' }
      ],
      leyendas: saved === 'en' ? { ...FALLBACK_EN } : { ...FALLBACK_ES },
      observadores: []
    }
  },

  actions: {
    suscribir(callback) {
      if (typeof callback === 'function' && !this.observadores.includes(callback)) {
        this.observadores.push(callback)
      }
      return () => {
        this.observadores = this.observadores.filter(fn => fn !== callback)
      }
    },

    notificar() {
      for (const cb of this.observadores) {
        try {
          cb(this.codigo, this.leyendas)
        } catch (_) {}
      }
    },

    async cargarIdiomas() {
      try {
        const res = await api.get('/idiomas')
        if (Array.isArray(res.data) && res.data.length > 0) {
          this.idiomas = res.data
        }
      } catch (_) {}
    },

    async cambiarIdioma(codigo) {
      const cod = String(codigo || 'es').toLowerCase()
      this.codigo = cod
      try {
        localStorage.setItem('utell_lang', cod)
      } catch (_) {}

      // Cambio inmediato en la UI antes de sincronizar leyendas desde MySQL
      this.leyendas = cod === 'en' ? { ...FALLBACK_EN } : { ...FALLBACK_ES }
      this.notificar()

      try {
        const res = await api.get(`/idiomas/${encodeURIComponent(cod)}/leyendas`)
        if (res.data && res.data.leyendas && Object.keys(res.data.leyendas).length > 0) {
          this.leyendas = { ...this.leyendas, ...res.data.leyendas }
          this.notificar()
        }
      } catch (_) {}
    },

    t(clave, fallback = '') {
      return this.leyendas[clave] || fallback || clave
    }
  }
})
