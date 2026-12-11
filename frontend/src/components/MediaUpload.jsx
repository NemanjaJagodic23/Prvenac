import { useRef, useState } from 'react'
import {
  MAX_IMAGES, MAX_VIDEOS, IMAGE_MAX_MB, VIDEO_MAX_MB, MAX_VIDEO_DURATION,
  IMAGE_ACCEPT, VIDEO_ACCEPT, validateMediaFile, serverUploadError,
} from '../constants/media'
import { t, getLang } from '../i18n'

// Modes:
//   adId exists → the file is uploaded to the server right away (edit mode)
//   adId === null → the file is kept locally in `pending` (create mode)
// Errors (checked on selection + the server response) are shown in the form itself, per file.
export default function MediaUpload({
  adId, adType = 'venue', media = [], pending = [], setPending, onUploaded, onDeleted, externalErrors = [],
}) {
  const imageInput = useRef()
  const videoInput = useRef()
  const isLocal = !adId
  const isBand = adType === 'band'
  const [errors, setErrors] = useState([])
  const [uploading, setUploading] = useState(0)
  const [confirmDelete, setConfirmDelete] = useState(null)

  const serverImages  = media.filter(m => m.type === 'image')
  const serverVideo   = media.find(m => m.type === 'video')
  const pendingImages = pending.filter(p => p.type === 'image')
  const pendingVideo  = pending.find(p => p.type === 'video')

  const totalImages = serverImages.length + pendingImages.length
  const totalVideos = (serverVideo ? 1 : 0) + (pendingVideo ? 1 : 0)
  const hasVideo    = totalVideos >= MAX_VIDEOS

  const uploadToServer = async (file, type) => {
    const formData = new FormData()
    formData.append('file', file)
    formData.append('type', type)

    const token = localStorage.getItem('token')
    const res = await fetch(`/api/ads/${adId}/media`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Accept-Language': getLang() },
      body: formData,
    })

    if (!res.ok) throw new Error(`${file.name} – ${await serverUploadError(res)}`)

    const data = await res.json()
    onUploaded(data.media)
  }

  const addLocal = (file, type, preview) => {
    setPending(prev => [...prev, {
      key: Math.random(),
      file,
      type,
      preview: preview || URL.createObjectURL(file),
    }])
  }

  const handleImages = async (e) => {
    const files = Array.from(e.target.files)
    e.target.value = ''
    const found = []
    let free = MAX_IMAGES - totalImages

    setUploading(u => u + 1)
    for (const file of files) {
      const err = await validateMediaFile(file, 'image')
      if (err) { found.push(err); continue }
      if (free <= 0) { found.push(t('{name} – a maximum of {MAX_IMAGES} images is allowed', { name: file.name, MAX_IMAGES })); continue }
      try {
        if (isLocal) addLocal(file, 'image')
        else await uploadToServer(file, 'image')
        free--
      } catch (err) {
        found.push(err.message)
      }
    }
    setUploading(u => u - 1)
    setErrors(found)
  }

  const handleVideo = async (e) => {
    const file = e.target.files[0]
    e.target.value = ''
    if (!file) return

    const err = await validateMediaFile(file, 'video')
    if (err) { setErrors([err]); return }

    // Duration check on the client
    const url = URL.createObjectURL(file)
    const videoEl = document.createElement('video')
    videoEl.src = url
    await new Promise((resolve) => {
      videoEl.onloadedmetadata = resolve
      videoEl.onerror = resolve
    })

    if (videoEl.duration > MAX_VIDEO_DURATION) {
      URL.revokeObjectURL(url)
      setErrors([t('{name} – the video cannot be longer than {MAX_VIDEO_DURATION} seconds', { name: file.name, MAX_VIDEO_DURATION })])
      return
    }

    setErrors([])
    if (isLocal) {
      addLocal(file, 'video', url)  // reuse preview URL
    } else {
      URL.revokeObjectURL(url)
      setUploading(u => u + 1)
      try {
        await uploadToServer(file, 'video')
      } catch (err) {
        setErrors([err.message])
      } finally {
        setUploading(u => u - 1)
      }
    }
  }

  const deleteServerMedia = async (mediaId) => {
    setConfirmDelete(null)
    const token = localStorage.getItem('token')
    const res = await fetch(`/api/ads/${adId}/media/${mediaId}`, {
      method: 'DELETE',
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Accept-Language': getLang() },
    }).catch(() => null)
    if (!res || !res.ok) {
      setErrors([t('Deleting the file failed. Please try again.')])
      return
    }
    onDeleted(mediaId)
  }

  const removePending = (key) => {
    setPending(prev => {
      const item = prev.find(p => p.key === key)
      if (item) URL.revokeObjectURL(item.preview)
      return prev.filter(p => p.key !== key)
    })
  }

  // Delete button with confirmation inside the card itself (no native confirm)
  const DeleteButton = ({ id, small }) => confirmDelete === id ? (
    <div className="absolute inset-0 bg-black/60 rounded-lg flex flex-col items-center justify-center gap-1.5 p-1">
      <span className="text-white text-[11px] font-medium">{t('Delete?')}</span>
      <div className="flex gap-1">
        <button type="button" onClick={() => deleteServerMedia(id)}
          className="px-2 py-0.5 bg-red-500 text-white rounded text-[11px] font-semibold">{t('Yes')}</button>
        <button type="button" onClick={() => setConfirmDelete(null)}
          className="px-2 py-0.5 bg-white text-gray-700 rounded text-[11px]">{t('No')}</button>
      </div>
    </div>
  ) : (
    <button
      type="button"
      onClick={() => setConfirmDelete(id)}
      className={small
        ? 'absolute top-1 right-1 w-5 h-5 bg-red-500 text-white rounded-full text-xs hidden group-hover:flex items-center justify-center'
        : 'absolute top-2 right-2 px-2 py-1 bg-red-500 text-white rounded-lg text-xs hidden group-hover:block'}
    >
      {small ? '×' : t('Delete video')}
    </button>
  )

  const allErrors = [...externalErrors, ...errors]

  return (
    <div className="space-y-4">
      {allErrors.length > 0 && (
        <div className="p-3 bg-red-50 border border-red-200 rounded-xl text-xs text-red-700">
          <p className="font-semibold mb-1">{t('Some files were not added:')}</p>
          <ul className="list-disc list-inside space-y-0.5">
            {allErrors.map((err, i) => <li key={i}>{err}</li>)}
          </ul>
        </div>
      )}

      {uploading > 0 && (
        <p className="text-xs text-blue-600">{t('Uploading…')}</p>
      )}

      {/* Images */}
      <div>
        <div className="flex items-center justify-between mb-2">
          <label className="text-xs font-semibold text-gray-500 uppercase tracking-wide">
            {t('Images (')}{totalImages}/{MAX_IMAGES})
          </label>
          {totalImages < MAX_IMAGES && (
            <button
              type="button"
              onClick={() => imageInput.current.click()}
              className="text-xs text-blue-600 hover:text-blue-700 font-medium"
            >
              {t('+ Add images')}
            </button>
          )}
        </div>
        <input
          ref={imageInput}
          type="file"
          accept={IMAGE_ACCEPT}
          multiple
          className="hidden"
          onChange={handleImages}
        />

        {totalImages > 0 ? (
          <div className="grid grid-cols-3 sm:grid-cols-5 gap-2">
            {serverImages.map(img => (
              <div key={`s-${img.id}`} className="relative group aspect-square">
                <img src={img.url} alt="" className="w-full h-full object-cover rounded-lg border border-gray-100" />
                <DeleteButton id={img.id} small />
              </div>
            ))}
            {pendingImages.map(img => (
              <div key={`p-${img.key}`} className="relative group aspect-square">
                <img src={img.preview} alt="" className="w-full h-full object-cover rounded-lg border border-gray-100" />
                <span className="absolute top-1 left-1 px-1.5 py-0.5 bg-amber-100 text-amber-700 text-[9px] font-bold rounded uppercase">
                  {t('New')}
                </span>
                <button
                  type="button"
                  onClick={() => removePending(img.key)}
                  className="absolute top-1 right-1 w-5 h-5 bg-red-500 text-white rounded-full text-xs hidden group-hover:flex items-center justify-center"
                >
                  ×
                </button>
              </div>
            ))}
            {totalImages < MAX_IMAGES && (
              <button
                type="button"
                onClick={() => imageInput.current.click()}
                className="aspect-square border-2 border-dashed border-gray-200 rounded-lg flex items-center justify-center text-gray-300 hover:border-blue-300 hover:text-blue-400 transition-colors text-2xl"
              >
                +
              </button>
            )}
          </div>
        ) : (
          <button
            type="button"
            onClick={() => imageInput.current.click()}
            className="w-full py-8 border-2 border-dashed border-gray-200 rounded-xl flex flex-col items-center justify-center gap-1 text-gray-400 hover:border-blue-300 hover:text-blue-500 transition-colors"
          >
            <span className="text-2xl">🖼</span>
            <span className="text-sm">{isBand ? t('Add photos of the band') : t('Add photos of the venue')} {t('(up to')} {MAX_IMAGES})</span>
            <span className="text-xs text-gray-300">{t('JPG, PNG, WEBP · max')} {IMAGE_MAX_MB} {t('MB per image')}</span>
          </button>
        )}
      </div>

      {/* Video */}
      <div>
        <div className="flex items-center justify-between mb-2">
          <label className="text-xs font-semibold text-gray-500 uppercase tracking-wide">
            {t('Video (')}{totalVideos}/{MAX_VIDEOS})
          </label>
        </div>
        <input
          ref={videoInput}
          type="file"
          accept={VIDEO_ACCEPT}
          className="hidden"
          onChange={handleVideo}
        />

        {serverVideo && (
          <div className="relative group rounded-xl overflow-hidden border border-gray-100">
            <video src={serverVideo.url} controls className="w-full max-h-48 object-cover bg-black" />
            <DeleteButton id={serverVideo.id} />
          </div>
        )}

        {pendingVideo && !serverVideo && (
          <div className="relative group rounded-xl overflow-hidden border border-gray-100">
            <video src={pendingVideo.preview} controls className="w-full max-h-48 object-cover bg-black" />
            <span className="absolute top-2 left-2 px-1.5 py-0.5 bg-amber-100 text-amber-700 text-[10px] font-bold rounded uppercase">
              {t('New')}
            </span>
            <button
              type="button"
              onClick={() => removePending(pendingVideo.key)}
              className="absolute top-2 right-2 px-2 py-1 bg-red-500 text-white rounded-lg text-xs hidden group-hover:block"
            >
              {t('Delete video')}
            </button>
          </div>
        )}

        {!hasVideo && (
          <button
            type="button"
            onClick={() => videoInput.current.click()}
            className="w-full py-8 border-2 border-dashed border-gray-200 rounded-xl flex flex-col items-center justify-center gap-1 text-gray-400 hover:border-blue-300 hover:text-blue-500 transition-colors"
          >
            <span className="text-2xl">🎬</span>
            <span className="text-sm">{isBand ? t('Add a performance video (optional)') : t('Add a video tour of the venue (optional)')}</span>
            <span className="text-xs text-gray-300">{t('MP4, WEBM, MOV · max 1 minute · max')} {VIDEO_MAX_MB} MB</span>
          </button>
        )}
      </div>

      {isLocal && pending.length > 0 && (
        <div className="p-3 bg-blue-50 border border-blue-100 rounded-xl text-xs text-blue-700">
          {t('ℹ These files will be uploaded when you create the listing.')}
        </div>
      )}
    </div>
  )
}
