import { useRef } from 'react'

const MAX_IMAGES = 10
const MAX_VIDEO_DURATION = 60 // sekundi

// Modovi:
//   adId postoji → fajl se odmah uploaduje na server (edit mode)
//   adId === null → fajl se kešira lokalno u `pending` (create mode)
export default function MediaUpload({ adId, media = [], pending = [], setPending, onUploaded, onDeleted }) {
  const imageInput = useRef()
  const videoInput = useRef()
  const isLocal = !adId

  const serverImages  = media.filter(m => m.type === 'image')
  const serverVideo   = media.find(m => m.type === 'video')
  const pendingImages = pending.filter(p => p.type === 'image')
  const pendingVideo  = pending.find(p => p.type === 'video')

  const totalImages = serverImages.length + pendingImages.length
  const hasVideo    = !!serverVideo || !!pendingVideo

  const uploadToServer = async (file, type) => {
    const formData = new FormData()
    formData.append('file', file)
    formData.append('type', type)

    const token = localStorage.getItem('token')
    const res = await fetch(`/api/ads/${adId}/media`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${token}` },
      body: formData,
    })

    if (!res.ok) {
      const data = await res.json().catch(() => ({}))
      throw new Error(data.message || 'Greška pri uploadu.')
    }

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
    const remaining = MAX_IMAGES - totalImages
    const toProcess = files.slice(0, remaining)

    for (const file of toProcess) {
      try {
        if (isLocal) addLocal(file, 'image')
        else await uploadToServer(file, 'image')
      } catch (err) {
        alert(err.message)
      }
    }
    e.target.value = ''
  }

  const handleVideo = async (e) => {
    const file = e.target.files[0]
    if (!file) return

    // Provera trajanja na klijentu
    const url = URL.createObjectURL(file)
    const videoEl = document.createElement('video')
    videoEl.src = url
    await new Promise((resolve) => {
      videoEl.onloadedmetadata = resolve
      videoEl.onerror = resolve
    })

    if (videoEl.duration > MAX_VIDEO_DURATION) {
      URL.revokeObjectURL(url)
      alert(`Video ne sme biti duži od ${MAX_VIDEO_DURATION} sekundi (1 minut).`)
      e.target.value = ''
      return
    }

    if (isLocal) {
      addLocal(file, 'video', url)  // reuse preview URL
    } else {
      URL.revokeObjectURL(url)
      try {
        await uploadToServer(file, 'video')
      } catch (err) {
        alert(err.message)
      }
    }
    e.target.value = ''
  }

  const deleteServerMedia = async (mediaId) => {
    if (!confirm('Obrisati fajl?')) return
    const token = localStorage.getItem('token')
    await fetch(`/api/ads/${adId}/media/${mediaId}`, {
      method: 'DELETE',
      headers: { Authorization: `Bearer ${token}` },
    })
    onDeleted(mediaId)
  }

  const removePending = (key) => {
    setPending(prev => {
      const item = prev.find(p => p.key === key)
      if (item) URL.revokeObjectURL(item.preview)
      return prev.filter(p => p.key !== key)
    })
  }

  return (
    <div className="space-y-4">
      {/* Slike */}
      <div>
        <div className="flex items-center justify-between mb-2">
          <label className="text-xs font-semibold text-gray-500 uppercase tracking-wide">
            Slike ({totalImages}/{MAX_IMAGES})
          </label>
          {totalImages < MAX_IMAGES && (
            <button
              type="button"
              onClick={() => imageInput.current.click()}
              className="text-xs text-blue-600 hover:text-blue-700 font-medium"
            >
              + Dodaj slike
            </button>
          )}
        </div>
        <input
          ref={imageInput}
          type="file"
          accept="image/jpeg,image/jpg,image/png,image/webp"
          multiple
          className="hidden"
          onChange={handleImages}
        />

        {totalImages > 0 ? (
          <div className="grid grid-cols-3 sm:grid-cols-5 gap-2">
            {serverImages.map(img => (
              <div key={`s-${img.id}`} className="relative group aspect-square">
                <img src={img.url} alt="" className="w-full h-full object-cover rounded-lg border border-gray-100" />
                <button
                  type="button"
                  onClick={() => deleteServerMedia(img.id)}
                  className="absolute top-1 right-1 w-5 h-5 bg-red-500 text-white rounded-full text-xs hidden group-hover:flex items-center justify-center"
                >
                  ×
                </button>
              </div>
            ))}
            {pendingImages.map(img => (
              <div key={`p-${img.key}`} className="relative group aspect-square">
                <img src={img.preview} alt="" className="w-full h-full object-cover rounded-lg border border-gray-100" />
                <span className="absolute top-1 left-1 px-1.5 py-0.5 bg-amber-100 text-amber-700 text-[9px] font-bold rounded uppercase">
                  Novo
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
            <span className="text-sm">Dodajte slike sale (do 10)</span>
            <span className="text-xs text-gray-300">JPG, PNG, WebP · max 10MB po slici</span>
          </button>
        )}
      </div>

      {/* Video */}
      <div>
        <div className="flex items-center justify-between mb-2">
          <label className="text-xs font-semibold text-gray-500 uppercase tracking-wide">
            Video {hasVideo ? '(1/1)' : '(0/1)'}
          </label>
        </div>
        <input
          ref={videoInput}
          type="file"
          accept="video/mp4,video/webm,video/quicktime"
          className="hidden"
          onChange={handleVideo}
        />

        {serverVideo && (
          <div className="relative group rounded-xl overflow-hidden border border-gray-100">
            <video src={serverVideo.url} controls className="w-full max-h-48 object-cover bg-black" />
            <button
              type="button"
              onClick={() => deleteServerMedia(serverVideo.id)}
              className="absolute top-2 right-2 px-2 py-1 bg-red-500 text-white rounded-lg text-xs hidden group-hover:block"
            >
              Obriši video
            </button>
          </div>
        )}

        {pendingVideo && !serverVideo && (
          <div className="relative group rounded-xl overflow-hidden border border-gray-100">
            <video src={pendingVideo.preview} controls className="w-full max-h-48 object-cover bg-black" />
            <span className="absolute top-2 left-2 px-1.5 py-0.5 bg-amber-100 text-amber-700 text-[10px] font-bold rounded uppercase">
              Novo
            </span>
            <button
              type="button"
              onClick={() => removePending(pendingVideo.key)}
              className="absolute top-2 right-2 px-2 py-1 bg-red-500 text-white rounded-lg text-xs hidden group-hover:block"
            >
              Obriši video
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
            <span className="text-sm">Dodajte video tour sale (opciono)</span>
            <span className="text-xs text-gray-300">MP4, WebM · max 1 minut · max 200MB</span>
          </button>
        )}
      </div>

      {isLocal && pending.length > 0 && (
        <div className="p-3 bg-blue-50 border border-blue-100 rounded-xl text-xs text-blue-700">
          ℹ Ovi fajlovi će biti uploadovani kada kreirate oglas.
        </div>
      )}
    </div>
  )
}
