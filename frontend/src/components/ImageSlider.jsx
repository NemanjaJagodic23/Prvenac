import { useState, useEffect, useRef, useCallback } from 'react'
import { t } from '../i18n'

const AUTOPLAY_MS = 5000

export default function ImageSlider({ images }) {
  const [current, setCurrent] = useState(0)
  const [paused, setPaused] = useState(false)
  const [animDir, setAnimDir] = useState(null) // 'left' | 'right'
  const timerRef = useRef(null)

  const goTo = useCallback((idx, dir = 'right') => {
    setAnimDir(dir)
    setCurrent(idx)
  }, [])

  const prev = useCallback(() => {
    goTo(current === 0 ? images.length - 1 : current - 1, 'left')
  }, [current, images.length, goTo])

  const next = useCallback(() => {
    goTo(current === images.length - 1 ? 0 : current + 1, 'right')
  }, [current, images.length, goTo])

  // Autoplay
  useEffect(() => {
    if (images.length <= 1 || paused) return
    timerRef.current = setInterval(next, AUTOPLAY_MS)
    return () => clearInterval(timerRef.current)
  }, [next, paused, images.length])

  if (!images.length) return null

  return (
    <div className="select-none">
      {/* Main image */}
      <div
        className="relative rounded-2xl overflow-hidden bg-gray-900 aspect-video"
        onMouseEnter={() => setPaused(true)}
        onMouseLeave={() => setPaused(false)}
      >
        <img
          key={current}
          src={images[current].url}
          alt=""
          className="w-full h-full object-cover"
          style={{ animation: 'sliderFadeIn 0.4s ease' }}
        />

        {/* Gradient overlays for arrows */}
        {images.length > 1 && (
          <>
            <div className="absolute inset-y-0 left-0 w-16 bg-gradient-to-r from-black/30 to-transparent" />
            <div className="absolute inset-y-0 right-0 w-16 bg-gradient-to-l from-black/30 to-transparent" />

            {/* Prev */}
            <button
              onClick={prev}
              className="absolute left-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-white/90 hover:bg-white shadow-md flex items-center justify-center text-gray-800 transition-all hover:scale-110"
            >
              ‹
            </button>

            {/* Next */}
            <button
              onClick={next}
              className="absolute right-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-white/90 hover:bg-white shadow-md flex items-center justify-center text-gray-800 transition-all hover:scale-110"
            >
              ›
            </button>

            {/* Dots */}
            <div className="absolute bottom-3 left-1/2 -translate-x-1/2 flex gap-1.5">
              {images.map((_, i) => (
                <button
                  key={i}
                  onClick={() => goTo(i)}
                  className={`rounded-full transition-all ${
                    i === current
                      ? 'w-5 h-2 bg-white'
                      : 'w-2 h-2 bg-white/50 hover:bg-white/80'
                  }`}
                />
              ))}
            </div>

            {/* Counter */}
            <div className="absolute top-3 right-3 px-2 py-0.5 bg-black/40 rounded-full text-white text-xs">
              {current + 1} / {images.length}
            </div>

            {/* Autoplay progress bar */}
            {!paused && (
              <div className="absolute bottom-0 left-0 h-0.5 bg-white/60" style={{
                animation: `sliderProgress ${AUTOPLAY_MS}ms linear`,
                animationPlayState: paused ? 'paused' : 'running',
              }} key={current} />
            )}
          </>
        )}
      </div>

      {/* Thumbnail strip */}
      {images.length > 1 && (
        <div className="flex gap-2 mt-2 overflow-x-auto pb-1 scrollbar-hide">
          {images.map((img, i) => (
            <button
              key={img.id}
              onClick={() => goTo(i)}
              className={`shrink-0 w-16 h-14 rounded-lg overflow-hidden border-2 transition-all ${
                i === current
                  ? 'border-blue-500 opacity-100'
                  : 'border-transparent opacity-60 hover:opacity-90'
              }`}
            >
              <img src={img.url} alt="" className="w-full h-full object-cover" />
            </button>
          ))}
        </div>
      )}

      <style>{`
        @keyframes sliderFadeIn {
          from { opacity: 0.6; transform: scale(1.02); }
          to   { opacity: 1;   transform: scale(1); }
        }
        @keyframes sliderProgress {
          from { width: 0%; }
          to   { width: 100%; }
        }
        .scrollbar-hide::-webkit-scrollbar { display: none; }
        .scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
      `}</style>
    </div>
  )
}
