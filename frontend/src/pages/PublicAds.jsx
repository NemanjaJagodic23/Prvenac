import { useState, useEffect, useRef, useCallback } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { AMENITIES, TYPE_LABELS } from '../constants/amenities'
import { ruleAppliesToDate, computeAdPriceRange, formatRange } from '../utils/pricing'
import CityAutocomplete from '../components/CityAutocomplete'
import MapModal from '../components/MapModal'
import Footer from '../components/Footer'
import DatePicker from '../components/DatePicker'
import Logo from '../components/Logo'

const EVENT_LABELS = {
  wedding:        'Svadba',
  birthday_child: 'Dečiji rođendan',
  birthday_adult: 'Privatna proslava',
  corporate:      'Korporativna proslava',
  baptism:        'Krštenje',
  prom:           'Matura',
  anniversary:    'Godišnjica',
}

function AdCard({ ad, href, filterDate, filterGuests }) {
  const images = (ad.media || []).filter(m => m.type === 'image')
  const prices = ad.pricing_rules || []
  const priceRange = computeAdPriceRange(prices, { date: filterDate, guests: filterGuests })
  // Promo se vidi samo kad je datum izabran u filteru i pravilo važi za taj dan
  const hasPromo = !!filterDate && prices.some(p => p.is_promotion && ruleAppliesToDate(p, filterDate))

  const isSponsored = !!ad.is_sponsored

  return (
    <Link
      to={href}
      className={`block rounded-2xl shadow-sm overflow-hidden transition-all cursor-pointer relative focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 ${
        isSponsored
          ? 'bg-gradient-to-b from-amber-50 to-white border-2 border-amber-400 hover:shadow-lg hover:border-amber-500'
          : 'bg-white border border-gray-100 hover:shadow-md hover:border-blue-200'
      }`}
    >
      {/* Tip oglasa — bendovi imaju ljubičasti badge */}
      {ad.type === 'band' && (
        <div className="absolute top-3 left-3 z-10 px-2.5 py-1 bg-purple-600 text-white rounded-full text-[10px] font-bold uppercase tracking-wide shadow-md">
          🎵 Bend
        </div>
      )}
      {/* Sponzorisano — gore desno */}
      {isSponsored && (
        <div className="absolute top-3 right-3 z-10 px-2.5 py-1 bg-amber-500 text-white rounded-full text-[10px] font-bold uppercase tracking-wide shadow-md flex items-center gap-1">
          ⭐ Sponzorisano
        </div>
      )}
      {hasPromo && !ad.type !== 'band' && (
        <div className="absolute top-12 left-3 z-10 px-2.5 py-1 bg-amber-500 text-white rounded-full text-[10px] font-bold uppercase tracking-wide shadow-md flex items-center gap-1">
          🏷️ Promocija
        </div>
      )}

      {/* Thumbnail */}
      {images.length > 0 ? (
        <div className="aspect-video overflow-hidden bg-gray-100">
          <img src={images[0].url} alt={ad.title} className="w-full h-full object-cover" />
        </div>
      ) : (
        <div className="aspect-video bg-gradient-to-br from-gray-100 to-gray-50 flex items-center justify-center">
          <span className="text-4xl text-gray-200">🏛</span>
        </div>
      )}

      <div className="p-5">
        {/* Event type tags */}
        {(ad.event_types || []).length > 0 && (
          <div className="flex flex-wrap gap-1 mb-2">
            {ad.event_types.map(t => (
              <span key={t} className="text-xs px-2 py-0.5 bg-blue-50 text-blue-600 rounded-full">
                {EVENT_LABELS[t] || t}
              </span>
            ))}
          </div>
        )}

        <h2 className="font-semibold text-gray-900 text-base">{ad.title}</h2>

        <div className="flex items-center gap-3 mt-1.5 text-xs text-gray-400">
          {ad.location && <span>📍 {ad.location}</span>}
          {ad.capacity && (
            <span>
              👥 {ad.min_guests ? `${ad.min_guests}–${ad.capacity.toLocaleString('sr-Latn-RS')}` : `do ${ad.capacity.toLocaleString('sr-Latn-RS')}`}
            </span>
          )}
        </div>

        {priceRange ? (
          <div className="mt-3 space-y-0.5">
            {priceRange.perGuest ? (
              <>
                <p className="text-sm font-bold text-gray-900">
                  {formatRange(priceRange.perGuest.min, priceRange.perGuest.max)}
                  <span className="text-xs font-normal text-gray-400 ml-1">/ gost</span>
                </p>
                {priceRange.total && (
                  <p className="text-[11px] text-gray-400">
                    ukupno: {formatRange(priceRange.total.min, priceRange.total.max)}
                  </p>
                )}
              </>
            ) : (
              <p className="text-sm font-bold text-gray-900">
                {formatRange(priceRange.total.min, priceRange.total.max)}
                <span className="text-xs font-normal text-gray-400 ml-1">/ veče</span>
              </p>
            )}
          </div>
        ) : prices.length > 0 ? (
          <p className="mt-3 text-xs text-gray-400 italic">Nema cene za izabrane uslove</p>
        ) : null}

        <p className="text-xs text-gray-400 mt-1 line-clamp-2 leading-relaxed">{ad.content}</p>

        {(ad.amenities || []).length > 0 && (
          <div className="flex items-center gap-1.5 mt-3 flex-wrap">
            {ad.amenities.slice(0, 6).map(key => {
              const a = AMENITIES[key]
              if (!a) return null
              return (
                <span
                  key={key}
                  title={a.label}
                  className="w-7 h-7 flex items-center justify-center bg-gray-50 border border-gray-100 rounded-lg text-sm"
                >
                  {a.icon}
                </span>
              )
            })}
            {ad.amenities.length > 6 && (
              <span className="text-[10px] text-gray-400 ml-1">
                +{ad.amenities.length - 6}
              </span>
            )}
          </div>
        )}
      </div>
    </Link>
  )
}

export default function PublicAds() {
  const [ads, setAds] = useState([])
  const [loading, setLoading] = useState(true)
  const [filters, setFilters] = useState({
    date: '',
    guests: '',
    max_price: '',
    price_type: '',
    event_type: '',
    city: '',
    type: '',
  })
  const [applied, setApplied] = useState({
    date: '',
    guests: '',
    max_price: '',
    price_type: '',
    event_type: '',
    city: '',
    type: '',
  })
  const [mapOpen, setMapOpen] = useState(false)
  const [filtersOpen, setFiltersOpen] = useState(false) // samo za mobilni
  const { user } = useAuth()
  const navigate = useNavigate()

  // Menja `applied` samo ako se vrednost zaista promenila — inače bi svaki
  // efekat napravio novi objekat i okinuo ponovni zahtev ka /api/ads/active
  const patchApplied = useCallback((patch) => {
    setApplied(a => (Object.keys(patch).every(k => a[k] === patch[k]) ? a : { ...a, ...patch }))
  }, [])

  // Datum, tip proslave, grad, tip oglasa i tip cene se primenjuju odmah
  useEffect(() => {
    patchApplied({ date: filters.date, event_type: filters.event_type, city: filters.city, type: filters.type, price_type: filters.price_type })
  }, [filters.date, filters.event_type, filters.city, filters.type, filters.price_type, patchApplied])

  // Broj gostiju i max cena se debounce-uju 500ms
  useEffect(() => {
    const t = setTimeout(() => {
      patchApplied({ guests: filters.guests, max_price: filters.max_price })
    }, 500)
    return () => clearTimeout(t)
  }, [filters.guests, filters.max_price, patchApplied])

  // Link ka oglasu — prenosi datum i broj gostiju iz filtera
  const adHref = (id) => {
    const qs = new URLSearchParams()
    if (applied.date)   qs.set('date', applied.date)
    if (applied.guests) qs.set('guests', applied.guests)
    const s = qs.toString()
    return `/oglas/${id}${s ? '?' + s : ''}`
  }

  const [page, setPage] = useState(1)
  const [totalCount, setTotalCount] = useState(0)
  const [hasMore, setHasMore] = useState(false)
  const [loadingMore, setLoadingMore] = useState(false)
  const sentinelRef = useRef(null)

  // Zajednička funkcija za fetch jedne strane
  const fetchPage = useCallback(async (pageNum, replace) => {
    const params = new URLSearchParams()
    if (applied.date)       params.set('date', applied.date)
    if (applied.guests)     params.set('guests', applied.guests)
    if (applied.max_price)  params.set('max_price', applied.max_price)
    if (applied.price_type) params.set('price_type', applied.price_type)
    if (applied.event_type) params.set('event_type', applied.event_type)
    if (applied.city)       params.set('city', applied.city)
    if (applied.type)       params.set('type', applied.type)
    params.set('page', pageNum)
    params.set('per_page', 12)

    const res = await fetch(`/api/ads/active?${params}`)
    const data = await res.json()
    return data
  }, [applied])

  // Reset & fetch prve strane kad se promeni filter
  useEffect(() => {
    setLoading(true)
    setPage(1)
    let cancelled = false
    fetchPage(1).then(data => {
      if (cancelled) return
      setAds(data.ads || [])
      setTotalCount(data.meta?.total || 0)
      setHasMore((data.meta?.current_page || 1) < (data.meta?.last_page || 1))
    }).finally(() => { if (!cancelled) setLoading(false) })
    return () => { cancelled = true }
  }, [applied, fetchPage])

  // Učitaj sledeću stranu (infinite scroll)
  const loadMore = useCallback(async () => {
    if (loadingMore || !hasMore || loading) return
    setLoadingMore(true)
    try {
      const nextPage = page + 1
      const data = await fetchPage(nextPage)
      setAds(prev => [...prev, ...(data.ads || [])])
      setPage(nextPage)
      setHasMore((data.meta?.current_page || 1) < (data.meta?.last_page || 1))
    } finally {
      setLoadingMore(false)
    }
  }, [page, hasMore, loadingMore, loading, fetchPage])

  // IntersectionObserver — kad sentinel uđe u viewport, učitaj sledeću stranu
  useEffect(() => {
    if (!hasMore || !sentinelRef.current) return
    const obs = new IntersectionObserver(entries => {
      if (entries[0].isIntersecting) loadMore()
    }, { rootMargin: '200px' })
    obs.observe(sentinelRef.current)
    return () => obs.disconnect()
  }, [hasMore, loadMore])

  const clearFilters = () => setFilters({ date: '', guests: '', max_price: '', price_type: '', event_type: '', city: '', type: '' })
  const activeFilterCount = Object.values(filters).filter(Boolean).length

  return (
    <div className="min-h-screen bg-slate-50">
      <header className="bg-white border-b border-gray-100 shadow-sm">
        <div className="max-w-5xl mx-auto px-6 h-14 flex items-center justify-between">
          <button onClick={() => navigate('/')} className="hover:opacity-80 transition-opacity">
            <Logo size="md" />
          </button>
          {user ? (
            <button
              onClick={() => navigate('/dashboard')}
              className="px-4 py-1.5 text-xs font-semibold text-blue-600 border border-blue-200 rounded-lg hover:bg-blue-50 transition-colors"
            >
              Moj nalog →
            </button>
          ) : (
            <button
              onClick={() => navigate('/login')}
              className="px-4 py-1.5 text-xs font-semibold text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors"
            >
              Prijava
            </button>
          )}
        </div>
      </header>

      {/* Hero sekcija */}
      <div className="bg-gradient-to-br from-blue-600 to-indigo-700 text-white">
        <div className="max-w-5xl mx-auto px-6 py-12 sm:py-16 text-center">
          <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight mb-3">
            Sve za savršeno slavlje na jednom mestu
          </h1>
          <p className="text-blue-100 text-sm sm:text-base max-w-2xl mx-auto leading-relaxed">
            <strong className="text-white">🏛 Sale</strong> i <strong className="text-white">🎵 bendovi</strong> za venčanja, dečje rođendane,
            korporativne događaje i privatne proslave.
            Uporedi cene, proveri dostupnost i kontaktiraj direktno u par klikova.
          </p>
        </div>
      </div>

      <div className="max-w-5xl mx-auto px-6 py-8">
        <div className="mb-5 flex items-end justify-between gap-4 flex-wrap">
          <div>
            <h2 className="text-xl font-bold text-gray-900">
              {filters.type === 'venue' ? 'Sale za proslave' : filters.type === 'band' ? 'Bendovi za proslave' : 'Sve ponude'}
            </h2>
            <p className="text-sm text-gray-400 mt-0.5">
              {loading
                ? 'Učitavanje...'
                : `${totalCount} ${totalCount % 10 === 1 && totalCount % 100 !== 11 ? 'oglas' : 'oglasa'}`}
            </p>
          </div>

          {/* Segment toggle: Sve / Sale / Bendovi */}
          <div className="flex gap-1 bg-gray-100 rounded-xl p-1">
            {[
              { key: '',      label: 'Sve' },
              { key: 'venue', label: '🏛 Sale' },
              { key: 'band',  label: '🎵 Bendovi' },
            ].map(opt => (
              <button
                key={opt.key}
                onClick={() => setFilters(f => ({ ...f, type: opt.key }))}
                className={`px-4 py-2 text-xs font-semibold rounded-lg transition-all ${
                  filters.type === opt.key
                    ? 'bg-white text-gray-900 shadow-sm'
                    : 'text-gray-500 hover:text-gray-700'
                }`}
              >
                {opt.label}
              </button>
            ))}
          </div>
        </div>

        {/* Filter panel — na desktopu uvek vidljiv, na mobilnom se otvara dugmetom */}
        <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 mb-6">
          <div className={`flex items-center justify-between flex-wrap gap-2 ${filtersOpen ? 'mb-3' : 'sm:mb-3'}`}>
            <h2 className="hidden sm:block text-xs font-bold text-gray-500 uppercase tracking-wide">Filteri</h2>
            <button
              type="button"
              onClick={() => setFiltersOpen(o => !o)}
              aria-expanded={filtersOpen}
              className="sm:hidden flex items-center gap-1.5 px-3 py-1.5 border border-gray-200 rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors"
            >
              <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 4h18M6 12h12M10 20h4" />
              </svg>
              Filteri{activeFilterCount > 0 ? ` (${activeFilterCount})` : ''}
              <span className={`transition-transform ${filtersOpen ? 'rotate-180' : ''}`}>▾</span>
            </button>
            <div className="flex items-center gap-3">
              {activeFilterCount > 0 && (
                <button
                  onClick={clearFilters}
                  className="text-xs text-gray-400 hover:text-red-500 transition-colors"
                >
                  ✕ Ukloni sve ({activeFilterCount})
                </button>
              )}
              <button
                onClick={() => setMapOpen(true)}
                disabled={ads.length === 0}
                className="flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-semibold hover:bg-blue-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
              >
                <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                    d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
                </svg>
                Prikaži na mapi
              </button>
            </div>
          </div>
          <div className={`${filtersOpen ? 'grid' : 'hidden'} sm:grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4`}>
              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  Grad
                </label>
                <CityAutocomplete
                  value={filters.city}
                  onChange={(c) => setFilters(f => ({ ...f, city: c }))}
                  placeholder="Svi gradovi"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  Datum
                </label>
                <DatePicker
                  value={filters.date}
                  onChange={(d) => setFilters(f => ({ ...f, date: d }))}
                  placeholder="Izaberi datum"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  Broj gostiju
                </label>
                <input
                  type="number"
                  min="1"
                  value={filters.guests}
                  onChange={e => setFilters(f => ({ ...f, guests: e.target.value }))}
                  placeholder="npr. 100"
                  className="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  Maks. cena (EUR)
                </label>
                <input
                  type="number"
                  min="0"
                  step="any"
                  value={filters.max_price}
                  onChange={e => setFilters(f => ({ ...f, max_price: e.target.value }))}
                  placeholder="npr. 2000"
                  className="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                />
                {/* Tip cene — po gostu ili za veče */}
                <div className="flex gap-1 mt-1.5 bg-gray-100 rounded-lg p-0.5">
                  {[
                    { key: '',          label: 'Bilo koja' },
                    { key: 'per_guest', label: '/ gost' },
                    { key: 'flat',      label: '/ veče' },
                  ].map(opt => (
                    <button
                      key={opt.key}
                      type="button"
                      onClick={() => setFilters(f => ({ ...f, price_type: opt.key }))}
                      className={`flex-1 py-1 text-[10px] font-semibold rounded-md transition-all ${
                        filters.price_type === opt.key
                          ? 'bg-white text-gray-900 shadow-sm'
                          : 'text-gray-500 hover:text-gray-700'
                      }`}
                    >
                      {opt.label}
                    </button>
                  ))}
                </div>
              </div>
              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  Tip proslave
                </label>
                <select
                  value={filters.event_type}
                  onChange={e => setFilters(f => ({ ...f, event_type: e.target.value }))}
                  className="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                  <option value="">Svi tipovi</option>
                  {Object.entries(EVENT_LABELS).map(([k, v]) => (
                    <option key={k} value={k}>{v}</option>
                  ))}
                </select>
              </div>
            </div>
          </div>

        {/* Ad list */}
        {loading && (
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            {[1, 2, 3].map(i => (
              <div key={i} className="bg-white rounded-2xl border border-gray-100 h-64 animate-pulse" />
            ))}
          </div>
        )}

        {!loading && ads.length === 0 && (
          <div className="bg-white rounded-2xl border border-gray-100 p-12 text-center">
            <p className="text-gray-400 text-sm">
              {activeFilterCount > 0
                ? 'Nema sala koje odgovaraju zadatim filterima.'
                : 'Trenutno nema aktivnih oglasa.'}
            </p>
            {activeFilterCount > 0 && (
              <button
                onClick={clearFilters}
                className="mt-3 text-sm text-blue-600 hover:underline"
              >
                Ukloni filtere
              </button>
            )}
          </div>
        )}

        {!loading && ads.length > 0 && (
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            {ads.map(ad => (
              <AdCard
                key={ad.id}
                ad={ad}
                filterDate={applied.date}
                filterGuests={applied.guests}
                href={adHref(ad.id)}
              />
            ))}
          </div>
        )}

        {/* Infinite scroll sentinel + indikator */}
        {hasMore && (
          <div ref={sentinelRef} className="py-8 flex justify-center">
            {loadingMore ? (
              <div className="flex items-center gap-2 text-gray-400 text-sm">
                <div className="w-4 h-4 border-2 border-blue-500 border-t-transparent rounded-full animate-spin" />
                Učitavanje...
              </div>
            ) : (
              <div className="h-1" />
            )}
          </div>
        )}
        {!hasMore && ads.length > 0 && !loading && (
          <p className="text-xs text-gray-300 text-center py-8">Prikazano svih {totalCount} oglasa.</p>
        )}
      </div>

      {mapOpen && (
        <MapModal
          ads={ads}
          onClose={() => setMapOpen(false)}
          onOpenAd={(id) => navigate(adHref(id))}
        />
      )}

      <Footer />
    </div>
  )
}
