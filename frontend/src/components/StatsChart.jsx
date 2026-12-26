import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import api from '../api/axios'
import { t, locale } from '../i18n'

// Views and contact clicks per day, from an endpoint that returns
// data: [{ date, views, phone_clicks, email_clicks }] and meta: { days, totals, all_time }
// (GET /api/ads/{id}/stats, /api/admin/ads/{id}/stats, /api/admin/daily-views).
const RANGES = [7, 30, 90]

// 'YYYY-MM-DD' as a local date (new Date('2027-03-10') would be UTC midnight)
const toDate = (iso) => {
  const [y, m, d] = iso.split('-').map(Number)
  return new Date(y, m - 1, d)
}
const dayLabel = (iso, opts) => toDate(iso).toLocaleDateString(locale(), opts)
const num = (n) => (n ?? 0).toLocaleString(locale())

function Total({ label, value, sub, color }) {
  return (
    <div className="rounded-xl border border-gray-100 bg-gray-50 px-3 py-2">
      <p className="text-[10px] font-semibold uppercase tracking-wide text-gray-400">{label}</p>
      <p className={`text-lg font-bold ${color}`}>{value}</p>
      {sub && <p className="text-[10px] text-gray-400">{sub}</p>}
    </div>
  )
}

export default function StatsChart({ url }) {
  const [days, setDays] = useState(RANGES[1])
  const [result, setResult] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(false)
  const [active, setActive] = useState(null)       // index of the bar whose numbers are shown
  const [tipLeft, setTipLeft] = useState(0)        // tooltip position in px inside the plot
  const plotRef = useRef(null)
  const tipRef = useRef(null)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(false)
    setActive(null)
    api.get(url, { params: { days } })
      .then(res => { if (!cancelled) setResult({ series: res.data.data, meta: res.data.meta }) })
      .catch(() => { if (!cancelled) setError(true) })
      .finally(() => { if (!cancelled) setLoading(false) })
    return () => { cancelled = true }
  }, [url, days])

  const series = result?.series || []
  const totals = result?.meta?.totals
  const max = Math.max(1, ...series.map(d => d.views))
  // X axis: every day for 7, otherwise about 6 labels (the last day always)
  const labelEvery = series.length <= 7 ? 1 : Math.ceil(series.length / 6)
  const showLabel = (i) => i === series.length - 1 || (series.length - 1 - i) % labelEvery === 0
  // While another range loads, the cards keep the old numbers: show "…" instead, labelled with the new range
  const stale = loading && result?.meta?.days !== days
  const value = (n) => (stale ? '…' : num(n))
  const activeDay = active !== null ? series[active] : null

  // One tooltip for the active bar, centred over it but moved so it never leaves the plot —
  // measured in px, so it fits whatever the width of the window (320 px and up)
  useLayoutEffect(() => {
    if (activeDay === null || !plotRef.current || !tipRef.current) return
    const plotWidth = plotRef.current.clientWidth
    const tipWidth = tipRef.current.offsetWidth
    const center = ((active + 0.5) / series.length) * plotWidth
    setTipLeft(Math.max(0, Math.min(center - tipWidth / 2, plotWidth - tipWidth)))
  }, [active, activeDay, series.length])

  return (
    <div>
      <div className="flex items-center justify-between gap-3 flex-wrap mb-4">
        <div className="flex gap-1 bg-gray-100 rounded-lg p-0.5">
          {RANGES.map(r => (
            <button
              key={r}
              type="button"
              onClick={() => setDays(r)}
              className={`px-3 py-1 text-[11px] font-semibold rounded-md transition-all ${
                days === r ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'
              }`}
            >
              {t('{days} days', { days: r })}
            </button>
          ))}
        </div>
        {loading && <span className="text-xs text-gray-400">{t('Loading...')}</span>}
      </div>

      {error && !result && (
        <p className="py-10 text-center text-sm text-red-600">{t('Statistics could not be loaded.')}</p>
      )}

      {result && (
        <div className={loading ? 'opacity-60 transition-opacity' : 'transition-opacity'}>
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 mb-5">
            <Total label={t('Views')} value={value(totals?.views)} sub={t('last {days} days', { days })} color="text-blue-700" />
            <Total label={t('Phone clicks')} value={value(totals?.phone_clicks)} sub={t('last {days} days', { days })} color="text-emerald-700" />
            <Total label={t('Email clicks')} value={value(totals?.email_clicks)} sub={t('last {days} days', { days })} color="text-purple-700" />
            <Total label={t('Total views')} value={num(result.meta.all_time?.views)} sub={t('since the start')} color="text-gray-900" />
          </div>

          <div className="flex gap-2">
            {/* Y axis */}
            <div className="w-8 shrink-0 flex flex-col justify-between text-[9px] text-gray-300 text-right h-44">
              <span>{num(max)}</span>
              <span>{max >= 2 ? num(Math.round(max / 2)) : ''}</span>
              <span>0</span>
            </div>

            <div className="flex-1 min-w-0">
              <div ref={plotRef} className="relative h-44" onMouseLeave={() => setActive(null)}>
                <div className="absolute inset-0 flex flex-col justify-between pointer-events-none">
                  {[0, 1, 2].map(i => <div key={i} className="border-t border-gray-100" />)}
                </div>

                <div className={`absolute inset-0 flex items-end ${series.length > 40 ? 'gap-px' : 'gap-0.5 sm:gap-1'}`}>
                  {series.map((d, i) => (
                    <div
                      key={d.date}
                      className="flex-1 min-w-0 h-full flex items-end cursor-default"
                      onMouseEnter={() => setActive(i)}
                      onClick={() => setActive(a => (a === i ? null : i))}
                    >
                      <div
                        className={`w-full rounded-t-sm transition-colors ${
                          d.views > 0
                            ? (active === i ? 'bg-blue-700' : 'bg-blue-500')
                            : (active === i ? 'bg-gray-300' : 'bg-gray-100')
                        }`}
                        style={{ height: d.views > 0 ? `${Math.max(3, (d.views / max) * 100)}%` : '2px' }}
                      />
                    </div>
                  ))}
                </div>

                {activeDay && (
                  <div
                    ref={tipRef}
                    role="tooltip"
                    className="absolute bottom-full mb-1 bg-gray-900 text-white text-[11px] px-2.5 py-1.5 rounded-lg pointer-events-none shadow-lg z-10 whitespace-nowrap"
                    style={{ left: tipLeft, maxWidth: '100%' }}
                  >
                    <p className="font-bold mb-0.5">{dayLabel(activeDay.date, { weekday: 'short', day: 'numeric', month: 'short' })}</p>
                    <p>👁 {num(activeDay.views)} {t('views')}</p>
                    <p>📞 {num(activeDay.phone_clicks)} {t('calls')} · ✉️ {num(activeDay.email_clicks)} {t('emails')}</p>
                  </div>
                )}
              </div>

              {/* X axis */}
              <div className={`flex mt-1.5 ${series.length > 40 ? 'gap-px' : 'gap-0.5 sm:gap-1'}`}>
                {series.map((d, i) => (
                  <div key={d.date} className="flex-1 min-w-0 relative h-4">
                    {showLabel(i) && (
                      <span className="absolute right-0 text-[9px] sm:text-[10px] text-gray-400 whitespace-nowrap">
                        {dayLabel(d.date, { day: 'numeric', month: 'numeric' })}
                      </span>
                    )}
                  </div>
                ))}
              </div>
            </div>
          </div>

          {totals?.views === 0 && totals?.phone_clicks === 0 && totals?.email_clicks === 0 && (
            <p className="mt-3 text-center text-xs text-gray-400">{t('No visits in this period.')}</p>
          )}
        </div>
      )}
    </div>
  )
}
