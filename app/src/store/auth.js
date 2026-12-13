import { defineStore } from 'pinia'
import api from '../api'

export const useAuthStore = defineStore('auth', {
  state: () => {
    let storedUser = null
    try {
      const raw = localStorage.getItem('utell_user')
      if (raw) storedUser = JSON.parse(raw)
    } catch (e) {}

    return {
      user: storedUser,
    }
  },

  getters: {
    isOwner(state) {
      if (!state.user) return false
      const rol = Number(state.user.idRol || 0)
      const perfil = state.user.tipoPerfil || ''
      const perms = Array.isArray(state.user.permisos) ? state.user.permisos : []
      return Boolean(state.user.esDueno) || rol === 7 || perfil === 'Dueño' || perms.includes('OWNER_FULL')
    },
    isStaffOrInstitution(state) {
      if (!state.user) return false
      const rol = Number(state.user.idRol || 0)
      const perfil = state.user.tipoPerfil || ''
      const perms = Array.isArray(state.user.permisos) ? state.user.permisos : []
      return [1, 3, 5, 6, 7].includes(rol)
        || ['Dueño', 'Administrador', 'Moderador', 'Universidad', 'Institución', 'Docente'].includes(perfil)
        || perms.includes('OWNER_FULL')
        || perms.includes('ADMIN_FULL')
    },
    isModeratorOrAdmin(state) {
      if (!state.user) return false
      const rol = Number(state.user.idRol || 0)
      const perfil = state.user.tipoPerfil || ''
      const perms = Array.isArray(state.user.permisos) ? state.user.permisos : []
      return [1, 3, 7].includes(rol)
        || ['Dueño', 'Administrador', 'Moderador'].includes(perfil)
        || perms.includes('OWNER_FULL')
        || perms.includes('ADMIN_FULL')
    },
    isAdmin(state) {
      if (!state.user) return false
      const rol = Number(state.user.idRol || 0)
      const perfil = state.user.tipoPerfil || ''
      const perms = Array.isArray(state.user.permisos) ? state.user.permisos : []
      return Boolean(state.user.esDueno)
        || [1, 7].includes(rol)
        || ['Dueño', 'Administrador'].includes(perfil)
        || perms.includes('OWNER_FULL')
        || perms.includes('ADMIN_FULL')
    },
    canCreateExperiencia(state) {
      if (!state.user) return false
      const rol = Number(state.user.idRol || 0)
      const perfil = (state.user.tipoPerfil || '').trim()
      if (rol === 6 || ['Aspirante', 'Postulante', 'Universidad', 'Institución'].includes(perfil)) {
        return false
      }
      return true
    }
  },

  actions: {
    // Persist user to state + localStorage
    _setUser(data) {
      this.user = data
      localStorage.setItem('utell_user', JSON.stringify(data))
    },

    // Extract readable message from Axios / API errors
    _extractErrorMessage(err) {
      const respData = err?.response?.data
      if (respData) {
        if (typeof respData.error === 'object' && respData.error?.text) return respData.error.text
        if (typeof respData.mensaje === 'string' && respData.mensaje) return respData.mensaje
        if (typeof respData.error === 'string' && respData.error) return respData.error
      }
      return err?.message || 'Credenciales incorrectas'
    },

    // Parse the API response and extract the user object
    _parseUserResponse(raw) {
      let data = raw
      if (typeof data === 'string') {
        try { data = JSON.parse(data) } catch (e) {}
      }

      if (data && data.error) {
        const msg = typeof data.error === 'object' ? (data.error.text || data.mensaje) : (data.mensaje || data.error)
        throw new Error(msg || 'Credenciales incorrectas')
      }

      if (typeof data === 'string') throw new Error(data)

      if (Array.isArray(data) && data.length > 0 && data[0].idUsuario) return data[0]
      if (data && data.idUsuario) return data

      throw new Error('Credenciales incorrectas')
    },

    // Classic email/password login
    async login(email, password) {
      const fd = new FormData()
      fd.append('email', email)
      fd.append('password', password)

      try {
        const response = await api.post('/login', fd)
        const user     = this._parseUserResponse(response.data)
        this._setUser(user)
        return true
      } catch (err) {
        const errObj = new Error(this._extractErrorMessage(err))
        if (err?.response?.data?.requiereVerificacion) {
          errObj.requiereVerificacion = true
          errObj.email = err.response.data.email || email
        }
        throw errObj
      }
    },

    // Google OAuth login
    // Sends the Google JWT credential to the backend for verification.
    // The backend decodes it, finds or creates the user, and returns the user object.
    async loginWithGoogle(credential) {
      const fd = new FormData()
      fd.append('credential', credential)

      try {
        const response = await api.post('/login/google', fd)
        const user     = this._parseUserResponse(response.data)
        this._setUser(user)
        return true
      } catch (err) {
        throw new Error(this._extractErrorMessage(err))
      }
    },

    // Update partial user data in state + storage
    updateUser(partial) {
      if (this.user) {
        this.user = { ...this.user, ...partial }
        localStorage.setItem('utell_user', JSON.stringify(this.user))
      }
    },

    // Logout
    logout() {
      const token = this.user?.token || ''
      const uid   = this.user?.idUsuario || 0
      this.user = null
      localStorage.removeItem('utell_user')
      if (uid > 0 && token) {
        api.post('/logout', {}, {
          headers: { Authorization: `Bearer ${token}` }
        }).catch(() => {})
      }
    }
  }
})
