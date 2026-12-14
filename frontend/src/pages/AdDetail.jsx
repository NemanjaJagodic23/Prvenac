import { useState, useEffect } from 'react'
import { useParams, useNavigate, useSearchParams } from 'react-router-dom'
import ImageSlider from '../components/ImageSlider'
import AvailabilityCalendar from '../components/AvailabilityCalendar'
import PriceCalculator from '../components/PriceCalculator'
import Logo from '../components/Logo'
import LanguageSwitcher from '../components/LanguageSwitcher'
import Footer from '../components/Footer'
import { AMENITIES, TYPE_LABELS } from '../constants/amenities'
import { formatDays, displayLabel } from '../utils/pricing'
import { t, locale } from '../i18n'

const EVENT_LABELS = {
  get wedding() { return t('Wedding') },
  get birthday_child() { return t("Children's birthday") },
  get birthday_adult() { return t('Private celebration') },
  get corporate() { return t('Corporate event') },
  get baptism() { return t('Christening') },
  get prom() { return t('Prom') },
  get anniversary() { return t('Anniversary') },
}

const DAY_LABELS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']

// Groups flat rules into sections by the same set: days / date / label / promo
function groupRules(rules) {
  const sections = []
  for (const rule of rules) {
    const days = Array.isArray(rule.days_of_week) && rule.days_of_week.length > 0
      ? [...rule.days_of_week].map(Number).sort((a, b) => a - b)
      : (rule.day_of_week !== null && rule.day_of_week !== undefined ? [Number(rule.day_of_week)] : [])
    const dateFrom = rule.date_from ? String(rule.date_from).slice(0, 10) : ''
    const dateTo   = rule.date_to   ? String(rule.date_to).slice(0, 10)   : ''
    const sig = JSON.stringify({ days, dateFrom, dateTo, label: rule.label || '', promo: !!rule.is_promotion })

    let section = sections.find(s => s._sig === sig)
    if (!section) {
      section = {
        _sig: sig,
        label: rule.label || t('Base price'),
        days,
        dateFrom,
        dateTo,
        is_promotion: !!rule.is_promotion,
        tiers: [],
      }
      sections.push(section)
    }
    section.tiers.push(rule)
  }
  return sections
}

function buildSectionMeta(section) {
  const parts = []
  const daysLabel = formatDays(section.days)
  if (daysLabel) parts.push(daysLabel)
  if (section.dateFrom && section.dateTo) {
    parts.push(section.dateFrom === section.dateTo
      ? new Date(section.dateFrom).toLocaleDateString(locale())
      : `${new Date(section.dateFrom).toLocaleDateString(locale())} – ${new Date(section.dateTo).toLocaleDateString(locale())}`)
  } else if (section.dateFrom) {
    parts.push(t('from {date}', { date: new Date(section.dateFrom).toLocaleDateString(locale()) }))
  }
  return parts.join(' · ')
}

function tierGuestLabel(tier, isBand) {
  if (tier.guest_min && tier.guest_max) return t('{guest_min}–{guest_max} guests', { guest_min: tier.guest_min, guest_max: tier.guest_max })
  if (tier.guest_min) return t('from {guest_min} guests', { guest_min: tier.guest_min })
  if (tier.guest_max) return t('up to {guest_max} guests', { guest_max: tier.guest_max })
  return isBand ? t('Performance price') : t('all guests')
}

function PriceSection({ section, isBand }) {
  const meta = buildSectionMeta(section)
  const tiers = [...section.tiers].sort((a, b) => (a.guest_min ?? 0) - (b.guest_min ?? 0))

  return (
    <div className={`border rounded-xl mb-3 last:mb-0 overflow-hidden ${
      section.is_promotion ? 'border-amber-300 bg-amber-50/40' : 'border-gray-100'
    }`}>
      {/* Header */}
      <div className={`px-4 py-3 border-b ${section.is_promotion ? 'border-amber-200' : 'border-gray-100'}`}>
        <div className="flex items-center gap-1.5 flex-wrap">
          <p className="text-sm font-semibold text-gray-800">{displayLabel(section.label)}</p>
          {section.is_promotion && (
            <span className="text-[10px] px-1.5 py-0.5 bg-amber-500 text-white rounded-full font-bold uppercase tracking-wide">
              {t('🏷️ Promo')}
            </span>
          )}
        </div>
        {meta && <p className="text-xs text-gray-400 mt-0.5">{meta}</p>}
      </div>

      {/* Tiers */}
      <div className="divide-y divide-gray-50">
        {tiers.map(tier => (
          <div key={tier.id} className="flex items-center justify-between px-4 py-2.5">
            <p className="text-xs text-gray-600">{tierGuestLabel(tier, isBand)}</p>
            <div className="text-right shrink-0 ml-4">
              <p className="text-sm font-bold text-gray-900">
                {Number(tier.price).toLocaleString(locale())}
                <span className="text-[10px] font-normal text-gray-400 ml-1">EUR</span>
              </p>
              <p className="text-[10px] text-gray-400">
                {tier.price_type === 'per_guest' ? t('per guest') : t('whole evening')}
              </p>
            </div>
          </div>
        ))}
      </div>
    </div>
  )
}

function ContactCard({ ad, onPhoneClick, onEmailClick }) {
  const name  = ad.contact_name  || ad.user?.name
  const phone = ad.contact_phone
  const email = ad.contact_email || ad.user?.email
  const isBand = ad.type === 'band'

  return (
    <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
      <h2 className="text-xs font-bold text-gray-500 uppercase tracking-wide mb-4">{t('Booking contact')}</h2>

      <div className="flex items-center gap-3 mb-4">
        <div className="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center text-blue-600 font-bold text-base shrink-0">
          {name?.[0]?.toUpperCase() || '?'}
        </div>
        <div>
          <p className="text-sm font-semibold text-gray-900">{name}</p>
          <p className="text-xs text-gray-400">{isBand ? t('Contact') : t('Venue owner')}</p>
        </div>
      </div>

      <div className="space-y-2">
        {phone && (
          <a
            href={`tel:${phone.replace(/[^\d+]/g, '')}`}
            onClick={onPhoneClick}
            className="flex items-center gap-3 w-full px-4 py-3 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 transition-colors"
          >
            <svg className="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
            </svg>
            {phone}
          </a>
        )}

        {email && (
          <a
            href={`mailto:${email}?subject=${encodeURIComponent(`${isBand ? t('Performance inquiry') : t('Venue booking')} - ${ad.title}`)}`}
            onClick={onEmailClick}
            className="flex items-center gap-3 w-full px-4 py-3 border border-gray-200 text-gray-700 rounded-xl text-sm font-medium hover:bg-gray-50 transition-colors"
          >
            <svg className="w-4 h-4 shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
            </svg>
            {t('Send an email')}
          </a>
        )}

        {!phone && !email && (
          <p className="text-xs text-gray-400 text-center py-2">{t('Contact details are not available.')}</p>
        )}
      </div>
    </div>
  )
}

export default function AdDetail() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const [ad, setAd] = useState(null)
  const [loading, setLoading] = useState(true)
  const [notFound, setNotFound] = useState(false)
  const [videoOpen, setVideoOpen] = useState(false)
  // Initial values from the URL query (filters from the home page)
  const [selectedDate, setSelectedDate] = useState(searchParams.get('date') || '')
  const initialGuests = parseInt(searchParams.get('guests')) || null

  // Tab title — restore the default when leaving the page
  useEffect(() => {
    const defaultTitle = document.title
    return () => { document.title = defaultTitle }
  }, [])

  useEffect(() => {
    if (ad?.title) document.title = t('{title} — Nađi salu', { title: ad.title })
  }, [ad])

  useEffect(() => {
    setLoading(true)
    setNotFound(false)
    fetch(`/api/ads/${id}/public`)
      .then(res => {
        if (!res.ok) throw new Error()
        return res.json()
      })
      .then(data => {
        setAd(data.data)
        // Anonymous view tracking (deduplicated on the backend — 30 min per IP)
        fetch(`/api/ads/${id}/track`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ event: 'view' }),
        }).catch(() => {})
      })
      .catch(() => { setAd(null); setNotFound(true) })
      .finally(() => setLoading(false))
  }, [id])

  const trackEvent = (event) => {
    fetch(`/api/ads/${id}/track`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ event }),
    }).catch(() => {})
  }

  if (loading) return (
    <div className="min-h-screen bg-slate-50 flex items-center justify-center">
      <div className="flex flex-col items-center gap-3">
        <div className="w-8 h-8 border-2 border-blue-600 border-t-transparent rounded-full animate-spin" />
        <p className="text-gray-400 text-sm">{t('Loading...')}</p>
      </div>
    </div>
  )

  if (notFound) return (
    <div className="min-h-screen bg-slate-50 flex items-center justify-center px-6">
      <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-8 max-w-md w-full text-center">
        <p className="text-4xl mb-3">🔍</p>
        <h1 className="text-lg font-semibold text-gray-900 mb-2">{t('The listing was not found or is no longer active')}</h1>
        <p className="text-sm text-gray-500 mb-6">{t('It may have been removed, or the link is incorrect.')}</p>
        <button
          onClick={() => navigate('/')}
          className="px-5 py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 transition-colors"
        >
          {t('Back to listings')}
        </button>
      </div>
    </div>
  )

  if (!ad) return null

  const isBand = ad.type === 'band'
  const images = (ad.media || []).filter(m => m.type === 'image')
  const video  = (ad.media || []).find(m => m.type === 'video')
  const prices = ad.pricing_rules || []
  const minPrice = prices.length > 0 ? Math.min(...prices.map(p => Number(p.price))) : null
  const minPriceRule = prices.find(p => Number(p.price) === minPrice)

  return (
    <div className="min-h-screen bg-slate-50">
      {/* Header */}
      <header className="sticky top-0 z-40 bg-white/95 backdrop-blur border-b border-gray-100 shadow-sm">
        <div className="max-w-5xl mx-auto px-6 h-14 flex items-center justify-between">
          <button
            onClick={() => {
              // Came from within the app → go back to the previous list (same filters and scroll); otherwise to the home page
              if (window.history.state?.idx > 0) navigate(-1)
              else navigate('/')
            }}
            className="flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-900 transition-colors"
          >
            {t('← Back')}
          </button>
          <button onClick={() => navigate('/')} className="hover:opacity-80 transition-opacity">
            <Logo size="md" />
          </button>
          <LanguageSwitcher />
        </div>
      </header>

      <div className="max-w-5xl mx-auto px-6 py-8 pb-20">

        {/* ── SLIDER ────────────────────────────────────── */}
        {images.length > 0 && (
          <div className="mb-8">
            <ImageSlider images={images} />
          </div>
        )}

        {/* ── TITLE BLOCK ───────────────────────────────── */}
        <div className="mb-8">
          <div className="flex flex-wrap gap-1.5 mb-3 items-center">
            {ad.type === 'band' && (
              <span className="text-xs px-2.5 py-1 bg-purple-600 text-white rounded-full font-bold uppercase tracking-wide">
                {t('🎵 Band')}
              </span>
            )}
            {(ad.event_types || []).map(type => (
              <span key={type} className="text-xs px-2.5 py-1 bg-blue-50 text-blue-700 rounded-full font-medium">
                {EVENT_LABELS[type] || type}
              </span>
            ))}
          </div>

          <h1 className="text-3xl font-bold text-gray-900 leading-tight">{ad.title}</h1>

          <div className="flex flex-wrap items-center gap-5 mt-3 text-sm text-gray-500">
            {ad.location && (
              <span className="flex items-center gap-1.5">
                <svg className="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                    d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                {ad.location}
              </span>
            )}
            {ad.capacity && (
              <span className="flex items-center gap-1.5">
                <svg className="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                {ad.min_guests
                  ? t('{min_guests} – {v1} guests', { min_guests: ad.min_guests, v1: ad.capacity.toLocaleString(locale()) })
                  : t('up to {v0} guests', { v0: ad.capacity.toLocaleString(locale()) })}
              </span>
            )}
            {minPriceRule && (
              <span className="flex items-center gap-1.5 text-blue-600 font-semibold">
                {t('from {price}', { price: minPrice.toLocaleString(locale()) + ' EUR' })}
                <span className="text-xs font-normal text-gray-400">
                  / {minPriceRule?.price_type === 'per_guest' ? t('guest') : t('evening')}
                </span>
              </span>
            )}
          </div>
        </div>

        {/* ── MAIN GRID ─────────────────────────────────── */}
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">

          {/* Left — description + video + pricing */}
          <div className="lg:col-span-2 space-y-6">

            {/* Description */}
            <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
              <h2 className="text-xs font-bold text-gray-500 uppercase tracking-wide mb-4">{isBand ? t('About the band') : t('About the venue')}</h2>
              <p className="text-gray-700 text-sm leading-relaxed whitespace-pre-wrap">{ad.content}</p>
            </div>

            {/* Amenities */}
            {(ad.amenities || []).length > 0 && (
              <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <h2 className="text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">{isBand ? t('The price includes') : t('Included in the price')}</h2>
                <p className="text-xs text-gray-400 mb-4">
                  {isBand ? t('All of the following are part of the performance price.') : t('All of the following are part of the base rental price.')}
                </p>
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-2">
                  {ad.amenities.map(key => {
                    const a = AMENITIES[key]
                    if (!a) return null
                    return (
                      <div
                        key={key}
                        className="flex items-center gap-2.5 px-3 py-2.5 bg-blue-50/50 border border-blue-100 rounded-xl"
                      >
                        <span className="text-lg shrink-0">{a.icon}</span>
                        <span className="text-xs font-medium text-gray-700 truncate">{a.label}</span>
                      </div>
                    )
                  })}
                </div>
              </div>
            )}

            {/* Video */}
            {video && (
              <div className="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div className="px-6 pt-5 pb-4">
                  <h2 className="text-xs font-bold text-gray-500 uppercase tracking-wide">{isBand ? t('Performance video') : t('Video tour')}</h2>
                </div>
                {videoOpen ? (
                  <video
                    src={video.url}
                    controls
                    autoPlay
                    className="w-full"
                    onEnded={() => setVideoOpen(false)}
                  />
                ) : (
                  <div
                    className="relative cursor-pointer group"
                    onClick={() => setVideoOpen(true)}
                  >
                    {images[0] ? (
                      <img src={images[0].url} alt="" className="w-full aspect-video object-cover" />
                    ) : (
                      <div className="w-full aspect-video bg-gray-900" />
                    )}
                    <div className="absolute inset-0 bg-black/40 flex items-center justify-center group-hover:bg-black/50 transition-colors">
                      <div className="w-16 h-16 rounded-full bg-white/90 flex items-center justify-center shadow-xl group-hover:scale-105 transition-transform">
                        <svg className="w-7 h-7 text-gray-900 ml-1" fill="currentColor" viewBox="0 0 24 24">
                          <path d="M8 5v14l11-7z" />
                        </svg>
                      </div>
                    </div>
                    <div className="absolute bottom-4 left-4 px-3 py-1 bg-black/50 rounded-full text-white text-xs">
                      {isBand ? t('Performance video') : t('Venue video tour')}
                    </div>
                  </div>
                )}
              </div>
            )}

            {/* Pricing */}
            {prices.length > 0 && (
              <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <h2 className="text-xs font-bold text-gray-500 uppercase tracking-wide mb-2">{t('Price list')}</h2>
                <p className="text-xs text-gray-400 mb-4">{t('Contact us for an exact quote.')}</p>
                <div>
                  {groupRules(prices).map((section, i) => (
                    <PriceSection key={i} section={section} isBand={isBand} />
                  ))}
                </div>
              </div>
            )}
          </div>

          {/* Right — contact + calculator + calendar */}
          <div className="space-y-5">

            {/* Contact */}
            <ContactCard
              ad={ad}
              onPhoneClick={() => trackEvent('phone_click')}
              onEmailClick={() => trackEvent('email_click')}
            />

            {/* Band — city only, no map */}
            {isBand && ad.location && (
              <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
                <p className="text-sm text-gray-800">
                  <span className="text-gray-500">{t('Performs in:')}</span> <strong>{ad.location}</strong>
                </p>
              </div>
            )}

            {/* Location + Google Maps */}
            {!isBand && (ad.location || ad.address) && (() => {
              // If we have coordinates — use them directly for Maps (most precise)
              const mapsUrl = (ad.latitude && ad.longitude)
                ? `https://www.google.com/maps/search/?api=1&query=${ad.latitude},${ad.longitude}`
                : `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent([ad.title, ad.address, ad.location].filter(Boolean).join(', '))}`
              return (
                <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
                  <h2 className="text-xs font-bold text-gray-500 uppercase tracking-wide mb-3">{t('Location')}</h2>
                  {ad.address && (
                    <p className="text-sm text-gray-800 mb-1">{ad.address}</p>
                  )}
                  {ad.location && (
                    <p className="text-xs text-gray-500 mb-4">{ad.location}</p>
                  )}
                  <a
                    href={mapsUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    onClick={() => trackEvent('map_click')}
                    className="flex items-center gap-2 w-full px-4 py-3 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 transition-colors"
                  >
                    <svg className="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                        d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                        d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    {t('Open in Google Maps')}
                  </a>
                  {ad.latitude && ad.longitude && (
                    <p className="text-[10px] text-gray-400 mt-2 text-center">
                      {t('Exact coordinates verified')}
                    </p>
                  )}
                </div>
              )
            })()}

            {/* Calendar — click a date to see the price */}
            <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
              <h2 className="text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">{t('Available dates')}</h2>
              <p className="text-xs text-gray-400 mb-4">
                {t('Click an available date to see the price for that day.')}
              </p>
              <AvailabilityCalendar
                adId={id}
                readOnly={true}
                selectedDate={selectedDate}
                onSelectDate={setSelectedDate}
              />
            </div>

            {/* Price calculator */}
            {prices.length > 0 && (
              <PriceCalculator
                rules={prices}
                capacity={ad.capacity}
                minGuests={ad.min_guests}
                date={selectedDate}
                initialGuests={initialGuests}
                isBand={isBand}
              />
            )}

          </div>
        </div>
      </div>

      <Footer />
    </div>
  )
}
