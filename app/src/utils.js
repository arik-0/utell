/**
 * U-Tell Shared Utilities
 * Centralized helper functions used across multiple views.
 */
import api, { API_BASE_URL } from './api'

/**
 * Converts a date+time from the DB into a relative time string.
 * e.g. "Hace 5m", "Hace 2h", "Hace 3d", or a full date if older.
 * @param {string} fecha - "YYYY-MM-DD"
 * @param {string} hora  - "HH:MM:SS"
 * @returns {string}
 */
export function timeAgo(fecha, hora) {
  if (!fecha) return 'Reciente'

  const isoStr = hora ? `${fecha}T${hora}` : `${fecha}T00:00:00`
  const past = new Date(isoStr)
  if (isNaN(past.getTime())) return fecha

  const now = new Date()
  const diffMs = now - past
  const diffSec = Math.floor(diffMs / 1000)
  const diffMin = Math.floor(diffSec / 60)
  const diffH   = Math.floor(diffMin / 60)
  const diffD   = Math.floor(diffH / 24)

  if (diffSec < 60)  return 'Ahora mismo'
  if (diffMin < 60)  return `Hace ${diffMin}m`
  if (diffH < 24)    return `Hace ${diffH}h`
  if (diffD < 7)     return `Hace ${diffD}d`

  // Older than a week: show localized date
  return past.toLocaleDateString('es-AR', { day: '2-digit', month: 'short' })
}

/**
 * Resolves the full URL for a profile picture with a fallback.
 * @param {string|null} pic
 * @returns {string}
 */
export function getProfilePic(pic) {
  if (!pic || typeof pic !== 'string' || pic.trim() === '') return '/img/Perfil.svg'
  if (pic.startsWith('http://') || pic.startsWith('https://') || pic.startsWith('data:image/')) return pic
  if (pic.startsWith('/uploads/') || pic.startsWith('uploads/')) {
    const cleanPath = pic.startsWith('/') ? pic : `/${pic}`
    const base = API_BASE_URL.endsWith('/') ? API_BASE_URL.slice(0, -1) : API_BASE_URL
    return `${base}${cleanPath}`
  }
  if (pic.startsWith('/')) return pic
  return `/img/${pic}`
}

/**
 * Compresses an image file client-side to ensure fast uploads and low bandwidth.
 * Returns a Promise that resolves with { dataUrl, blob, file }.
 * @param {File} file
 * @param {number} maxWidth
 * @param {number} maxHeight
 * @param {number} quality
 * @returns {Promise<{ dataUrl: string, blob: Blob, file: File }>}
 */
export function compressImage(file, maxWidth = 1200, maxHeight = 1200, quality = 0.85) {
  return new Promise((resolve, reject) => {
    if (!file || !file.type.startsWith('image/')) {
      return reject(new Error('El archivo seleccionado no es una imagen válida.'))
    }

    const reader = new FileReader()
    reader.onerror = () => reject(new Error('Error al leer el archivo de imagen.'))
    reader.onload = (e) => {
      const img = new Image()
      img.onerror = () => reject(new Error('No se pudo cargar la imagen para procesarla.'))
      img.onload = () => {
        let width = img.width
        let height = img.height

        if (width > maxWidth || height > maxHeight) {
          const ratio = Math.min(maxWidth / width, maxHeight / height)
          width = Math.round(width * ratio)
          height = Math.round(height * ratio)
        }

        const canvas = document.createElement('canvas')
        canvas.width = width
        canvas.height = height

        const ctx = canvas.getContext('2d')
        ctx.drawImage(img, 0, 0, width, height)

        const mimeType = file.type === 'image/png' ? 'image/png' : 'image/jpeg'
        const dataUrl = canvas.toDataURL(mimeType, quality)

        canvas.toBlob(
          (blob) => {
            if (!blob) {
              return resolve({ dataUrl, blob: file, file })
            }
            const ext = mimeType === 'image/png' ? 'png' : 'jpg'
            const compressedFile = new File([blob], `upload_${Date.now()}.${ext}`, { type: mimeType })
            resolve({ dataUrl, blob, file: compressedFile })
          },
          mimeType,
          quality
        )
      }
      img.src = e.target.result
    }
    reader.readAsDataURL(file)
  })
}

/**
 * Uploads an image file to the backend /upload endpoint.
 * Falls back cleanly to dataUrl if upload endpoint is unavailable.
 * @param {File} file
 * @param {object} [options]
 * @returns {Promise<string>} returns full image URL
 */
export async function uploadImageFile(file, options = {}) {
  const { maxWidth = 1200, maxHeight = 1200, quality = 0.85, idUsuario = null, tipo = '' } = options
  const compressed = await compressImage(file, maxWidth, maxHeight, quality)

  try {
    const formData = new FormData()
    formData.append('file', compressed.file)
    if (idUsuario) formData.append('idUsuario', idUsuario)
    if (tipo) formData.append('tipo', tipo)

    const res = await api.post('/upload', formData, {
      headers: {
        'Content-Type': 'multipart/form-data'
      }
    })

    if (res.data && res.data.url) {
      if (res.data.url.startsWith('http')) return res.data.url
      const base = API_BASE_URL.endsWith('/') ? API_BASE_URL.slice(0, -1) : API_BASE_URL
      return `${base}${res.data.url.startsWith('/') ? '' : '/'}${res.data.url}`
    }
    if (res.data && res.data.fullUrl) return res.data.fullUrl
  } catch (err) {
    console.warn('Backend /upload no disponible o devolvió error, usando respaldo comprimido:', err)
  }

  // Graceful fallback: return the high-efficiency compressed dataUrl
  return compressed.dataUrl
}

/**
 * Parses post text to extract attached images: [img:URL] or ![alt](URL).
 * @param {string} texto
 * @returns {{ text: string, image: string|null }}
 */
export function parsePostContent(texto) {
  if (!texto) return { text: '', image: null }

  // [img:URL]
  const tagRegex = /\[img:(https?:\/\/[^\s\]]+|data:image\/[a-zA-Z]+;base64,[^\s\]]+|\/uploads\/[^\s\]]+)\]/
  const match = texto.match(tagRegex)
  if (match) {
    let imgUrl = match[1]
    if (imgUrl.startsWith('/uploads/')) {
      const base = API_BASE_URL.endsWith('/') ? API_BASE_URL.slice(0, -1) : API_BASE_URL
      imgUrl = `${base}${imgUrl}`
    }
    return {
      text: texto.replace(match[0], '').trim(),
      image: imgUrl
    }
  }

  // Standard markdown ![alt](URL)
  const mdRegex = /!\[.*?\]\((https?:\/\/[^\s\)]+|data:image\/[a-zA-Z]+;base64,[^\s\)]+|\/uploads\/[^\s\)]+)\)/
  const mdMatch = texto.match(mdRegex)
  if (mdMatch) {
    let imgUrl = mdMatch[1]
    if (imgUrl.startsWith('/uploads/')) {
      const base = API_BASE_URL.endsWith('/') ? API_BASE_URL.slice(0, -1) : API_BASE_URL
      imgUrl = `${base}${imgUrl}`
    }
    return {
      text: texto.replace(mdMatch[0], '').trim(),
      image: imgUrl
    }
  }

  return { text: texto, image: null }
}

/**
 * Theme Management Utilities (Light / Dark Mode)
 */
export function initTheme() {
  let saved = 'light'
  try {
    saved = localStorage.getItem('utell_theme') || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
  } catch (_) {}
  setTheme(saved)
  return saved
}

export function setTheme(theme) {
  if (typeof document !== 'undefined') {
    document.documentElement.setAttribute('data-theme', theme)
    if (theme === 'dark') {
      document.documentElement.classList.add('dark')
      if (document.body) document.body.classList.add('dark')
    } else {
      document.documentElement.classList.remove('dark')
      if (document.body) document.body.classList.remove('dark')
    }
  }
  try {
    localStorage.setItem('utell_theme', theme)
  } catch (_) {}
}

export function toggleTheme() {
  const current = (typeof document !== 'undefined' && document.documentElement.getAttribute('data-theme') === 'dark') ? 'dark' : 'light'
  const next = current === 'dark' ? 'light' : 'dark'
  setTheme(next)
  return next
}

/**
 * Escapes HTML special characters to prevent XSS in generated print/PDF reports.
 * @param {any} value
 * @returns {string}
 */
export function escapeHtml(value) {
  if (value === null || value === undefined) return ''
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')
}

/**
 * Exports tabular data to a UTF-8 BOM CSV file (Excel compatible, RFC 4180).
 * @param {string} filename
 * @param {string[]} headers
 * @param {Array<Array<any>>} rows
 */
export function exportToCsv(filename, headers = [], rows = []) {
  const escapeCell = (val) => {
    if (val === null || val === undefined) return '""'
    const str = String(val).replace(/\r\n/g, ' ').replace(/[\r\n]/g, ' ')
    return `"${str.replace(/"/g, '""')}"`
  }

  const csvLines = [
    headers.map(escapeCell).join(','),
    ...rows.map(row => row.map(escapeCell).join(','))
  ]

  const blob = new Blob(['\uFEFF' + csvLines.join('\r\n')], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = filename.endsWith('.csv') ? filename : `${filename}.csv`
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
  URL.revokeObjectURL(url)
}

/**
 * Generates a print-ready A4 HTML report with KPIs, optional Chart.js PNG and table,
 * triggering window.print() so the user can save directly as PDF.
 * @param {object} report
 * @returns {boolean}
 */
export function exportReportToPrintPdf({
  title = 'Informe U-Tell',
  subtitle = '',
  meta = [],
  kpis = [],
  chartDataUrl = null,
  chartTitle = '',
  tableHeaders = [],
  tableRows = []
} = {}) {
  const win = window.open('', '_blank', 'width=1120,height=780')
  if (!win) return false

  const kpisHtml = kpis.length
    ? `<div class="kpis-grid">${kpis.map(k => `
        <div class="kpi-box">
          <div class="kpi-lbl">${escapeHtml(k.label)}</div>
          <div class="kpi-val">${escapeHtml(k.value)}</div>
        </div>
      `).join('')}</div>`
    : ''

  const chartHtml = chartDataUrl
    ? `<div class="chart-box">
         ${chartTitle ? `<div class="section-hdr">${escapeHtml(chartTitle)}</div>` : ''}
         <img src="${chartDataUrl}" alt="Gráfico del informe" />
       </div>`
    : ''

  const metaHtml = meta.length
    ? `<div class="meta-row">${meta.map(m => `<span>${escapeHtml(m)}</span>`).join(' • ')}</div>`
    : ''

  const formatCell = (cell) => {
    const raw = cell === null || cell === undefined || cell === '' ? '—' : String(cell)
    const upper = raw.trim().toUpperCase()
    if (upper === 'VERDE') return `<span class="sem sem-verde">VERDE</span>`
    if (upper === 'AMARILLO') return `<span class="sem sem-amarillo">AMARILLO</span>`
    if (upper === 'ROJO') return `<span class="sem sem-rojo">ROJO</span>`
    if (upper === 'SIN DATOS' || upper === 'SIN_DATOS') return `<span class="sem sem-gris">Sin datos</span>`
    return escapeHtml(raw)
  }

  const tableHtml = tableHeaders.length
    ? `<table>
         <thead><tr>${tableHeaders.map(h => `<th>${escapeHtml(h)}</th>`).join('')}</tr></thead>
         <tbody>${tableRows.map(r => `<tr>${r.map(c => `<td>${formatCell(c)}</td>`).join('')}</tr>`).join('')}</tbody>
       </table>`
    : ''

  const fechaGen = new Date().toLocaleString('es-AR')

  win.document.open()
  win.document.write(`<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <title>${escapeHtml(title)}</title>
  <style>
    @page { size: A4 landscape; margin: 12mm; }
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; color: #0F172A; margin: 0; padding: 12px; font-size: 11px; }
    .rep-head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #E55A2B; padding-bottom: 10px; margin-bottom: 14px; }
    .brand-tag { display: inline-block; background: #E55A2B; color: #fff; font-weight: 800; font-size: 10px; padding: 3px 8px; border-radius: 4px; letter-spacing: .5px; margin-bottom: 4px; }
    h1 { margin: 0; font-size: 18px; color: #0F172A; }
    .sub { margin: 3px 0 0; font-size: 11.5px; color: #475569; }
    .meta-row { font-size: 10px; color: #475569; text-align: right; line-height: 1.5; }
    .kpis-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px; margin-bottom: 14px; }
    .kpi-box { border: 1px solid #CBD5E1; border-radius: 8px; padding: 8px 10px; background: #F8FAFC; }
    .kpi-lbl { font-size: 9px; font-weight: 700; text-transform: uppercase; color: #64748B; }
    .kpi-val { font-size: 15px; font-weight: 800; color: #0F172A; margin-top: 2px; }
    .chart-box { border: 1px solid #CBD5E1; border-radius: 8px; padding: 10px; margin-bottom: 14px; text-align: center; page-break-inside: avoid; }
    .section-hdr { font-size: 12px; font-weight: 700; text-align: left; margin-bottom: 8px; color: #1E293B; }
    .chart-box img { max-width: 100%; max-height: 210px; object-fit: contain; }
    table { width: 100%; border-collapse: collapse; font-size: 10px; }
    thead { display: table-header-group; }
    th { background: #1E293B; color: #FFFFFF; text-align: left; padding: 6px 7px; font-weight: 700; border: 1px solid #1E293B; }
    td { padding: 5px 7px; border: 1px solid #CBD5E1; vertical-align: top; word-break: break-word; }
    tbody tr:nth-child(even) { background: #F8FAFC; }
    .sem { display: inline-block; padding: 2px 6px; border-radius: 999px; font-weight: 700; font-size: 9px; }
    .sem-verde { background: #D1FAE5; color: #065F46; }
    .sem-amarillo { background: #FEF3C7; color: #92400E; }
    .sem-rojo { background: #FEE2E2; color: #991B1B; }
    .sem-gris { background: #F1F5F9; color: #64748B; }
    .rep-foot { margin-top: 10px; font-size: 9.5px; color: #64748B; text-align: right; }
  </style>
</head>
<body>
  <div class="rep-head">
    <div>
      <span class="brand-tag">U-TELL • REPORTE EXPORTABLE</span>
      <h1>${escapeHtml(title)}</h1>
      ${subtitle ? `<p class="sub">${escapeHtml(subtitle)}</p>` : ''}
    </div>
    <div>
      ${metaHtml}
      <div class="meta-row">Emitido: ${escapeHtml(fechaGen)}</div>
    </div>
  </div>
  ${kpisHtml}
  ${chartHtml}
  ${tableHtml}
  <div class="rep-foot">Documento generado desde U-Tell — UAI Rosario</div>
</body>
</html>`)
  win.document.close()

  setTimeout(() => {
    try {
      win.focus()
      win.print()
    } catch (_) {}
  }, 250)

  return true
}

