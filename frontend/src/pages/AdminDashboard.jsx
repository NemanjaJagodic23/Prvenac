import { useState, useEffect } from 'react'
import { useNavigate } from 'react-router-dom'
import api from '../api/axios'
import { useAuth } from '../context/AuthContext'
import Pagination from '../components/Pagination'
import TableScroll from '../components/TableScroll'
import DatePicker from '../components/DatePicker'
import Logo from '../components/Logo'
import { t, tc, tn, locale } from '../i18n'
import LanguageSwitcher from '../components/LanguageSwitcher'
import StatsChart from '../components/StatsChart'
import AdStatsModal from '../components/AdStatsModal'

const EVENT_LABELS = {
  get wedding() { return t('Wedding') },
  get birthday_child() { return t("Children's birthday") },
  get birthday_adult() { return t('Private celebration') },
  get corporate() { return t('Corporate event') },
  get baptism() { return t('Christening') },
  get prom() { return t('Prom') },
  get anniversary() { return t('Anniversary') },
}

const PLAN_LABELS = {
  get monthly() { return t('1 month') },
  get quarterly() { return t('3 months') },
  get semi_annual() { return t('6 months') },
  get annual() { return t('1 year') },
}

const inputCls = 'px-3 py-2 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white'

function FilterBar({ children, onClear, hasFilters }) {
  return (
    <div className="px-4 py-3 bg-gray-50 border-b border-gray-100 flex items-center gap-2 flex-wrap">
      {children}
      {hasFilters && (
        <button
          onClick={onClear}
          className="text-xs text-gray-400 hover:text-red-500 transition-colors ml-auto"
        >
          {t('✕ Clear filters')}
        </button>
      )}
    </div>
  )
}

function StatCard({ label, value, sub, color = 'gray' }) {
  const colors = {
    gray:   'bg-white border-gray-100',
    blue:   'bg-blue-50 border-blue-100',
    green:  'bg-emerald-50 border-emerald-100',
    amber:  'bg-amber-50 border-amber-100',
    purple: 'bg-purple-50 border-purple-100',
  }
  return (
    <div className={`rounded-2xl border p-5 ${colors[color]}`}>
      <p className="text-xs font-semibold text-gray-500 uppercase tracking-wide">{label}</p>
      <p className="text-2xl font-bold text-gray-900 mt-1">{value}</p>
      {sub && <p className="text-xs text-gray-400 mt-1">{sub}</p>}
    </div>
  )
}

const TABS = [
  { key: 'overview',   get label() { return t('Overview') } },
  { key: 'moderation', get label() { return t('Pending') } },
  { key: 'users',      get label() { return t('Users') } },
  { key: 'ads',        get label() { return t('Listings') } },
  { key: 'payments',   get label() { return t('Payments') } },
]

export default function AdminDashboard() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const [tab, setTab] = useState('overview')
  const [data, setData] = useState({})
  const [loading, setLoading] = useState(true)

  // Pagination state per tab
  const [usersPage,    setUsersPage]    = useState(1)
  const [adsPage,      setAdsPage]      = useState(1)
  const [paymentsPage, setPaymentsPage] = useState(1)
  const [usersMeta,    setUsersMeta]    = useState(null)
  const [adsMeta,      setAdsMeta]      = useState(null)
  const [paymentsMeta, setPaymentsMeta] = useState(null)
  const [tabLoading,   setTabLoading]   = useState(false)

  // Revenue chart filter — All / Venues / Bands
  const [revenueFilter, setRevenueFilter] = useState('all')

  // Filter state per tab — separate "live" (input) and "applied" (debounced for search)
  const [usersFilters,    setUsersFilters]    = useState({ search: '', role: '' })
  const [adsFilters,      setAdsFilters]      = useState({ search: '', city: '', status: '', type: '' })
  const [paymentsFilters, setPaymentsFilters] = useState({ search: '', plan: '', date_from: '', date_to: '', sponsored: '' })
  const [adminCities,     setAdminCities]     = useState([])
  const [adsSort,         setAdsSort]         = useState('revenue') // revenue | views
  const [statsAd,         setStatsAd]         = useState(null)      // ad whose daily chart is open

  // Moderation
  const [modFilters,    setModFilters]    = useState({ search: '', status: 'pending', type: '' })
  const [modPage,       setModPage]       = useState(1)
  const [modMeta,       setModMeta]       = useState(null)
  const [modCounts,     setModCounts]     = useState({ pending: 0, approved: 0, rejected: 0 })
  const [modBusy,       setModBusy]       = useState(null) // id of the ad being processed
  const [rejectingId,   setRejectingId]   = useState(null)
  const [rejectReason,  setRejectReason]  = useState('')

  // Load cities once (for the ads filter) — only cities that have ads, alphabetically,
  // instead of all cities in Serbia (dropdown too long)
  useEffect(() => {
    if (!user?.is_admin) return
    api.get('/api/admin/by-city').then(res => setAdminCities(
      (res.data.data || []).map(c => c.city).sort((a, b) => a.localeCompare(b, 'sr-Latn'))
    ))
  }, [user])

  // Debounce search — moves the input into the "applied" filter after 400ms
  const [usersSearchDebounced,    setUsersSearchDebounced]    = useState('')
  const [adsSearchDebounced,      setAdsSearchDebounced]      = useState('')
  const [paymentsSearchDebounced, setPaymentsSearchDebounced] = useState('')
  const [modSearchDebounced,      setModSearchDebounced]      = useState('')

  useEffect(() => {
    const t = setTimeout(() => { setUsersSearchDebounced(usersFilters.search); setUsersPage(1) }, 400)
    return () => clearTimeout(t)
  }, [usersFilters.search])

  useEffect(() => {
    const t = setTimeout(() => { setAdsSearchDebounced(adsFilters.search); setAdsPage(1) }, 400)
    return () => clearTimeout(t)
  }, [adsFilters.search])

  useEffect(() => {
    const t = setTimeout(() => { setPaymentsSearchDebounced(paymentsFilters.search); setPaymentsPage(1) }, 400)
    return () => clearTimeout(t)
  }, [paymentsFilters.search])

  useEffect(() => {
    const t = setTimeout(() => { setModSearchDebounced(modFilters.search); setModPage(1) }, 400)
    return () => clearTimeout(t)
  }, [modFilters.search])

  useEffect(() => { setModPage(1) }, [modFilters.status, modFilters.type])

  // Reset pagination when some other filter changes
  useEffect(() => { setUsersPage(1) }, [usersFilters.role])
  useEffect(() => { setAdsPage(1) }, [adsFilters.city, adsFilters.status, adsFilters.type])
  useEffect(() => { setPaymentsPage(1) }, [paymentsFilters.plan, paymentsFilters.date_from, paymentsFilters.date_to, paymentsFilters.sponsored])

  // Overview data (cards, charts) — loaded once
  useEffect(() => {
    if (!user?.is_admin) {
      navigate('/')
      return
    }
    setLoading(true)
    Promise.all([
      api.get('/api/admin/overview'),
      api.get('/api/admin/by-city'),
      api.get('/api/admin/by-event-type'),
      api.get('/api/admin/monthly-revenue'),
    ]).then(([overview, byCity, byType, monthly]) => {
      setData(d => ({
        ...d,
        overview: overview.data.data,
        cities:   byCity.data.data,
        types:    byType.data.data,
        monthly:  monthly.data.data,
      }))
    }).finally(() => setLoading(false))
  }, [user, navigate])

  // Users — refetch on page/filter change
  useEffect(() => {
    if (tab !== 'users') return
    setTabLoading(true)
    const qs = new URLSearchParams({ page: usersPage, per_page: 15 })
    if (usersSearchDebounced) qs.set('search', usersSearchDebounced)
    if (usersFilters.role)    qs.set('role', usersFilters.role)
    api.get(`/api/admin/top-users?${qs}`)
      .then(res => {
        setData(d => ({ ...d, users: res.data.data }))
        setUsersMeta(res.data.meta)
      })
      .finally(() => setTabLoading(false))
  }, [tab, usersPage, usersSearchDebounced, usersFilters.role])

  // Ads — refetch on page/filter change
  useEffect(() => {
    if (tab !== 'ads') return
    setTabLoading(true)
    const qs = new URLSearchParams({ page: adsPage, per_page: 15 })
    if (adsSearchDebounced) qs.set('search', adsSearchDebounced)
    if (adsFilters.city)    qs.set('city', adsFilters.city)
    if (adsFilters.status)  qs.set('status', adsFilters.status)
    if (adsFilters.type)    qs.set('type', adsFilters.type)
    if (adsSort !== 'revenue') qs.set('sort', adsSort)
    api.get(`/api/admin/top-ads?${qs}`)
      .then(res => {
        setData(d => ({ ...d, ads: res.data.data }))
        setAdsMeta(res.data.meta)
      })
      .finally(() => setTabLoading(false))
  }, [tab, adsPage, adsSearchDebounced, adsFilters.city, adsFilters.status, adsFilters.type, adsSort])

  // Payments — refetch on page/filter change
  useEffect(() => {
    if (tab !== 'payments') return
    setTabLoading(true)
    const qs = new URLSearchParams({ page: paymentsPage, per_page: 25 })
    if (paymentsSearchDebounced) qs.set('search', paymentsSearchDebounced)
    if (paymentsFilters.plan)      qs.set('plan', paymentsFilters.plan)
    if (paymentsFilters.date_from) qs.set('date_from', paymentsFilters.date_from)
    if (paymentsFilters.date_to)   qs.set('date_to', paymentsFilters.date_to)
    if (paymentsFilters.sponsored) qs.set('sponsored', paymentsFilters.sponsored)
    api.get(`/api/admin/payments?${qs}`)
      .then(res => {
        setData(d => ({ ...d, payments: res.data.data }))
        setPaymentsMeta(res.data.meta)
      })
      .finally(() => setTabLoading(false))
  }, [tab, paymentsPage, paymentsSearchDebounced, paymentsFilters.plan, paymentsFilters.date_from, paymentsFilters.date_to, paymentsFilters.sponsored])

  // Moderation — refetch on page/filter change
  const fetchModeration = () => {
    setTabLoading(true)
    const qs = new URLSearchParams({ page: modPage, per_page: 10 })
    if (modSearchDebounced) qs.set('search', modSearchDebounced)
    if (modFilters.status)  qs.set('status', modFilters.status)
    if (modFilters.type)    qs.set('type', modFilters.type)
    return api.get(`/api/admin/moderation?${qs}`)
      .then(res => {
        setData(d => ({ ...d, moderation: res.data.data }))
        setModMeta(res.data.meta)
        setModCounts(res.data.meta.counts)
      })
      .finally(() => setTabLoading(false))
  }

  // Load the pending count right when entering the admin (for the tab badge)
  useEffect(() => {
    if (!user?.is_admin) return
    api.get('/api/admin/moderation?per_page=1&status=pending')
      .then(res => setModCounts(res.data.meta.counts))
      .catch(() => {})
  }, [user])

  useEffect(() => {
    if (tab !== 'moderation') return
    fetchModeration()
  }, [tab, modPage, modSearchDebounced, modFilters.status, modFilters.type])

  const handleApprove = async (id) => {
    setModBusy(id)
    try {
      await api.post(`/api/admin/ads/${id}/approve`)
      await fetchModeration()
    } finally {
      setModBusy(null)
    }
  }

  const handleReject = async (id) => {
    if (!rejectReason.trim()) return
    setModBusy(id)
    try {
      await api.post(`/api/admin/ads/${id}/reject`, { reason: rejectReason.trim() })
      setRejectingId(null)
      setRejectReason('')
      await fetchModeration()
    } finally {
      setModBusy(null)
    }
  }

  const handleLogout = async () => {
    await logout()
    navigate('/')
  }

  if (!user?.is_admin) return null

  return (
    <div className="min-h-screen bg-slate-50">
      {/* Header */}
      <header className="bg-gray-900 text-white">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-3">
          <div className="flex items-center gap-3 min-w-0">
            {/* On a phone only the icon, no text — so the header is not wider than the screen */}
              <Logo size="md" tone="light" textClassName="hidden sm:inline-flex" />
            <span className="px-2 py-0.5 bg-amber-500 text-xs font-bold rounded">ADMIN</span>
          </div>
          <div className="flex items-center gap-3 sm:gap-4 shrink-0">
            <span className="text-xs text-gray-400 hidden sm:block">{user.email}</span>
            <LanguageSwitcher tone="dark" />
            <button onClick={() => navigate('/')} className="text-xs text-gray-300 hover:text-white">
              {t('← To the site')}
            </button>
            <button onClick={handleLogout} className="px-3 py-1.5 text-xs font-semibold border border-gray-600 rounded-lg hover:bg-gray-800">
              {t('Log out')}
            </button>
          </div>
        </div>
      </header>

      {/* Tabs — on a narrow screen the bar has its own horizontal scroll, the page does not */}
      <div className="bg-white border-b border-gray-100">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 flex gap-1 overflow-x-auto whitespace-nowrap">
          {TABS.map(tb => (
            <button
              key={tb.key}
              onClick={() => setTab(tb.key)}
              className={`shrink-0 px-3 sm:px-4 py-3 text-sm font-semibold border-b-2 transition-colors flex items-center gap-2 ${
                tab === tb.key
                  ? 'border-blue-600 text-blue-600'
                  : 'border-transparent text-gray-500 hover:text-gray-900'
              }`}
            >
              {tb.label}
              {tb.key === 'moderation' && modCounts.pending > 0 && (
                <span className="px-1.5 py-0.5 bg-yellow-100 text-yellow-800 text-[10px] font-bold rounded">
                  {modCounts.pending}
                </span>
              )}
            </button>
          ))}
        </div>
      </div>

      <div className="max-w-7xl mx-auto px-4 sm:px-6 py-6 sm:py-8">
        {loading && (
          <div className="text-center py-20 text-gray-300 text-sm">{t('Loading statistics...')}</div>
        )}
        {!loading && tabLoading && tab !== 'overview' && (
          <div className="text-center py-3 text-gray-300 text-xs">
            <div className="inline-flex items-center gap-2">
              <div className="w-3 h-3 border-2 border-blue-500 border-t-transparent rounded-full animate-spin" />
              {t('Loading...')}
            </div>
          </div>
        )}

        {!loading && tab === 'overview' && data.overview && (
          <div className="space-y-6">
            {/* Short statistics row — at the top */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
              <StatCard label={t('Total users')}  value={data.overview.users_count}     sub={t('+ {admins_count} admin', { admins_count: data.overview.admins_count })} color="blue" />
              <StatCard label={t('Active listings')}   value={data.overview.active_ads_count} sub={t('/ {count} total', { count: data.overview.ads_count })} color="green" />
              <StatCard label={t('Sponsored')}      value={data.overview.sponsored_ads_count} sub={t('currently active')} color="amber" />
              <StatCard label={t('Total revenue')}     value={`${Math.round(data.overview.total_revenue).toLocaleString(locale())} RSD`} sub={t('{payments_count} payments', { payments_count: data.overview.payments_count })} color="purple" />
            </div>

            {/* ── MAIN CHART: revenue by month ── */}
            {data.monthly?.length > 0 && (() => {
              // Compute the displayed values according to the filter
              const getValue = (m) => {
                if (revenueFilter === 'venue') return Number(m.revenue_venue) || 0
                if (revenueFilter === 'band')  return Number(m.revenue_band)  || 0
                return Number(m.revenue) || 0
              }
              const max = Math.max(...data.monthly.map(getValue))
              const totalRev = data.monthly.reduce((s, m) => s + getValue(m), 0)
              const avgRev = totalRev / data.monthly.length
              const monthNames = [t('Jan'),t('Feb'),t('Mar'),t('Apr'),t('May'),t('June'),t('July'),t('Aug'),t('Sep'),t('Oct'),t('Nov'),t('Dec')]
              return (
                <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-6 overflow-hidden">
                  <div className="flex items-baseline justify-between mb-1 flex-wrap gap-2">
                    <h2 className="text-xl font-bold text-gray-900">{t('Revenue by month')}</h2>
                    <div className="flex gap-5 text-xs items-center flex-wrap">
                      {/* Toggle filter All / Venues / Bands */}
                      <div className="flex gap-1 bg-gray-100 rounded-lg p-0.5">
                        {[
                          { key: 'all',   label: t('All') },
                          { key: 'venue', label: t('🏛 Venues') },
                          { key: 'band',  label: t('🎵 Bands') },
                        ].map(opt => (
                          <button
                            key={opt.key}
                            onClick={() => setRevenueFilter(opt.key)}
                            className={`px-3 py-1 text-[11px] font-semibold rounded-md transition-all ${
                              revenueFilter === opt.key
                                ? 'bg-white text-gray-900 shadow-sm'
                                : 'text-gray-500 hover:text-gray-700'
                            }`}
                          >
                            {opt.label}
                          </button>
                        ))}
                      </div>
                      <div>
                        <span className="text-gray-400">{t('Total:')} </span>
                        <span className="font-bold text-gray-900">{Math.round(totalRev).toLocaleString(locale())} RSD</span>
                      </div>
                      <div>
                        <span className="text-gray-400">{t('Average:')} </span>
                        <span className="font-bold text-gray-900">{Math.round(avgRev).toLocaleString(locale())} RSD</span>
                      </div>
                    </div>
                  </div>
                  <p className="text-xs text-gray-400 mb-6">
                    {t('Last 12 months')}
                    {revenueFilter === 'all' && (
                      <span className="ml-2">· <span className="inline-block w-2 h-2 rounded-sm bg-blue-500 align-middle" /> {t('Venues')} <span className="inline-block w-2 h-2 rounded-sm bg-purple-500 align-middle" /> {t('Bands')}</span>
                    )}
                  </p>

                  {/* The chart itself */}
                  <div className="flex gap-2 sm:gap-3">
                    {/* Y-axis labels */}
                    <div className="w-10 sm:w-14 shrink-0 flex flex-col justify-between text-[9px] sm:text-[10px] text-gray-300 text-right pr-1 h-72">
                      <span>{Math.round(max).toLocaleString(locale())}</span>
                      <span>{Math.round(max * 0.75).toLocaleString(locale())}</span>
                      <span>{Math.round(max * 0.5).toLocaleString(locale())}</span>
                      <span>{Math.round(max * 0.25).toLocaleString(locale())}</span>
                      <span>0</span>
                    </div>

                    {/* Plot area */}
                    <div className="flex-1 min-w-0 flex flex-col">
                      {/* Bars container with grid lines */}
                      <div className="relative h-72">
                        {/* Grid lines */}
                        <div className="absolute inset-0 flex flex-col justify-between pointer-events-none">
                          {[0, 1, 2, 3, 4].map(i => (
                            <div key={i} className="border-t border-gray-100" />
                          ))}
                        </div>

                        {/* Bars */}
                        <div className="absolute inset-0 flex items-end gap-1 sm:gap-2">
                          {data.monthly.map(m => {
                            const venue = Number(m.revenue_venue) || 0
                            const band  = Number(m.revenue_band)  || 0
                            const total = venue + band
                            const value = revenueFilter === 'venue' ? venue : revenueFilter === 'band' ? band : total
                            const h = max > 0 ? Math.max(2, (value / max) * 100) : 2

                            return (
                              <div key={m.month} className="flex-1 min-w-0 group relative" style={{ height: `${h}%` }}>
                                {/* Stacked bars — All: venue + band in different colours */}
                                {revenueFilter === 'all' && total > 0 ? (
                                  <div className="absolute inset-0 flex flex-col-reverse rounded-t-md overflow-hidden shadow-sm">
                                    {venue > 0 && (
                                      <div
                                        className="bg-gradient-to-t from-blue-600 to-blue-400 hover:from-blue-700 hover:to-blue-500 transition-all"
                                        style={{ height: `${(venue / total) * 100}%` }}
                                      />
                                    )}
                                    {band > 0 && (
                                      <div
                                        className="bg-gradient-to-t from-purple-600 to-purple-400 hover:from-purple-700 hover:to-purple-500 transition-all"
                                        style={{ height: `${(band / total) * 100}%` }}
                                      />
                                    )}
                                  </div>
                                ) : (
                                  <div className={`absolute inset-0 rounded-t-md shadow-sm transition-all bg-gradient-to-t ${
                                    revenueFilter === 'band'
                                      ? 'from-purple-600 to-purple-400 hover:from-purple-700 hover:to-purple-500'
                                      : 'from-blue-600 to-blue-400 hover:from-blue-700 hover:to-blue-500'
                                  }`} />
                                )}
                                {/* Tooltip */}
                                <div className="absolute -top-20 left-1/2 -translate-x-1/2 bg-gray-900 text-white text-xs px-3 py-2 rounded-lg opacity-0 group-hover:opacity-100 whitespace-nowrap pointer-events-none transition-opacity shadow-lg z-10">
                                  {revenueFilter === 'all' ? (
                                    <>
                                      <p className="font-bold mb-1">{Math.round(total).toLocaleString(locale())} RSD</p>
                                      <p className="text-[10px]"><span className="inline-block w-2 h-2 rounded-sm bg-blue-400 mr-1" />{t('Venues:')} {Math.round(venue).toLocaleString(locale())}</p>
                                      <p className="text-[10px]"><span className="inline-block w-2 h-2 rounded-sm bg-purple-400 mr-1" />{t('Bands:')} {Math.round(band).toLocaleString(locale())}</p>
                                    </>
                                  ) : (
                                    <>
                                      <p className="font-bold">{Math.round(value).toLocaleString(locale())} RSD</p>
                                      <p className="text-[10px] text-gray-300">
                                        {revenueFilter === 'venue' ? m.count_venue : m.count_band} {t('payments')}
                                      </p>
                                    </>
                                  )}
                                </div>
                              </div>
                            )
                          })}
                        </div>
                      </div>

                      {/* X-axis labels */}
                      <div className="flex gap-1 sm:gap-2 mt-2 overflow-hidden">
                        {data.monthly.map(m => {
                          const [year, month] = m.month.split('-')
                          const monthLabel = monthNames[parseInt(month) - 1]
                          return (
                            <div key={m.month} className="flex-1 min-w-0 text-center">
                              <span className="text-[9px] sm:text-[11px] font-medium text-gray-600">{monthLabel}</span>
                              <span className="block text-[9px] text-gray-300">{year.slice(2)}</span>
                            </div>
                          )
                        })}
                      </div>
                    </div>
                  </div>
                </div>
              )
            })()}

            {/* Two charts side by side: cities + celebration types */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
              {/* Ads by city */}
              {data.cities && (() => {
                const maxCity = Math.max(...data.cities.map(c => c.count))
                const totalCities = data.cities.reduce((s, c) => s + c.count, 0)
                return (
                  <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
                    <h3 className="text-base font-bold text-gray-900 mb-1">{t('Listings by city')}</h3>
                    <p className="text-xs text-gray-400 mb-4">
                      {tn(totalCities, '{n} listing|{n} listings')} {tn(data.cities.length, 'in {n} city|in {n} cities')}
                    </p>
                    <div className="space-y-2">
                      {data.cities.slice(0, 10).map(c => {
                        const pct = (c.count / maxCity) * 100
                        return (
                          <div key={c.city}>
                            <div className="flex items-center justify-between mb-1">
                              <span className="text-xs font-medium text-gray-700">{c.city}</span>
                              <span className="text-xs font-bold text-gray-900">{c.count}</span>
                            </div>
                            <div className="h-2 bg-gray-100 rounded-full overflow-hidden">
                              <div
                                className="h-full bg-gradient-to-r from-blue-500 to-blue-400 rounded-full transition-all"
                                style={{ width: `${pct}%` }}
                              />
                            </div>
                          </div>
                        )
                      })}
                    </div>
                  </div>
                )
              })()}

              {/* Ads by celebration type */}
              {data.types && (() => {
                const maxType = Math.max(...data.types.map(t => t.count))
                return (
                  <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
                    <h3 className="text-base font-bold text-gray-900 mb-1">{t('By type of celebration')}</h3>
                    <p className="text-xs text-gray-400 mb-4">{t('Venues can belong to several categories')}</p>
                    <div className="space-y-2">
                      {data.types.map(t => {
                        const pct = maxType > 0 ? (t.count / maxType) * 100 : 0
                        return (
                          <div key={t.key}>
                            <div className="flex items-center justify-between mb-1">
                              <span className="text-xs font-medium text-gray-700">{t.label}</span>
                              <span className="text-xs font-bold text-gray-900">{t.count}</span>
                            </div>
                            <div className="h-2 bg-gray-100 rounded-full overflow-hidden">
                              <div
                                className="h-full bg-gradient-to-r from-purple-500 to-purple-400 rounded-full transition-all"
                                style={{ width: `${pct}%` }}
                              />
                            </div>
                          </div>
                        )
                      })}
                    </div>
                  </div>
                )
              })()}
            </div>

            {/* Traffic analytics */}
            <div className="grid grid-cols-2 lg:grid-cols-5 gap-3">
              <StatCard
                label={t('Views today')}
                value={(data.overview.views_today ?? 0).toLocaleString(locale())}
                color="blue"
              />
              <StatCard
                label={t('Views (30 days)')}
                value={(data.overview.views_30d ?? 0).toLocaleString(locale())}
                color="blue"
              />
              <StatCard
                label={t('Total views')}
                value={(data.overview.views_total ?? 0).toLocaleString(locale())}
              />
              <StatCard
                label={t('Phone clicks (30d)')}
                value={(data.overview.phone_clicks_30d ?? 0).toLocaleString(locale())}
                color="green"
              />
              <StatCard
                label={t('Email clicks (30d)')}
                value={(data.overview.email_clicks_30d ?? 0).toLocaleString(locale())}
                color="purple"
              />
            </div>

            {/* Views per day, whole site */}
            <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-6">
              <h2 className="text-xl font-bold text-gray-900 mb-1">{t('Views by day')}</h2>
              <p className="text-xs text-gray-400 mb-4">{t('All listings together. Open a listing in the Listings tab to see its own chart.')}</p>
              <StatsChart url="/api/admin/daily-views" />
            </div>

            {/* Bottom statistics row */}
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-3">
              <StatCard label={t('Revenue in 30 days')}   value={`${Math.round(data.overview.month_revenue).toLocaleString(locale())} RSD`} />
              <StatCard label={t('Revenue in 12 months')} value={`${Math.round(data.overview.year_revenue).toLocaleString(locale())} RSD`} />
              <StatCard label={t('Total payments')}    value={data.overview.payments_count} />
            </div>
          </div>
        )}

        {!loading && tab === 'moderation' && (
          <div className="space-y-4">
            {/* Status filter — with a count for each */}
            <div className="bg-white rounded-2xl border border-gray-100 p-2 flex gap-1">
              {[
                { key: 'pending',  label: t('⏳ Pending'), count: modCounts.pending,  color: 'yellow' },
                { key: 'approved', label: t('✓ Approved'),     count: modCounts.approved, color: 'emerald' },
                { key: 'rejected', label: tc('plural', '✕ Rejected'),     count: modCounts.rejected, color: 'red' },
              ].map(opt => {
                const active = modFilters.status === opt.key
                const colorMap = {
                  yellow:  active ? 'bg-yellow-100 text-yellow-800'   : 'text-gray-500 hover:bg-gray-50',
                  emerald: active ? 'bg-emerald-100 text-emerald-800' : 'text-gray-500 hover:bg-gray-50',
                  red:     active ? 'bg-red-100 text-red-800'         : 'text-gray-500 hover:bg-gray-50',
                }
                return (
                  <button
                    key={opt.key}
                    onClick={() => setModFilters(f => ({ ...f, status: opt.key }))}
                    className={`flex-1 px-2 sm:px-4 py-2.5 rounded-xl text-xs sm:text-sm font-semibold transition-colors ${colorMap[opt.color]}`}
                  >
                    {opt.label}
                    <span className="ml-2 text-xs opacity-70">({opt.count})</span>
                  </button>
                )
              })}
            </div>

            {/* Filter bar */}
            <div className="bg-white rounded-2xl border border-gray-100 p-3 flex items-center gap-2 flex-wrap">
              <input
                type="text"
                value={modFilters.search}
                onChange={e => setModFilters(f => ({ ...f, search: e.target.value }))}
                placeholder={t('🔍 Search by name, owner, city...')}
                className={`${inputCls} flex-1 min-w-[200px]`}
              />
              <select
                value={modFilters.type}
                onChange={e => setModFilters(f => ({ ...f, type: e.target.value }))}
                className={inputCls}
              >
                <option value="">{t('All types')}</option>
                <option value="venue">{t('🏛 Venues')}</option>
                <option value="band">{t('🎵 Bands')}</option>
              </select>
            </div>

            {/* Ad cards */}
            {data.moderation?.length === 0 && (
              <div className="bg-white rounded-2xl border border-gray-100 p-12 text-center">
                <p className="text-gray-400 text-sm">
                  {modFilters.status === 'pending'
                    ? t('🎉 No listings are waiting for moderation.')
                    : t('No listings match these filters.')}
                </p>
              </div>
            )}

            {data.moderation?.map(a => (
              <div key={a.id} className="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div className="p-5">
                  <div className="flex items-start justify-between gap-4 mb-4">
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center gap-2 mb-2 flex-wrap">
                        <span className={`text-[10px] px-1.5 py-0.5 rounded font-bold ${
                          a.type === 'band' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700'
                        }`}>
                          {a.type === 'band' ? t('🎵 BAND') : t('🏛 VENUE')}
                        </span>
                        {a.status === 'pending' && (
                          <span className="text-[10px] px-1.5 py-0.5 rounded font-bold bg-yellow-100 text-yellow-800">{t('⏳ PENDING')}</span>
                        )}
                        {a.status === 'approved' && (
                          <span className="text-[10px] px-1.5 py-0.5 rounded font-bold bg-emerald-100 text-emerald-800">{t('✓ APPROVED')}</span>
                        )}
                        {a.status === 'rejected' && (
                          <span className="text-[10px] px-1.5 py-0.5 rounded font-bold bg-red-100 text-red-700">{t('✕ REJECTED')}</span>
                        )}
                        {a.is_paid ? (
                          <span className="text-[10px] px-1.5 py-0.5 rounded font-bold bg-blue-50 text-blue-700">
                            {t('💳 Paid until')} {new Date(a.paid_until).toLocaleDateString(locale())}
                          </span>
                        ) : (
                          <span className="text-[10px] px-1.5 py-0.5 rounded font-bold bg-gray-100 text-gray-500">{t('Not paid')}</span>
                        )}
                        {a.is_sponsored && (
                          <span className="text-[10px] px-1.5 py-0.5 rounded font-bold bg-amber-500 text-white">
                            {t('⭐ Sponsored until')} {new Date(a.sponsored_until).toLocaleDateString(locale())}
                          </span>
                        )}
                        <span className="text-[11px] text-gray-400">
                          {new Date(a.created_at).toLocaleDateString(locale(), { day: 'numeric', month: 'short', year: 'numeric' })}
                        </span>
                      </div>
                      <h3 className="text-lg font-bold text-gray-900">{a.title}</h3>
                      <p className="text-xs text-gray-500 mt-0.5">
                        {a.location}{a.address ? ` — ${a.address}` : ''}
                        {a.capacity && <span className="ml-2">· {a.capacity} {t('seats')}{a.min_guests ? t(' (min {min_guests})', { min_guests: a.min_guests }) : ''}</span>}
                      </p>
                    </div>
                    <button
                      onClick={() => navigate(`/listing/${a.id}`)}
                      className="px-3 py-1.5 text-xs font-medium border border-gray-200 rounded-lg text-gray-600 hover:bg-gray-50 shrink-0"
                    >
                      {t('View →')}
                    </button>
                  </div>

                  {/* Owner */}
                  {a.owner && (
                    <div className="bg-gray-50 rounded-xl p-3 mb-3 flex items-center justify-between gap-3 flex-wrap">
                      <div>
                        <p className="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">{t('Listing owner')}</p>
                        <p className="text-sm font-medium text-gray-900">{a.owner.name}</p>
                        <p className="text-xs text-gray-500">{a.owner.email}</p>
                      </div>
                      <div className="text-right">
                        <p className="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">{t('Contact from the listing')}</p>
                        <p className="text-sm text-gray-900">{a.contact_phone || '—'}</p>
                        <p className="text-xs text-gray-500">{a.contact_email || '—'}</p>
                      </div>
                    </div>
                  )}

                  {/* Media gallery */}
                  {a.media?.length > 0 && (
                    <div className="flex gap-2 mb-3 overflow-x-auto pb-1">
                      {a.media.slice(0, 8).map(m => (
                        m.type === 'image' ? (
                          <img
                            key={m.id}
                            src={m.url}
                            alt=""
                            className="w-24 h-24 object-cover rounded-lg shrink-0 border border-gray-200"
                          />
                        ) : (
                          <div key={m.id} className="w-24 h-24 rounded-lg shrink-0 border border-gray-200 bg-gray-900 flex items-center justify-center text-white text-xs">
                            {t('🎬 Video')}
                          </div>
                        )
                      ))}
                    </div>
                  )}
                  {(!a.media || a.media.length === 0) && (
                    <p className="text-xs text-orange-600 bg-orange-50 border border-orange-100 rounded-lg p-2 mb-3">
                      {t('⚠ The listing has no photos.')}
                    </p>
                  )}

                  {/* Description */}
                  {a.content && (
                    <p className="text-sm text-gray-700 mb-3 line-clamp-3 whitespace-pre-line">{a.content}</p>
                  )}

                  {/* Map link */}
                  {a.latitude && a.longitude && (
                    <a
                      href={`https://www.google.com/maps?q=${a.latitude},${a.longitude}`}
                      target="_blank"
                      rel="noreferrer"
                      className="inline-flex items-center gap-1 text-xs text-blue-600 hover:underline mb-3"
                    >
                      {t('📍 Open the location on the map (')}{a.latitude.toFixed(5)}, {a.longitude.toFixed(5)})
                    </a>
                  )}

                  {/* Tags */}
                  <div className="flex flex-wrap gap-1 mb-1">
                    {a.event_types?.map(et => (
                      <span key={et} className="text-[10px] px-2 py-0.5 bg-blue-50 text-blue-700 rounded-full">
                        {EVENT_LABELS[et] || et}
                      </span>
                    ))}
                    <span className="text-[10px] px-2 py-0.5 bg-gray-100 text-gray-600 rounded-full">
                      {tn(a.pricing_rules_count, '{n} price rule|{n} price rules')}
                    </span>
                  </div>

                  {/* Rejection reason */}
                  {a.status === 'rejected' && a.rejection_reason && (
                    <div className="mt-3 p-3 bg-red-50 border border-red-100 rounded-xl">
                      <p className="text-[10px] font-semibold text-red-700 uppercase tracking-wide mb-1">{t('Rejection reason')}</p>
                      <p className="text-sm text-red-700">{a.rejection_reason}</p>
                    </div>
                  )}
                </div>

                {/* Actions */}
                {a.status === 'pending' && (
                  <div className="border-t border-gray-100 bg-gray-50 px-5 py-3">
                    {rejectingId === a.id ? (
                      <div className="flex items-center gap-2 flex-wrap">
                        <input
                          type="text"
                          value={rejectReason}
                          onChange={e => setRejectReason(e.target.value)}
                          placeholder={t('Rejection reason (the listing owner will see it)...')}
                          autoFocus
                          className="flex-1 min-w-[200px] px-3 py-2 border border-red-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-500"
                        />
                        <button
                          onClick={() => handleReject(a.id)}
                          disabled={!rejectReason.trim() || modBusy === a.id}
                          className="px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                          {modBusy === a.id ? '...' : t('Confirm rejection')}
                        </button>
                        <button
                          onClick={() => { setRejectingId(null); setRejectReason('') }}
                          className="px-3 py-2 text-sm text-gray-500 hover:text-gray-700"
                        >
                          {t('Cancel')}
                        </button>
                      </div>
                    ) : (
                      <div className="flex items-center justify-end gap-2">
                        <button
                          onClick={() => { setRejectingId(a.id); setRejectReason('') }}
                          disabled={modBusy === a.id}
                          className="px-4 py-2 text-sm font-semibold text-red-600 border border-red-200 rounded-lg hover:bg-red-50 disabled:opacity-40"
                        >
                          {t('✕ Reject')}
                        </button>
                        <button
                          onClick={() => handleApprove(a.id)}
                          disabled={modBusy === a.id}
                          className="px-4 py-2 text-sm font-semibold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 disabled:opacity-40"
                        >
                          {modBusy === a.id ? '...' : t('✓ Approve')}
                        </button>
                      </div>
                    )}
                  </div>
                )}

                {a.status === 'rejected' && (
                  <div className="border-t border-gray-100 bg-gray-50 px-5 py-3 flex justify-end">
                    <button
                      onClick={() => handleApprove(a.id)}
                      disabled={modBusy === a.id}
                      className="px-4 py-2 text-sm font-semibold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 disabled:opacity-40"
                    >
                      {modBusy === a.id ? '...' : t('✓ Approve anyway')}
                    </button>
                  </div>
                )}

                {a.status === 'approved' && (
                  <div className="border-t border-gray-100 bg-gray-50 px-5 py-3">
                    {rejectingId === a.id ? (
                      <div className="flex items-center gap-2 flex-wrap">
                        <input
                          type="text"
                          value={rejectReason}
                          onChange={e => setRejectReason(e.target.value)}
                          placeholder={t('Reason for withdrawal...')}
                          autoFocus
                          className="flex-1 min-w-[200px] px-3 py-2 border border-red-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-500"
                        />
                        <button
                          onClick={() => handleReject(a.id)}
                          disabled={!rejectReason.trim() || modBusy === a.id}
                          className="px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 disabled:opacity-40"
                        >
                          {modBusy === a.id ? '...' : t('Confirm')}
                        </button>
                        <button
                          onClick={() => { setRejectingId(null); setRejectReason('') }}
                          className="px-3 py-2 text-sm text-gray-500 hover:text-gray-700"
                        >
                          {t('Cancel')}
                        </button>
                      </div>
                    ) : (
                      <div className="flex justify-end">
                        <button
                          onClick={() => { setRejectingId(a.id); setRejectReason('') }}
                          disabled={modBusy === a.id}
                          className="px-4 py-2 text-sm font-semibold text-red-600 border border-red-200 rounded-lg hover:bg-red-50 disabled:opacity-40"
                        >
                          {t('✕ Withdraw approval')}
                        </button>
                      </div>
                    )}
                  </div>
                )}
              </div>
            ))}

            <Pagination meta={modMeta} onPageChange={setModPage} />
          </div>
        )}

        {!loading && tab === 'users' && (
          <div className="bg-white rounded-2xl border border-gray-100 overflow-hidden">
            <FilterBar
              hasFilters={!!(usersFilters.search || usersFilters.role)}
              onClear={() => setUsersFilters({ search: '', role: '' })}
            >
              <input
                type="text"
                value={usersFilters.search}
                onChange={e => setUsersFilters(f => ({ ...f, search: e.target.value }))}
                placeholder={t('🔍 Search by name or email...')}
                className={`${inputCls} flex-1 min-w-[200px]`}
              />
              <select
                value={usersFilters.role}
                onChange={e => setUsersFilters(f => ({ ...f, role: e.target.value }))}
                className={inputCls}
              >
                <option value="">{t('All users')}</option>
                <option value="admin">{t('Admins only')}</option>
                <option value="user">{t('Without admins')}</option>
              </select>
            </FilterBar>
            <TableScroll><table className="w-full min-w-[640px] text-sm">
              <thead className="bg-gray-50 border-b border-gray-100">
                <tr className="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                  <th className="px-4 py-3">{t('User')}</th>
                  <th className="px-4 py-3">{t('Email')}</th>
                  <th className="px-4 py-3 text-right">{tc('count', 'Listings')}</th>
                  <th className="px-4 py-3 text-right">{t('Payments')}</th>
                  <th className="px-4 py-3 text-right">{t('Spent (RSD)')}</th>
                </tr>
              </thead>
              <tbody>
                {data.users?.map(u => (
                  <tr
                    key={u.id}
                    onClick={() => navigate(`/admin/users/${u.id}`)}
                    className="border-b border-gray-50 last:border-0 hover:bg-blue-50 cursor-pointer transition-colors"
                  >
                    <td className="px-4 py-3 text-gray-800">
                      {u.name}
                      {u.is_admin && <span className="ml-2 text-[9px] px-1.5 py-0.5 bg-amber-500 text-white rounded font-bold">ADMIN</span>}
                      {u.is_blocked && <span className="ml-2 text-[9px] px-1.5 py-0.5 bg-red-600 text-white rounded font-bold">{t('BLOCKED')}</span>}
                    </td>
                    <td className="px-4 py-3 text-gray-500 text-xs">{u.email}</td>
                    <td className="px-4 py-3 text-right">{u.ads_count}</td>
                    <td className="px-4 py-3 text-right">{u.payments_count}</td>
                    <td className="px-4 py-3 text-right font-semibold text-blue-600">
                      {Math.round(u.total_spent).toLocaleString(locale())}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table></TableScroll>
            <Pagination meta={usersMeta} onPageChange={setUsersPage} />
          </div>
        )}

        {!loading && tab === 'ads' && (
          <div className="bg-white rounded-2xl border border-gray-100 overflow-hidden">
            <FilterBar
              hasFilters={!!(adsFilters.search || adsFilters.city || adsFilters.status || adsFilters.type)}
              onClear={() => setAdsFilters({ search: '', city: '', status: '', type: '' })}
            >
              <input
                type="text"
                value={adsFilters.search}
                onChange={e => setAdsFilters(f => ({ ...f, search: e.target.value }))}
                placeholder={t('🔍 Search by name...')}
                className={`${inputCls} flex-1 min-w-[180px]`}
              />
              <select
                value={adsFilters.type}
                onChange={e => setAdsFilters(f => ({ ...f, type: e.target.value }))}
                className={inputCls}
              >
                <option value="">{t('All types')}</option>
                <option value="venue">{t('🏛 Venues')}</option>
                <option value="band">{t('🎵 Bands')}</option>
              </select>
              <select
                value={adsFilters.city}
                onChange={e => setAdsFilters(f => ({ ...f, city: e.target.value }))}
                className={inputCls}
              >
                <option value="">{t('All cities')}</option>
                {adminCities.map(c => <option key={c} value={c}>{c}</option>)}
              </select>
              <select
                value={adsFilters.status}
                onChange={e => setAdsFilters(f => ({ ...f, status: e.target.value }))}
                className={inputCls}
              >
                <option value="">{t('All statuses')}</option>
                <option value="active">{tc('plural', 'Active')}</option>
                <option value="inactive">{tc('plural', 'Inactive')}</option>
                <option value="sponsored">{tc('plural', '⭐ Sponsored')}</option>
              </select>
              <select
                value={adsSort}
                onChange={e => { setAdsSort(e.target.value); setAdsPage(1) }}
                className={inputCls}
                aria-label={t('Sort')}
              >
                <option value="revenue">{t('Sort: revenue')}</option>
                <option value="views">{t('Sort: views (30 days)')}</option>
              </select>
            </FilterBar>
            <TableScroll><table className="w-full min-w-[640px] text-sm">
              <thead className="bg-gray-50 border-b border-gray-100">
                <tr className="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                  <th className="px-4 py-3">{t('Listing')}</th>
                  <th className="px-4 py-3">{t('Owner')}</th>
                  <th className="px-4 py-3">{t('City')}</th>
                  <th className="px-4 py-3">{t('Status')}</th>
                  <th className="px-4 py-3 text-right">{t('Views (30 days)')}</th>
                  <th className="px-4 py-3 text-right">{t('Total views')}</th>
                  <th className="px-4 py-3 text-right">{t('Payments')}</th>
                  <th className="px-4 py-3 text-right">{t('Revenue (RSD)')}</th>
                </tr>
              </thead>
              <tbody>
                {data.ads?.map(a => (
                  <tr
                    key={a.id}
                    onClick={() => navigate(`/listing/${a.id}`)}
                    className="border-b border-gray-50 last:border-0 hover:bg-blue-50 cursor-pointer transition-colors"
                  >
                    <td className="px-4 py-3 text-gray-800 font-medium">
                      <span className={`inline-block text-[9px] px-1.5 py-0.5 rounded font-bold mr-2 ${
                        a.type === 'band' ? 'bg-purple-100 text-purple-700' : 'bg-blue-50 text-blue-700'
                      }`}>
                        {a.type === 'band' ? t('🎵 BAND') : t('🏛 VENUE')}
                      </span>
                      {a.title}
                      {a.is_sponsored && <span className="ml-2 text-[9px] px-1.5 py-0.5 bg-amber-500 text-white rounded font-bold">⭐</span>}
                    </td>
                    <td className="px-4 py-3 text-gray-600 text-xs">{a.owner}</td>
                    <td className="px-4 py-3 text-gray-500 text-xs">{a.location}</td>
                    <td className="px-4 py-3">
                      <span className={`text-[10px] px-2 py-0.5 rounded-full font-semibold ${
                        a.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-orange-50 text-orange-600'
                      }`}>
                        {a.is_active ? t('Active') : t('Inactive')}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-right">
                      <button
                        type="button"
                        onClick={e => { e.stopPropagation(); setStatsAd(a) }}
                        title={t('Views by day')}
                        className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md font-semibold text-blue-700 hover:bg-blue-100"
                      >
                        📈 {(a.views_30d ?? 0).toLocaleString(locale())}
                      </button>
                    </td>
                    <td className="px-4 py-3 text-right text-gray-500">{(a.views_total ?? 0).toLocaleString(locale())}</td>
                    <td className="px-4 py-3 text-right">{a.payments_count}</td>
                    <td className="px-4 py-3 text-right font-semibold text-blue-600">
                      {Math.round(a.revenue).toLocaleString(locale())}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table></TableScroll>
            <Pagination meta={adsMeta} onPageChange={setAdsPage} />
          </div>
        )}

        {!loading && tab === 'payments' && (
          <div className="bg-white rounded-2xl border border-gray-100 overflow-hidden">
            <FilterBar
              hasFilters={!!(paymentsFilters.search || paymentsFilters.plan || paymentsFilters.date_from || paymentsFilters.date_to || paymentsFilters.sponsored)}
              onClear={() => setPaymentsFilters({ search: '', plan: '', date_from: '', date_to: '', sponsored: '' })}
            >
              <input
                type="text"
                value={paymentsFilters.search}
                onChange={e => setPaymentsFilters(f => ({ ...f, search: e.target.value }))}
                placeholder={t('🔍 Search user / venue...')}
                className={`${inputCls} flex-1 min-w-[180px]`}
              />
              <DatePicker
                value={paymentsFilters.date_from}
                onChange={(d) => setPaymentsFilters(f => ({ ...f, date_from: d }))}
                placeholder={t('From date')}
                size="sm"
              />
              <DatePicker
                value={paymentsFilters.date_to}
                onChange={(d) => setPaymentsFilters(f => ({ ...f, date_to: d }))}
                placeholder={t('To date')}
                size="sm"
              />
              <select
                value={paymentsFilters.plan}
                onChange={e => setPaymentsFilters(f => ({ ...f, plan: e.target.value }))}
                className={inputCls}
              >
                <option value="">{t('All plans')}</option>
                <option value="monthly">{t('1 month')}</option>
                <option value="quarterly">{t('3 months')}</option>
                <option value="semi_annual">{t('6 months')}</option>
                <option value="annual">{t('1 year')}</option>
              </select>
              <label className="flex items-center gap-1.5 text-xs text-gray-600 cursor-pointer">
                <input
                  type="checkbox"
                  checked={paymentsFilters.sponsored === '1'}
                  onChange={e => setPaymentsFilters(f => ({ ...f, sponsored: e.target.checked ? '1' : '' }))}
                  className="w-3.5 h-3.5"
                />
                {t('⭐ Sponsored only')}
              </label>
            </FilterBar>
            <TableScroll><table className="w-full min-w-[640px] text-sm">
              <thead className="bg-gray-50 border-b border-gray-100">
                <tr className="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                  <th className="px-4 py-3">{t('Date')}</th>
                  <th className="px-4 py-3">{t('User')}</th>
                  <th className="px-4 py-3">{t('Listing')}</th>
                  <th className="px-4 py-3">{t('Plan')}</th>
                  <th className="px-4 py-3 text-right">{t('Amount')}</th>
                </tr>
              </thead>
              <tbody>
                {data.payments?.map(p => (
                  <tr key={p.id} className="border-b border-gray-50 last:border-0 hover:bg-gray-50">
                    <td className="px-4 py-3 text-gray-500 text-xs">
                      {new Date(p.paid_at).toLocaleDateString(locale(), { day: 'numeric', month: 'short', year: 'numeric' })}
                    </td>
                    <td className="px-4 py-3 text-gray-800 text-xs">
                      {p.user?.name}
                      <div className="text-[10px] text-gray-400">{p.user?.email}</div>
                    </td>
                    <td className="px-4 py-3 text-gray-600 text-xs">{p.ad?.title}</td>
                    <td className="px-4 py-3 text-xs">
                      {PLAN_LABELS[p.plan] || p.plan}
                      {p.sponsored && <span className="ml-1 text-[9px] px-1 py-0.5 bg-amber-500 text-white rounded font-bold">⭐</span>}
                    </td>
                    <td className="px-4 py-3 text-right font-semibold text-blue-600">
                      {Math.round(p.amount).toLocaleString(locale())} RSD
                    </td>
                  </tr>
                ))}
              </tbody>
            </table></TableScroll>
            <Pagination meta={paymentsMeta} onPageChange={setPaymentsPage} />
          </div>
        )}
      </div>
      <AdStatsModal ad={statsAd} url={statsAd ? `/api/admin/ads/${statsAd.id}/stats` : null} onClose={() => setStatsAd(null)} />
    </div>
  )
}
