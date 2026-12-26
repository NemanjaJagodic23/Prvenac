import { useEffect } from 'react'
import StatsChart from './StatsChart'
import { t } from '../i18n'

// Window with one ad's daily chart. url: /api/ads/{id}/stats (owner) or /api/admin/ads/{id}/stats (admin).
export default function AdStatsModal({ ad, url, onClose }) {
  useEffect(() => {
    if (!ad) return
    const onKey = (e) => { if (e.key === 'Escape') onClose() }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [ad, onClose])

  if (!ad) return null

  return (
    <div className="fixed inset-0 z-[1000] bg-black/40 flex items-end sm:items-center justify-center p-2 sm:p-4" onClick={onClose}>
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="ad-stats-title"
        className="w-full max-w-3xl max-h-[92vh] overflow-y-auto bg-white rounded-2xl shadow-xl p-4 sm:p-6"
        onClick={e => e.stopPropagation()}
      >
        <div className="flex items-start justify-between gap-3 mb-4">
          <div className="min-w-0">
            <p className="text-xs font-semibold uppercase tracking-wide text-gray-400">{t('Statistics')}</p>
            <h2 id="ad-stats-title" className="text-base sm:text-lg font-bold text-gray-900 break-words">{ad.title}</h2>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label={t('Close')}
            className="shrink-0 w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-700"
          >
            ✕
          </button>
        </div>
        <StatsChart url={url} />
      </div>
    </div>
  )
}
