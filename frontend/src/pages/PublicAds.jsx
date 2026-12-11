import { useState, useEffect, useRef, useCallback } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { AMENITIES, TYPE_LABELS } from '../constants/amenities'
import { formatRange, formatPrice } from '../utils/pricing'
import CityAutocomplete from '../components/CityAutocomplete'
import MapModal from '../components/MapModal'
import Footer from '../components/Footer'
import DatePicker from '../components/DatePicker'
import Logo from '../components/Logo'
import { t, tn, locale } from '../i18n'
import LanguageSwitcher from '../components/LanguageSwitcher'

const EVENT_LABELS = {
  get wedding() { return t('Svadba') },
  get birthday_child() { return t('Dečiji rođendan') },
  get birthday_adult() { return t('Privatna proslava') },
  get corporate() { return t('Korporativna proslava') },
  get baptism() { return t('Krštenje') },
  get prom() { return t('Matura') },
  get anniversary() { return t('Godišnjica') },
}

// Cena na kartici. Sažetak `price` računa backend (App\Support\AdPricing) — istom
// funkcijom kojom filtrira po ceni, pa se kartica i filter ne mogu razići.
function CardPrice({ price, hasPricing, isBand }) {
  if (!price) {
    return hasPricing
      ? <p className="mt-3 text-xs text-gray-400 italic">{t('Nema cene za izabrane uslove')}</p>
      : null
  }

  const perGuestText = price.per_guest
    ? t('{v0} / gost', { v0: formatRange(price.per_guest.min, price.per_guest.max) }) +
      (price.per_guest.from_guests ? t(' za {from_guests}+ gostiju', { from_guests: price.per_guest.from_guests }) : '')
    : null

  // Sa brojem gostiju: ukupna cena za taj broj gostiju.
  // Ne za bendove: njihova cena ne zavisi od broja gostiju, pa ostaje "/ veče".
  if (price.guests && price.total && !isBand) {
    return (
      <div className="mt-3 space-y-0.5">
        <p className="text-sm font-bold text-gray-900">
          {formatFrom(price.total)}
          <span className="text-xs font-normal text-gray-400 ml-1">{t('ukupno za')} {price.guests} {t('gostiju')}</span>
        </p>
        {perGuestText && <p className="text-[11px] text-gray-400">{perGuestText}</p>}
      </div>
    )
  }

  // Bez broja gostiju: cena za veče je glavna, cena po gostu samo dodatna informacija
  if (price.flat) {
    return (
      <div className="mt-3 space-y-0.5">
        <p className="text-sm font-bold text-gray-900">
          {formatFrom(price.flat)}
          <span className="text-xs font-normal text-gray-400 ml-1">{t('/ veče')}</span>
        </p>
        {perGuestText && <p className="text-[11px] text-gray-400">{t('ili')} {perGuestText}</p>}
      </div>
    )
  }

  // Samo cene po gostu
  return (
    <div className="mt-3">
      <p className="text-sm font-bold text-gray-900">
        {formatFrom(price.per_guest)}
        <span className="text-xs font-normal text-gray-400 ml-1">
          {t('/ gost')}{price.per_guest.from_guests ? t(' za {from_guests}+ gostiju', { from_guests: price.per_guest.from_guests }) : ''}
        </span>
      </p>
    </div>
  )
}

// {min, max} → "1.025 EUR" ili "od 1.025 EUR"
function formatFrom({ min, max }) {
  return min === max ? formatPrice(min) : t('od {price}', { price: formatPrice(min) })
}

function AdCard({ ad, href, onOpen }) {
  const images = (ad.media || []).filter(m => m.type === 'image')
  const hasPromo = !!ad.price?.has_promo

  const isSponsored = !!ad.is_sponsored

  return (
    <Link
      to={href}
      onClick={onOpen}
      className={`block rounded-2xl shadow-sm overflow-hidden transition-all cursor-pointer relative focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 ${
        isSponsored
          ? 'bg-gradient-to-b from-amber-50 to-white border-2 border-amber-400 hover:shadow-lg hover:border-amber-500'
          : 'bg-white border border-gray-100 hover:shadow-md hover:border-blue-200'
      }`}
    >
      {/* Tip oglasa — bendovi imaju ljubičasti badge */}
      {ad.type === 'band' && (
        <div className="absolute top-3 left-3 z-10 px-2.5 py-1 bg-purple-600 text-white rounded-full text-[10px] font-bold uppercase tracking-wide shadow-md">
          {t('🎵 Bend')}
        </div>
      )}
      {/* Sponzorisano — gore desno */}
      {isSponsored && (
        <div className="absolute top-3 right-3 z-10 px-2.5 py-1 bg-amber-500 text-white rounded-full text-[10px] font-bold uppercase tracking-wide shadow-md flex items-center gap-1">
          {t('⭐ Sponzorisano')}
        </div>
      )}
      {hasPromo && !ad.type !== 'band' && (
        <div className="absolute top-12 left-3 z-10 px-2.5 py-1 bg-amber-500 text-white rounded-full text-[10px] font-bold uppercase tracking-wide shadow-md flex items-center gap-1">
          {t('🏷️ Promocija')}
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
              👥 {ad.min_guests ? `${ad.min_guests}–${ad.capacity.toLocaleString(locale())}` : t('do {n}', { n: ad.capacity.toLocaleString(locale()) })}
            </span>
          )}
        </div>

        <CardPrice price={ad.price} hasPricing={ad.has_pricing} isBand={ad.type === 'band'} />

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

const PER_PAGE = 12
const FILTER_KEYS = ['type', 'city', 'date', 'guests', 'max_price', 'price_type', 'event_type']
const EMPTY_FILTERS = Object.fromEntries(FILTER_KEYS.map(k => [k, '']))
const SCROLL_KEY = 'publicAds:scroll'

// Današnji datum (lokalno) u formatu YYYY-MM-DD
function todayStr() {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

// Vrednosti koje se ne smeju primeniti postaju '' (filter se ne primenjuje):
// broj gostiju < 1, negativna cena, datum iz prošlosti, nepoznat tip
function sanitizeFilters(f) {
  const out = { ...EMPTY_FILTERS, ...f }
  const guests = parseInt(out.guests, 10)
  out.guests = Number.isInteger(guests) && guests >= 1 ? String(guests) : ''
  const max = parseFloat(out.max_price)
  out.max_price = Number.isFinite(max) && max >= 0 ? String(out.max_price).trim() : ''
  out.date = /^\d{4}-\d{2}-\d{2}$/.test(out.date) && out.date >= todayStr() ? out.date : ''
  if (!['', 'flat', 'per_guest'].includes(out.price_type)) out.price_type = ''
  if (!['', 'venue', 'band'].includes(out.type)) out.type = ''
  return out
}

function filtersFromParams(sp) {
  return sanitizeFilters(Object.fromEntries(FILTER_KEYS.map(k => [k, sp.get(k) || ''])))
}

// Samo popunjeni filteri, uvek istim redosledom → stabilan URL i query string
function filtersToQuery(f) {
  const qs = new URLSearchParams()
  FILTER_KEYS.forEach(k => { if (f[k]) qs.set(k, f[k]) })
  return qs.toString()
}

export default function PublicAds() {
  const [searchParams, setSearchParams] = useSearchParams()
  const [ads, setAds] = useState([])
  const [loading, setLoading] = useState(true)
  // Filteri se čitaju iz URL-a (?type=band&city=Beograd…), pa preživljavaju
  // povratak sa oglasa, osvežavanje strane i deljenje linka
  const [filters, setFilters] = useState(() => filtersFromParams(searchParams))
  const [applied, setApplied] = useState(() => filtersFromParams(searchParams))
  const [mapOpen, setMapOpen] = useState(false)
  const [filtersOpen, setFiltersOpen] = useState(false) // samo za mobilni
  const { user } = useAuth()
  const navigate = useNavigate()
  const appliedQuery = filtersToQuery(applied)

  // Menja `applied` samo ako se vrednost zaista promenila — inače bi svaki
  // efekat napravio novi objekat i okinuo ponovni zahtev ka /api/ads/active
  const patchApplied = useCallback((patch) => {
    setApplied(a => {
      const next = sanitizeFilters({ ...a, ...patch })
      return FILTER_KEYS.every(k => a[k] === next[k]) ? a : next
    })
  }, [])

  // Primenjeni filteri → URL (replace, da svaka promena filtera ne pravi novi korak u istoriji)
  useEffect(() => {
    if (searchParams.toString() !== appliedQuery) {
      setSearchParams(appliedQuery, { replace: true })
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [appliedQuery])

  // URL promenjen spolja (npr. klik na logo → "/") → preuzmi filtere iz URL-a
  useEffect(() => {
    const fromUrl = filtersFromParams(searchParams)
    if (filtersToQuery(fromUrl) !== appliedQuery) {
      setFilters(fromUrl)
      setApplied(fromUrl)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams])

  // Pozicija skrola i broj učitanih oglasa se pamte pri odlasku na oglas,
  // da bi se posle povratka učitao isti broj oglasa i vratio skrol
  const restoreRef = useRef(null)
  if (restoreRef.current === null) {
    try {
      const saved = JSON.parse(sessionStorage.getItem(SCROLL_KEY) || 'null')
      restoreRef.current = saved && saved.query === appliedQuery ? saved : false
    } catch {
      restoreRef.current = false
    }
  }
  const pendingScrollRef = useRef(null)

  const rememberScroll = () => {
    sessionStorage.setItem(SCROLL_KEY, JSON.stringify({
      query: appliedQuery, scrollY: window.scrollY, count: ads.length,
    }))
  }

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
  const fetchPage = useCallback(async (pageNum, perPage = PER_PAGE) => {
    const params = new URLSearchParams(appliedQuery)
    params.set('page', pageNum)
    params.set('per_page', perPage)

    const res = await fetch(`/api/ads/active?${params}`)
    if (!res.ok) throw new Error(`HTTP ${res.status}`)
    return res.json()
  }, [appliedQuery])

  // Reset & fetch prve strane kad se promeni filter.
  // Posle povratka sa oglasa odjednom se učitava onoliko strana koliko je bilo učitano (najviše 4).
  useEffect(() => {
    setLoading(true)
    let cancelled = false
    const restore = restoreRef.current
    const pages = restore ? Math.min(4, Math.max(1, Math.ceil(restore.count / PER_PAGE))) : 1

    fetchPage(1, PER_PAGE * pages).then(data => {
      if (cancelled) return
      const list = data.ads || []
      const total = data.meta?.total || 0
      setAds(list)
      setPage(pages)
      setTotalCount(total)
      setHasMore(list.length < total)
      if (restore) {
        pendingScrollRef.current = restore.scrollY
        restoreRef.current = false
        sessionStorage.removeItem(SCROLL_KEY)
      }
    }).catch(() => {
      if (cancelled) return
      setAds([])
      setTotalCount(0)
      setHasMore(false)
    }).finally(() => { if (!cancelled) setLoading(false) })
    return () => { cancelled = true }
  }, [fetchPage])

  // Vrati skrol kad se oglasi iscrtaju
  useEffect(() => {
    if (loading || pendingScrollRef.current === null) return
    const y = pendingScrollRef.current
    pendingScrollRef.current = null
    requestAnimationFrame(() => window.scrollTo(0, y))
  }, [loading, ads])

  // Učitaj sledeću stranu (infinite scroll)
  const loadMore = useCallback(async () => {
    if (loadingMore || !hasMore || loading) return
    setLoadingMore(true)
    try {
      const nextPage = page + 1
      const data = await fetchPage(nextPage)
      const more = data.ads || []
      setAds(prev => {
        const next = [...prev, ...more]
        setHasMore(more.length > 0 && next.length < (data.meta?.total || 0))
        return next
      })
      setPage(nextPage)
    } catch {
      setHasMore(false)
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
  // Unet broj gostiju koji se ne može primeniti (npr. 0 ili nalepljen "-50") —
  // sanitizeFilters ga ionako izbacuje iz filtera i URL-a, ovde se samo prikazuje poruka
  const guestsInvalid = filters.guests !== '' && !(parseInt(filters.guests, 10) >= 1)

  return (
    <div className="min-h-screen bg-slate-50">
      <header className="bg-white border-b border-gray-100 shadow-sm">
        <div className="max-w-5xl mx-auto px-6 h-14 flex items-center justify-between">
          <button onClick={() => navigate('/')} className="hover:opacity-80 transition-opacity">
            <Logo size="md" />
          </button>
          <div className="flex items-center gap-2">
          <LanguageSwitcher />
          {user ? (
            <button
              onClick={() => navigate('/dashboard')}
              className="px-4 py-1.5 text-xs font-semibold text-blue-600 border border-blue-200 rounded-lg hover:bg-blue-50 transition-colors"
            >
              {t('Moj nalog →')}
            </button>
          ) : (
            <button
              onClick={() => navigate('/login')}
              className="px-4 py-1.5 text-xs font-semibold text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors"
            >
              {t('Prijava')}
            </button>
          )}
          </div>
        </div>
      </header>

      {/* Hero sekcija */}
      <div className="bg-gradient-to-br from-blue-600 to-indigo-700 text-white">
        <div className="max-w-5xl mx-auto px-6 py-12 sm:py-16 text-center">
          <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight mb-3">
            {t('Sve za savršeno slavlje na jednom mestu')}
          </h1>
          <p className="text-blue-100 text-sm sm:text-base max-w-2xl mx-auto leading-relaxed">
            <strong className="text-white">{t('🏛 Sale')}</strong> {t('i')} <strong className="text-white">{t('🎵 bendovi')}</strong> {t('za venčanja, dečje rođendane, korporativne događaje i privatne proslave. Uporedi cene, proveri dostupnost i kontaktiraj direktno u par klikova.')}
          </p>
        </div>
      </div>

      <div className="max-w-5xl mx-auto px-6 py-8">
        <div className="mb-5 flex items-end justify-between gap-4 flex-wrap">
          <div>
            <h2 className="text-xl font-bold text-gray-900">
              {filters.type === 'venue' ? t('Sale za proslave') : filters.type === 'band' ? t('Bendovi za proslave') : t('Sve ponude')}
            </h2>
            <p className="text-sm text-gray-400 mt-0.5">
              {loading
                ? t('Učitavanje...')
                : tn(totalCount, '{n} oglas|{n} oglasa|{n} oglasa')}
            </p>
          </div>

          {/* Segment toggle: Sve / Sale / Bendovi */}
          <div className="flex gap-1 bg-gray-100 rounded-xl p-1">
            {[
              { key: '',      label: t('Sve') },
              { key: 'venue', label: t('🏛 Sale') },
              { key: 'band',  label: t('🎵 Bendovi') },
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
            <h2 className="hidden sm:block text-xs font-bold text-gray-500 uppercase tracking-wide">{t('Filteri')}</h2>
            <button
              type="button"
              onClick={() => setFiltersOpen(o => !o)}
              aria-expanded={filtersOpen}
              className="sm:hidden flex items-center gap-1.5 px-3 py-1.5 border border-gray-200 rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors"
            >
              <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 4h18M6 12h12M10 20h4" />
              </svg>
              {t('Filteri')}{activeFilterCount > 0 ? ` (${activeFilterCount})` : ''}
              <span className={`transition-transform ${filtersOpen ? 'rotate-180' : ''}`}>▾</span>
            </button>
            <div className="flex items-center gap-3">
              {activeFilterCount > 0 && (
                <button
                  onClick={clearFilters}
                  className="text-xs text-gray-400 hover:text-red-500 transition-colors"
                >
                  {t('✕ Ukloni sve (')}{activeFilterCount})
                </button>
              )}
              <button
                onClick={() => setMapOpen(true)}
                disabled={loading || totalCount === 0 || applied.type === 'band'}
                title={applied.type === 'band' ? t('Bendovi nemaju lokaciju na mapi') : undefined}
                className="flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-semibold hover:bg-blue-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
              >
                <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                    d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
                </svg>
                {t('Prikaži na mapi')}
              </button>
            </div>
          </div>
          <div className={`${filtersOpen ? 'grid' : 'hidden'} sm:grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4`}>
              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  {t('Grad')}
                </label>
                <CityAutocomplete
                  value={filters.city}
                  onChange={(c) => setFilters(f => ({ ...f, city: c }))}
                  placeholder={t('Svi gradovi')}
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  {t('Datum')}
                </label>
                <DatePicker
                  value={filters.date}
                  min={todayStr()}
                  // Datum iz prošlosti se ne prihvata ni kad se otkuca ručno
                  onChange={(d) => setFilters(f => ({ ...f, date: d && d < todayStr() ? '' : d }))}
                  placeholder={t('Izaberi datum')}
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  {t('Broj gostiju')}
                </label>
                <input
                  type="number"
                  min="1"
                  step="1"
                  value={filters.guests}
                  onChange={e => setFilters(f => ({ ...f, guests: e.target.value }))}
                  // Broj gostiju je ceo pozitivan broj: bez minusa, plusa, eksponenta i decimala
                  onKeyDown={e => { if (['-', '+', 'e', 'E', '.', ','].includes(e.key)) e.preventDefault() }}
                  placeholder="npr. 100"
                  aria-invalid={guestsInvalid}
                  className={`w-full px-3 py-2 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 ${
                    guestsInvalid ? 'border-red-300 bg-red-50' : 'border-gray-200'
                  }`}
                />
                {guestsInvalid && (
                  <p className="mt-1 text-xs text-red-500">{t('Unesite broj veći od 0')}</p>
                )}
              </div>
              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                  {t('Maks. cena (EUR)')}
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
                    { key: '',          label: t('Bilo koja') },
                    { key: 'per_guest', label: t('/ gost') },
                    { key: 'flat',      label: t('/ veče') },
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
                  {t('Tip proslave')}
                </label>
                <select
                  value={filters.event_type}
                  onChange={e => setFilters(f => ({ ...f, event_type: e.target.value }))}
                  className="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                  <option value="">{t('Svi tipovi')}</option>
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
                ? applied.type === 'venue'
                  ? t('Nema sala koje odgovaraju zadatim filterima.')
                  : applied.type === 'band'
                    ? t('Nema bendova koji odgovaraju zadatim filterima.')
                    : t('Nema oglasa koji odgovaraju zadatim filterima.')
                : t('Trenutno nema aktivnih oglasa.')}
            </p>
            {activeFilterCount > 0 && (
              <button
                onClick={clearFilters}
                className="mt-3 text-sm text-blue-600 hover:underline"
              >
                {t('Ukloni filtere')}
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
                onOpen={rememberScroll}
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
                {t('Učitavanje...')}
              </div>
            ) : (
              <div className="h-1" />
            )}
          </div>
        )}
        {!hasMore && ads.length > 0 && !loading && (
          <p className="text-xs text-gray-300 text-center py-8">{t('To su svi oglasi.')}</p>
        )}
      </div>

      {mapOpen && (
        <MapModal
          query={appliedQuery}
          onClose={() => setMapOpen(false)}
          onOpenAd={(id) => { rememberScroll(); navigate(adHref(id)) }}
        />
      )}

      <Footer />
    </div>
  )
}
