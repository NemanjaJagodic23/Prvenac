import { useEffect, useState } from 'react'
import { t } from '../i18n'

// PWA install prompt:
// - Android/Chrome/Edge: uses the beforeinstallprompt event → clicking the button installs
// - iOS Safari: shows instructions (Share → Add to Home Screen) because iOS has no beforeinstallprompt
const DISMISS_KEY = 'pwa_install_dismissed_at'
const DISMISS_DAYS = 14

function wasRecentlyDismissed() {
  const ts = localStorage.getItem(DISMISS_KEY)
  if (!ts) return false
  const elapsedDays = (Date.now() - Number(ts)) / (1000 * 60 * 60 * 24)
  return elapsedDays < DISMISS_DAYS
}

function isIos() {
  return /iphone|ipad|ipod/i.test(navigator.userAgent) && !window.MSStream
}

function isInStandaloneMode() {
  return window.matchMedia('(display-mode: standalone)').matches
      || window.navigator.standalone === true
}

export default function InstallPrompt() {
  const [deferredPrompt, setDeferredPrompt] = useState(null)
  const [showIosHint, setShowIosHint] = useState(false)
  const [dismissed, setDismissed] = useState(false)

  useEffect(() => {
    // Already installed or recently dismissed? Do not show.
    if (isInStandaloneMode() || wasRecentlyDismissed()) {
      setDismissed(true)
      return
    }

    // Android / Chrome / Edge — capture the prompt event
    const onBeforeInstall = (e) => {
      e.preventDefault()
      setDeferredPrompt(e)
    }
    window.addEventListener('beforeinstallprompt', onBeforeInstall)

    // iOS — show the instructions after 8 seconds (so the user sees the site first)
    if (isIos() && !isInStandaloneMode()) {
      const t = setTimeout(() => setShowIosHint(true), 8000)
      return () => {
        clearTimeout(t)
        window.removeEventListener('beforeinstallprompt', onBeforeInstall)
      }
    }

    return () => window.removeEventListener('beforeinstallprompt', onBeforeInstall)
  }, [])

  const handleInstall = async () => {
    if (!deferredPrompt) return
    deferredPrompt.prompt()
    const choice = await deferredPrompt.userChoice
    if (choice.outcome === 'accepted') {
      setDeferredPrompt(null)
    } else {
      handleDismiss()
    }
  }

  const handleDismiss = () => {
    localStorage.setItem(DISMISS_KEY, String(Date.now()))
    setDismissed(true)
    setDeferredPrompt(null)
    setShowIosHint(false)
  }

  if (dismissed) return null
  if (!deferredPrompt && !showIosHint) return null

  return (
    <div className="fixed bottom-4 left-4 right-4 sm:left-auto sm:right-4 sm:max-w-sm z-50 bg-white rounded-2xl shadow-2xl border border-gray-100 p-4 animate-[slideUp_0.3s_ease-out]">
      <div className="flex items-start gap-3">
        <div className="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-blue-700 flex items-center justify-center shrink-0">
          <img src="/pwa-192x192.png" alt="" className="w-10 h-10 rounded-lg" />
        </div>
        <div className="flex-1 min-w-0">
          <p className="text-sm font-bold text-gray-900">{t('Install Nađi salu')}</p>
          {deferredPrompt ? (
            <p className="text-xs text-gray-500 mt-0.5 leading-relaxed">
              {t('Faster access — just like a real app. No App Store needed.')}
            </p>
          ) : (
            <p className="text-xs text-gray-500 mt-0.5 leading-relaxed">
              {t('Tap')} <span className="inline-block px-1.5 py-0.5 bg-gray-100 rounded text-[10px] font-semibold">{t('Share')}</span> {t('in Safari, then "Add to Home Screen".')}
            </p>
          )}

          <div className="flex gap-2 mt-3">
            {deferredPrompt && (
              <button
                onClick={handleInstall}
                className="px-4 py-1.5 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700 transition-colors"
              >
                {t('Install')}
              </button>
            )}
            <button
              onClick={handleDismiss}
              className="px-3 py-1.5 text-xs text-gray-400 hover:text-gray-700 transition-colors"
            >
              {t('Not now')}
            </button>
          </div>
        </div>
        <button
          onClick={handleDismiss}
          aria-label={t('Close')}
          className="text-gray-300 hover:text-gray-500 transition-colors shrink-0"
        >
          ✕
        </button>
      </div>
    </div>
  )
}
