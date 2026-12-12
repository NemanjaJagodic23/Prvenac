import { t } from '../i18n'
// File limits — same as on the backend (App\Models\AdMedia) and in nginx (client_max_body_size 220M)
export const MAX_IMAGES = 10
export const MAX_VIDEOS = 1
export const IMAGE_MAX_MB = 10
export const VIDEO_MAX_MB = 200
export const MAX_VIDEO_DURATION = 60 // seconds

export const IMAGE_ACCEPT = 'image/jpeg,image/png,image/webp'
export const VIDEO_ACCEPT = 'video/mp4,video/webm,video/quicktime'

const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp']
const VIDEO_EXT = ['mp4', 'webm', 'mov']

// Detects the real format from the first bytes (a fake .jpg = text renamed to .jpg)
async function sniff(file) {
  const b = new Uint8Array(await file.slice(0, 12).arrayBuffer())
  const ascii = (from, to) => String.fromCharCode(...b.slice(from, to))
  if (b[0] === 0xFF && b[1] === 0xD8 && b[2] === 0xFF) return 'jpeg'
  if (b[0] === 0x89 && ascii(1, 4) === 'PNG') return 'png'
  if (ascii(0, 4) === 'RIFF' && ascii(8, 12) === 'WEBP') return 'webp'
  if (b[0] === 0x1A && b[1] === 0x45 && b[2] === 0xDF && b[3] === 0xA3) return 'webm'
  if (ascii(4, 8) === 'ftyp') return 'mp4' // MP4 and newer MOV (QuickTime) share this signature
  if (['moov', 'wide', 'mdat', 'free', 'skip'].includes(ascii(4, 8))) return 'mov' // older MOV
  return null
}

const ext = (name) => (name.split('.').pop() || '').toLowerCase()

// Returns null if the file is fine, otherwise the message "name – reason"
export async function validateMediaFile(file, type) {
  const isImage = type === 'image'
  const allowedExt = isImage ? IMAGE_EXT : VIDEO_EXT
  const typesLabel = isImage ? 'JPG, PNG, WEBP' : 'MP4, WEBM, MOV'
  const maxMb = isImage ? IMAGE_MAX_MB : VIDEO_MAX_MB

  if (!allowedExt.includes(ext(file.name))) {
    return t('{name} – allowed formats: {typesLabel}', { name: file.name, typesLabel })
  }
  if (file.size > maxMb * 1024 * 1024) {
    return t('{name} – larger than {maxMb} MB', { name: file.name, maxMb })
  }
  const real = await sniff(file).catch(() => null)
  const okReal = isImage ? ['jpeg', 'png', 'webp'].includes(real) : ['mp4', 'webm', 'mov'].includes(real)
  if (!okReal) {
    return isImage
      ? t('{name} – the file is not a valid image (allowed: {typesLabel})', { name: file.name, typesLabel })
      : t('{name} – the file is not a valid video (allowed: {typesLabel})', { name: file.name, typesLabel })
  }
  return null
}

// Server error message for an upload (422 / 413 / other)
export async function serverUploadError(res) {
  if (res.status === 413) return t('the file is too large for the server')
  const data = await res.json().catch(() => ({}))
  return data.errors?.file?.[0] || data.message || t('server error ({status})', { status: res.status })
}
