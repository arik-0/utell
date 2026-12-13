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
 * Genera y DESCARGA un informe PDF real (A4 horizontal) con KPIs, gráfico Chart.js
 * opcional y tabla, usando las librerías de terceros jsPDF y jspdf-autotable
 * (no utiliza la impresora virtual del navegador).
 * @param {object} report
 * @returns {Promise<boolean>}
 */
export async function exportReportToPrintPdf({
  title = 'Informe U-Tell',
  subtitle = '',
  meta = [],
  kpis = [],
  chartDataUrl = null,
  chartTitle = '',
  tableHeaders = [],
  tableRows = [],
  filename = ''
} = {}) {
  try {
    const [{ jsPDF }, autoTableModule] = await Promise.all([
      import('jspdf'),
      import('jspdf-autotable')
    ])
    const autoTable = autoTableModule.default || autoTableModule.autoTable

    const doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' })
    const pageW = doc.internal.pageSize.getWidth()
    const pageH = doc.internal.pageSize.getHeight()
    const margin = 12
    let y = 14

    doc.setFillColor(229, 90, 43)
    doc.rect(margin, y - 5, 52, 6, 'F')
    doc.setTextColor(255, 255, 255)
    doc.setFont('helvetica', 'bold')
    doc.setFontSize(8)
    doc.text('U-TELL - REPORTE EXPORTABLE', margin + 2, y - 0.8)

    y += 8
    doc.setTextColor(15, 23, 42)
    doc.setFontSize(16)
    doc.text(String(title), margin, y)

    if (subtitle) {
      y += 6
      doc.setFont('helvetica', 'normal')
      doc.setFontSize(10)
      doc.setTextColor(71, 85, 105)
      doc.text(String(subtitle), margin, y, { maxWidth: pageW - margin * 2 })
    }

    const emitido = `Emitido: ${new Date().toLocaleString('es-AR')}`
    doc.setFontSize(8.5)
    doc.setTextColor(71, 85, 105)
    const metaLines = [...meta.map(String), emitido]
    metaLines.forEach((line, idx) => {
      doc.text(line, pageW - margin, 12 + idx * 4, { align: 'right' })
    })

    y += 5
    doc.setDrawColor(229, 90, 43)
    doc.setLineWidth(0.6)
    doc.line(margin, y, pageW - margin, y)
    y += 5

    if (kpis.length) {
      const gap = 3
      const perRow = Math.min(kpis.length, 6)
      const boxW = (pageW - margin * 2 - gap * (perRow - 1)) / perRow
      kpis.forEach((k, idx) => {
        const col = idx % perRow
        const row = Math.floor(idx / perRow)
        const x = margin + col * (boxW + gap)
        const by = y + row * 17
        doc.setFillColor(248, 250, 252)
        doc.setDrawColor(203, 213, 225)
        doc.roundedRect(x, by, boxW, 14, 1.5, 1.5, 'FD')
        doc.setFont('helvetica', 'bold')
        doc.setFontSize(7)
        doc.setTextColor(100, 116, 139)
        doc.text(String(k.label).toUpperCase(), x + 2.5, by + 4.5, { maxWidth: boxW - 5 })
        doc.setFontSize(11)
        doc.setTextColor(15, 23, 42)
        doc.text(String(k.value ?? ''), x + 2.5, by + 11, { maxWidth: boxW - 5 })
      })
      y += Math.ceil(kpis.length / perRow) * 17 + 2
    }

    if (chartDataUrl) {
      const chartH = 62
      if (y + chartH + 10 > pageH - 14) {
        doc.addPage()
        y = 14
      }
      if (chartTitle) {
        doc.setFont('helvetica', 'bold')
        doc.setFontSize(10)
        doc.setTextColor(30, 41, 59)
        doc.text(String(chartTitle), margin, y + 3)
        y += 6
      }
      try {
        const props = doc.getImageProperties(chartDataUrl)
        const ratio = props.width / props.height
        const imgH = Math.min(chartH, (pageW - margin * 2) / ratio)
        const imgW = imgH * ratio
        doc.addImage(chartDataUrl, 'PNG', margin + (pageW - margin * 2 - imgW) / 2, y, imgW, imgH)
        y += imgH + 6
      } catch (_) {
        y += 2
      }
    }

    if (tableHeaders.length) {
      autoTable(doc, {
        startY: y,
        head: [tableHeaders.map(String)],
        body: tableRows.map(r => r.map(c => (c === null || c === undefined || c === '' ? '-' : String(c)))),
        theme: 'grid',
        margin: { left: margin, right: margin, bottom: 14 },
        styles: { font: 'helvetica', fontSize: 8, cellPadding: 1.8, overflow: 'linebreak', lineColor: [203, 213, 225] },
        headStyles: { fillColor: [30, 41, 59], textColor: 255, fontStyle: 'bold' },
        alternateRowStyles: { fillColor: [248, 250, 252] },
        didParseCell: (data) => {
          if (data.section !== 'body') return
          const v = String(data.cell.raw || '').trim().toUpperCase()
          if (v === 'VERDE') data.cell.styles.textColor = [6, 95, 70]
          else if (v === 'AMARILLO') data.cell.styles.textColor = [146, 64, 14]
          else if (v === 'ROJO') data.cell.styles.textColor = [153, 27, 27]
        }
      })
    }

    const total = doc.internal.getNumberOfPages()
    for (let i = 1; i <= total; i++) {
      doc.setPage(i)
      doc.setFont('helvetica', 'normal')
      doc.setFontSize(8)
      doc.setTextColor(100, 116, 139)
      doc.text('Documento generado desde U-Tell', margin, pageH - 6)
      doc.text(`Pagina ${i} de ${total}`, pageW - margin, pageH - 6, { align: 'right' })
    }

    const slug = String(filename || title)
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-zA-Z0-9]+/g, '_').replace(/^_+|_+$/g, '').toLowerCase()
    doc.save(`${slug || 'informe_utell'}_${new Date().toISOString().slice(0, 10)}.pdf`)
    return true
  } catch (err) {
    console.error('No se pudo generar el PDF del informe:', err)
    return false
  }
}
