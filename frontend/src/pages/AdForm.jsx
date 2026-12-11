import { useState, useEffect } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router-dom'
import api from '../api/axios'
import Layout from '../components/Layout'
import Navbar from '../components/Navbar'
import FormField from '../components/FormField'
import Alert from '../components/Alert'
import MediaUpload from '../components/MediaUpload'
import PricingRules, { getPricingErrors, getPricingWarnings } from '../components/PricingRules'
import AvailabilityCalendar from '../components/AvailabilityCalendar'
import { VENUE_AMENITIES, BAND_AMENITIES, amenitiesForType } from '../constants/amenities'
import CityAutocomplete from '../components/CityAutocomplete'
import AddressAutocomplete from '../components/AddressAutocomplete'
import { serverUploadError } from '../constants/media'
import { t, tn, getLang } from '../i18n'

const EVENT_TYPES = {
  get wedding() { return t('Svadba') },
  get birthday_child() { return t('Dečiji rođendan') },
  get birthday_adult() { return t('Privatna proslava') },
  get corporate() { return t('Korporativna proslava') },
  get baptism() { return t('Krštenje') },
  get prom() { return t('Matura') },
  get anniversary() { return t('Godišnjica') },
}

const inputClass = (hasError) =>
  `w-full px-3 py-2.5 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors ${
    hasError ? 'border-red-300 bg-red-50' : 'border-gray-200 focus:border-blue-400'
  }`

const SectionTitle = ({ children }) => (
  <h2 className="text-sm font-bold text-gray-700 uppercase tracking-wide mb-4">{children}</h2>
)

// Grupiše ravna pravila u sekcije + tier-ove (po istom set-u: dani / datum / label / promo)
function groupRulesIntoSections(rules) {
  const sections = []
  for (const rule of rules) {
    const days = Array.isArray(rule.days_of_week) && rule.days_of_week.length > 0
      ? rule.days_of_week.map(Number).sort((a, b) => a - b)
      : (rule.day_of_week !== null && rule.day_of_week !== undefined ? [Number(rule.day_of_week)] : [])
    const dateFrom = rule.date_from ? String(rule.date_from).slice(0, 10) : ''
    const dateTo   = rule.date_to   ? String(rule.date_to).slice(0, 10)   : ''
    const sig = JSON.stringify({ days, dateFrom, dateTo, label: rule.label || '', promo: !!rule.is_promotion })

    let section = sections.find(s => s._sig === sig)
    if (!section) {
      section = {
        _key: Math.random(),
        _sig: sig,
        _labelTouched: true,  // Sačuvani label se ne menja automatski
        mode: dateFrom || dateTo ? 'date' : 'weekdays',
        days,
        date_from: dateFrom,
        date_to: dateTo,
        label: rule.label || '',
        is_promotion: !!rule.is_promotion,
        tiers: [],
      }
      sections.push(section)
    }
    section.tiers.push({
      _key: Math.random(),
      guest_min: rule.guest_min ?? '',
      guest_max: rule.guest_max ?? '',
      price_type: rule.price_type || 'per_guest',
      price: rule.price,
    })
  }
  return sections
}

// Flatten sekcije + tier-ove u ravnu listu pravila spremnu za API
// (bend: cena po nastupu, bez broja gostiju)
function flattenSections(sections, isBand = false) {
  const rules = []
  for (const s of sections) {
    for (const t of s.tiers) {
      if (!t.price) continue
      rules.push({
        label: s.label || null,
        days_of_week: s.mode === 'weekdays' && s.days.length > 0 ? s.days : null,
        date_from:    s.mode === 'date' ? (s.date_from || null) : null,
        date_to:      s.mode === 'date' ? (s.date_to || null) : null,
        guest_min:    !isBand && t.guest_min ? parseInt(t.guest_min) : null,
        guest_max:    !isBand && t.guest_max ? parseInt(t.guest_max) : null,
        price_type:   isBand ? 'flat' : (t.price_type || 'per_guest'),
        price:        parseFloat(t.price),
        is_promotion: !!s.is_promotion,
      })
    }
  }
  return rules
}

export default function AdForm() {
  const { id } = useParams()
  const isEdit = Boolean(id)
  const navigate = useNavigate()
  const location = useLocation()
  // Greške otpremanja koje su ostale posle kreiranja oglasa (preusmerenje na izmenu, tab "Slike & Video")
  const uploadErrors = location.state?.uploadErrors || []

  const [form, setForm] = useState({
    type: 'venue',
    title: '',
    content: '',
    location: '',
    address: '',
    latitude: null,
    longitude: null,
    capacity: '',
    min_guests: '',
    event_types: [],
    amenities: [],
    contact_name: '',
    contact_phone: '+381 ',
    contact_email: '',
  })
  const [pricingSections, setPricingSections] = useState([])
  const [media, setMedia] = useState([])
  const [pendingMedia, setPendingMedia] = useState([])
  const [pendingBookings, setPendingBookings] = useState([])
  // Status moderacije oglasa koji se menja (samo izmena) i da li je izmena slika već poslala oglas na odobrenje
  const [adStatus, setAdStatus] = useState(null)
  const [movedToModeration, setMovedToModeration] = useState(false)
  const [errors, setErrors] = useState(uploadErrors.length
    ? { general: t('Oglas je sačuvan, ali neki fajlovi nisu otpremljeni — razlozi su navedeni ispod.') }
    : {})
  const [loading, setLoading] = useState(false)
  const [fetching, setFetching] = useState(isEdit)
  const [activeSection, setActiveSection] = useState(location.state?.section || 'basic')
  // Upozorenja o cenama koja korisnik treba da potvrdi pre čuvanja (umesto sistemskog confirm-a)
  const [pendingWarnings, setPendingWarnings] = useState([])
  // Greške cena koje je vratio server (422)
  const [serverPricingErrors, setServerPricingErrors] = useState([])
  const isBand = form.type === 'band'

  // Dodavanje/brisanje slike na odobrenom oglasu odmah ga vraća na odobrenje (isto radi i server)
  const markMediaChanged = () => {
    if (isEdit && adStatus === 'approved') {
      setAdStatus('pending')
      setMovedToModeration(true)
    }
  }

  useEffect(() => {
    if (!isEdit) return
    api.get(`/api/ads/${id}`)
      .then((res) => {
        const ad = res.data.ad
        setAdStatus(ad.status)
        setForm({
          type:          ad.type || 'venue',
          title:         ad.title || '',
          content:       ad.content || '',
          location:      ad.location || '',
          address:       ad.address || '',
          latitude:      ad.latitude ?? null,
          longitude:     ad.longitude ?? null,
          capacity:      ad.capacity || '',
          min_guests:    ad.min_guests || '',
          event_types:   ad.event_types || [],
          amenities:     ad.amenities || [],
          contact_name:  ad.contact_name || '',
          contact_phone: ad.contact_phone || '+381 ',
          contact_email: ad.contact_email || '',
        })
        setPricingSections(groupRulesIntoSections(ad.pricing_rules || []))
        setMedia(ad.media || [])
      })
      .catch(() => navigate('/ads'))
      .finally(() => setFetching(false))
  }, [id])

  // Posle kreiranja sa neuspelim otpremanjem forma prelazi u izmenu — prikaži razloge na tabu "Slike & Video"
  useEffect(() => {
    if (location.state?.uploadErrors?.length) {
      setErrors({ general: t('Oglas je sačuvan, ali neki fajlovi nisu otpremljeni — razlozi su navedeni ispod.') })
      setActiveSection(location.state.section || 'media')
    }
  }, [location.state])

  // Oslobodi blob URL-ove pri unmount-u
  useEffect(() => {
    return () => {
      pendingMedia.forEach(p => URL.revokeObjectURL(p.preview))
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const handleChange = (e) => {
    const { name, value } = e.target
    setForm(f => ({ ...f, [name]: value }))
    setErrors(e => ({ ...e, [name]: null }))
  }

  const toggleEventType = (key) => {
    setForm(f => ({
      ...f,
      event_types: f.event_types.includes(key)
        ? f.event_types.filter(k => k !== key)
        : [...f.event_types, key],
    }))
  }

  const toggleAmenity = (key) => {
    setForm(f => ({
      ...f,
      amenities: f.amenities.includes(key)
        ? f.amenities.filter(k => k !== key)
        : [...f.amenities, key],
    }))
  }

  // Bend nema kapacitet ni minimum gostiju
  const refMin = isBand ? null : form.min_guests
  const refCap = isBand ? null : form.capacity

  // Sve greške koraka "Osnovni podaci" odjednom, svaka uz svoje polje
  const validateBasic = () => {
    const e = {}
    if (!form.title.trim()) e.title = [t('Unesite naziv.')]
    if (!form.location)     e.location = [t('Izaberite grad sa liste.')]

    if (form.contact_email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.contact_email.trim())) {
      e.contact_email = [t('Email adresa nije ispravna.')]
    }

    // Telefon — samo brojevi, razmaci, "+", "-" i bar 6 cifara
    const phone = form.contact_phone?.trim() || ''
    if (phone && phone !== '+381') {
      if (!/^\+?[\d\s\-]+$/.test(phone)) {
        e.contact_phone = [t('Telefon može sadržati samo brojeve, razmake i znak "+".')]
      } else if (phone.replace(/\D/g, '').length < 6) {
        e.contact_phone = [t('Telefon mora imati barem 6 cifara.')]
      }
    }

    if (!isBand) {
      const cap = form.capacity   ? parseInt(form.capacity)   : null
      const min = form.min_guests ? parseInt(form.min_guests) : null
      if (cap !== null && min !== null && min > cap) {
        e.min_guests = [t('Minimum ne može biti veći od kapaciteta.')]
      }
      // Ukucana adresa bez izbora sa liste nema koordinate → oglas ne bi bio na mapi
      if (form.address?.trim() && !(form.latitude && form.longitude)) {
        e.address = [t('Izaberite adresu sa liste da bi oglas bio na mapi.')]
      }
    }
    return e
  }

  const showBasicErrors = (e) => {
    setErrors({ ...e, general: t('Ispravite označena polja.') })
    setActiveSection('basic')
  }

  // Stvarno čuvanje oglasa — zove se SAMO eksplicitno (klik na "Kreiraj oglas" / "Sačuvaj izmene")
  // confirmed = korisnik je već video upozorenja o cenama i izabrao "Sačuvaj ipak"
  const saveAd = async (confirmed = false) => {
    const basicErrors = validateBasic()
    if (Object.keys(basicErrors).length > 0) {
      showBasicErrors(basicErrors)
      return
    }

    const pricingErrors = getPricingErrors(pricingSections, refMin, refCap)
    if (pricingErrors.length > 0) {
      setErrors({ general: t('Cene imaju greške — pogledajte listu ispod.') })
      setActiveSection('pricing')
      return
    }

    // Soft upozorenja — prikazuju se u formi, korisnik bira da li da nastavi
    const warnings = getPricingWarnings(pricingSections, refMin, refCap)
    if (warnings.length > 0 && confirmed !== true) {
      setPendingWarnings(warnings)
      setActiveSection('pricing')
      return
    }
    setPendingWarnings([])

    setLoading(true)
    setErrors({})
    setServerPricingErrors([])
    try {
      const payload = {
        ...form,
        capacity:   !isBand && form.capacity   ? parseInt(form.capacity)   : null,
        min_guests: !isBand && form.min_guests ? parseInt(form.min_guests) : null,
        pricing_rules: flattenSections(pricingSections, isBand),
      }

      let newAdId = id
      let moderationMessage = null
      if (isEdit) {
        const res = await api.put(`/api/ads/${id}`, payload)
        moderationMessage = res.data.requires_moderation || movedToModeration
          ? t('Izmene su sačuvane i čekaju odobrenje administratora. Do tada oglas nije javno vidljiv.')
          : null
      } else {
        const res = await api.post('/api/ads', payload)
        newAdId = res.data.ad?.id
      }

      // Upload svih lokalnih (pending) fajlova posle kreiranja — razlog greške dolazi sa servera
      const failures = []
      if (newAdId && pendingMedia.length > 0) {
        const token = localStorage.getItem('token')
        for (const item of pendingMedia) {
          const fd = new FormData()
          fd.append('file', item.file)
          fd.append('type', item.type)
          try {
            const res = await fetch(`/api/ads/${newAdId}/media`, {
              method: 'POST',
              headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Accept-Language': getLang() },
              body: fd,
            })
            if (!res.ok) failures.push(`${item.file.name} – ${await serverUploadError(res)}`)
          } catch {
            failures.push(t('{name} – veza sa serverom je prekinuta', { name: item.file.name }))
          }
          URL.revokeObjectURL(item.preview)
        }
        setPendingMedia([])
      }

      // Šalji pending bookings (samo za novi oglas)
      if (!isEdit && newAdId && pendingBookings.length > 0) {
        const token = localStorage.getItem('token')
        for (const date of pendingBookings) {
          try {
            await fetch(`/api/ads/${newAdId}/bookings`, {
              method: 'POST',
              headers: {
                Authorization: `Bearer ${token}`,
                'Content-Type': 'application/json',
              },
              body: JSON.stringify({ date }),
            })
          } catch {
            // best effort
          }
        }
      }

      if (failures.length > 0) {
        // Oglas je sačuvan — prebaci na izmenu, tab sa medijima, i prikaži razloge u formi
        navigate(`/ads/${newAdId}/edit`, {
          replace: true,
          state: { uploadErrors: failures, section: 'media' },
        })
        return
      }

      navigate('/ads', moderationMessage ? { state: { flash: moderationMessage } } : undefined)
    } catch (err) {
      if (err.response?.status === 422) {
        const all = err.response.data.errors || {}
        const pricing = [...new Set(Object.entries(all)
          .filter(([k]) => k.startsWith('pricing_rules'))
          .flatMap(([k, msgs]) => {
            const m = k.match(/^pricing_rules\.(\d+)\./)
            return msgs.map(msg => (m ? t('Cena #{v0}: ', { v0: Number(m[1]) + 1 }) : '') + msg)
          }))]
        const basic = Object.fromEntries(Object.entries(all).filter(([k]) => !k.startsWith('pricing_rules')))
        if (Object.keys(basic).length > 0) {
          showBasicErrors(basic)
          setServerPricingErrors(pricing)
        } else {
          setServerPricingErrors(pricing)
          setErrors({ general: t('Cene imaju greške — pogledajte listu ispod.') })
          setActiveSection('pricing')
        }
      } else {
        setErrors({ general: err.response?.data?.message || t('Greška.') })
        setActiveSection('basic')
      }
    } finally {
      setLoading(false)
    }
  }

  // Form submit handler — samo navigacija u create modu, save samo u edit modu
  const handleSubmit = (e) => {
    e.preventDefault()
    if (isEdit) {
      saveAd()
      return
    }
    // U create modu — Enter / form submit nikad ne čuva oglas, samo ide na sledeći korak
    if (!isLastStep) {
      goNext()
    }
  }

  const handleToggleBooking = async (date) => {
    const token = localStorage.getItem('token')
    await fetch(`/api/ads/${id}/bookings`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${token}`,
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({ date }),
    })
  }

  if (fetching) return null

  const sections = [
    { key: 'basic',     label: t('Osnovni podaci') },
    { key: 'media',     label: t('Slike & Video') },
    { key: 'pricing',   label: t('Cene') },
    { key: 'calendar',  label: t('Kalendar') },
  ]

  // Wizard koraci (samo u create modu): basic → pricing → media → calendar
  const createSteps = [
    { key: 'basic',    label: t('Osnovni podaci'), short: t('Podaci') },
    { key: 'pricing',  label: t('Cene'),           short: t('Cene') },
    { key: 'media',    label: t('Slike & Video'),  short: t('Mediji') },
    { key: 'calendar', label: t('Kalendar'),       short: t('Kalendar') },
  ]
  const stepIdx = createSteps.findIndex(s => s.key === activeSection)
  const isFirstStep = stepIdx === 0
  const isLastStep  = stepIdx === createSteps.length - 1

  const validateCurrentStep = () => {
    if (activeSection === 'basic') {
      const e = validateBasic()
      if (Object.keys(e).length > 0) {
        showBasicErrors(e)
        return false
      }
    }
    if (activeSection === 'pricing') {
      const errs = getPricingErrors(pricingSections, refMin, refCap)
      if (errs.length > 0) {
        setErrors({ general: t('Cene imaju greške — pogledajte listu ispod.') })
        return false
      }
    }
    return true
  }

  // Promena tipa (sala ↔ bend) briše cene i polja koja važe samo za drugi tip
  const changeType = (type) => {
    if (type === form.type) return
    setForm(f => ({ ...f, type, amenities: [], capacity: '', min_guests: '', address: '', latitude: null, longitude: null }))
    setPricingSections([])
    setErrors({})
  }

  const goToStep = (key) => {
    setErrors({})
    setActiveSection(key)
  }

  const goNext = () => {
    if (!validateCurrentStep()) return
    if (stepIdx < createSteps.length - 1) {
      goToStep(createSteps[stepIdx + 1].key)
    }
  }

  const goPrev = () => {
    if (stepIdx > 0) {
      goToStep(createSteps[stepIdx - 1].key)
    }
  }

  return (
    <Layout>
      <div className="max-w-3xl mx-auto px-6">
        <Navbar title={t('Moji oglasi')} backTo="/ads" />

        <div className="mb-6">
          <h1 className="text-xl font-bold text-gray-900">
            {isEdit ? t('Uredi oglas') : t('Novi oglas')}
          </h1>
          {!isEdit && (
            <p className="text-xs text-gray-400 mt-1">
              {t('Korak')} {stepIdx + 1} {t('od')} {createSteps.length}.
            </p>
          )}
        </div>

        {isEdit && adStatus === 'approved' && (
          <div className="mb-6 p-3 bg-amber-50 border border-amber-100 rounded-xl text-amber-800 text-xs leading-relaxed">
            <strong>{t('Oglas je odobren i javno vidljiv.')}</strong> {t('Izmena sadržaja (naziv, opis, slike, video, kontakt, cene…) šalje oglas na ponovno odobrenje — dok ga administrator ne odobri, oglas neće biti javno vidljiv. Zauzete datume možete menjati bez odobrenja.')}
          </div>
        )}
        {isEdit && adStatus === 'pending' && (
          <div className="mb-6 p-3 bg-yellow-50 border border-yellow-100 rounded-xl text-yellow-800 text-xs">
            {t('Oglas čeka odobrenje administratora i do tada nije javno vidljiv.')}
          </div>
        )}

        {/* Wizard step indicator (create) ili tabs (edit) */}
        {!isEdit ? (
          <div className="mb-6 flex items-center justify-between">
            {createSteps.map((s, i) => {
              const isActive = i === stepIdx
              const isDone   = i < stepIdx
              return (
                <div key={s.key} className="flex items-center flex-1 last:flex-none">
                  <div className="flex flex-col items-center">
                    <div className={`w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold transition-colors ${
                      isActive ? 'bg-blue-600 text-white shadow-md'
                        : isDone ? 'bg-blue-100 text-blue-600'
                        : 'bg-gray-100 text-gray-400'
                    }`}>
                      {isDone ? '✓' : i + 1}
                    </div>
                    <span className={`mt-1.5 text-[11px] font-medium ${
                      isActive ? 'text-gray-900' : isDone ? 'text-blue-600' : 'text-gray-400'
                    }`}>
                      {s.label}
                    </span>
                  </div>
                  {i < createSteps.length - 1 && (
                    <div className={`flex-1 h-0.5 mx-2 mb-5 ${
                      isDone ? 'bg-blue-300' : 'bg-gray-200'
                    }`} />
                  )}
                </div>
              )
            })}
          </div>
        ) : (
          <div className="flex gap-1 mb-6 bg-gray-100 rounded-xl p-1">
            {sections.map(s => (
              <button
                key={s.key}
                type="button"
                disabled={s.disabled}
                onClick={() => setActiveSection(s.key)}
                className={`flex-1 py-2 text-xs font-semibold rounded-lg transition-all ${
                  activeSection === s.key
                    ? 'bg-white text-gray-900 shadow-sm'
                    : s.disabled
                    ? 'text-gray-300 cursor-not-allowed'
                    : 'text-gray-500 hover:text-gray-700'
                }`}
              >
                {s.label}
              </button>
            ))}
          </div>
        )}

        <form onSubmit={handleSubmit}>
          <Alert type="error">{errors.general}</Alert>

          {/* ── BASIC INFO ── */}
          {activeSection === 'basic' && (
            <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 space-y-5">
              <SectionTitle>{form.type === 'band' ? t('Podaci o bendu') : t('Podaci o sali')}</SectionTitle>

              {/* Tip oglasa — selektor */}
              {!isEdit && (
                <div>
                  <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">
                    {t('Šta oglašavate?')}
                  </label>
                  <div className="grid grid-cols-2 gap-3">
                    <button
                      type="button"
                      onClick={() => changeType('venue')}
                      className={`p-4 rounded-xl border-2 text-left transition-all ${
                        form.type === 'venue' ? 'border-blue-500 bg-blue-50' : 'border-gray-200 hover:border-gray-300'
                      }`}
                    >
                      <div className="text-2xl mb-1">🏛</div>
                      <p className="text-sm font-semibold text-gray-900">{t('Sala')}</p>
                      <p className="text-[10px] text-gray-400 mt-0.5">{t('Prostor za proslave, venčanja, događaje')}</p>
                    </button>
                    <button
                      type="button"
                      onClick={() => changeType('band')}
                      className={`p-4 rounded-xl border-2 text-left transition-all ${
                        form.type === 'band' ? 'border-purple-500 bg-purple-50' : 'border-gray-200 hover:border-gray-300'
                      }`}
                    >
                      <div className="text-2xl mb-1">🎵</div>
                      <p className="text-sm font-semibold text-gray-900">{t('Bend')}</p>
                      <p className="text-[10px] text-gray-400 mt-0.5">{t('Muzički bend, DJ, vokal za slavlja')}</p>
                    </button>
                  </div>
                </div>
              )}

              <FormField label={form.type === 'band' ? t('Naziv benda') : t('Naziv oglasa')} error={errors.title?.[0]}>
                <input
                  type="text"
                  name="title"
                  value={form.title}
                  onChange={handleChange}
                  required
                  placeholder={form.type === 'band' ? t('npr. Bend Veselje') : t('npr. Svečana sala Magnolija')}
                  className={inputClass(errors.title)}
                />
              </FormField>

              <FormField
                label={form.type === 'band' ? t('Sedište benda (grad)') : t('Grad')}
                error={errors.location?.[0]}
                hint={form.type === 'band'
                  ? t('Grad u kojem bend ima sedište. Bend može da nastupa i van ovog grada.')
                  : t('Počnite da kucate i odaberite jedan od ponuđenih gradova.')}
              >
                <CityAutocomplete
                  value={form.location}
                  onChange={(city) => {
                    setForm(f => ({ ...f, location: city }))
                    setErrors(e => ({ ...e, location: null }))
                  }}
                  placeholder={t('npr. Beograd, Novi Sad...')}
                  hasError={!!errors.location}
                />
              </FormField>

              {/* Adresa i kapacitet — samo za sale */}
              {form.type === 'venue' && (
                <>
                  <FormField
                    label={t('Adresa (opciono)')}
                    error={errors.address?.[0]}
                    hint={form.latitude && form.longitude
                      ? t('✓ Adresa je verifikovana na mapi.')
                      : form.address?.trim()
                      ? t('⚠ Izaberite adresu sa liste da bi oglas bio na mapi (ukucajte pa kliknite "Pronađi").')
                      : t('Ukucajte ulicu i broj, kliknite "Pronađi" i izaberite adresu sa liste.')}
                  >
                    <AddressAutocomplete
                      value={form.address}
                      city={form.location}
                      onChange={({ address, latitude, longitude }) => {
                        setForm(f => ({ ...f, address, latitude, longitude }))
                        setErrors(e => ({ ...e, address: null }))
                      }}
                      hasError={!!errors.address}
                    />
                  </FormField>

                  <div className="grid grid-cols-2 gap-3">
                    <FormField label={t('Min. gostiju')} error={errors.min_guests?.[0]} hint={t('Najmanji broj')}>
                      <input
                        type="number"
                        name="min_guests"
                        value={form.min_guests}
                        onChange={handleChange}
                        min="1"
                        max="10000"
                        placeholder="npr. 30"
                        className={inputClass(errors.min_guests)}
                      />
                    </FormField>
                    <FormField label={t('Max. gostiju (kapacitet)')} error={errors.capacity?.[0]} hint={t('Maksimum')}>
                      <input
                        type="number"
                        name="capacity"
                        value={form.capacity}
                        onChange={handleChange}
                        min="1"
                        max="10000"
                        placeholder="npr. 200"
                        className={inputClass(errors.capacity)}
                      />
                    </FormField>
                  </div>
                </>
              )}

              <FormField label={isBand ? t('Opis benda (opciono)') : t('Opis sale (opciono)')} error={errors.content?.[0]}>
                <textarea
                  name="content"
                  value={form.content}
                  onChange={handleChange}
                  rows={5}
                  placeholder={isBand
                    ? t('Opišite repertoar, sastav, iskustvo…')
                    : t('Opišite salu, usluge koje nudite, šta je uključeno u cenu...')}
                  className={`${inputClass(errors.content)} resize-none`}
                />
                <p className="mt-1 text-xs text-gray-300 text-right">{form.content.length} / 5000</p>
              </FormField>

              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">
                  {t('Tipovi proslava')}
                </label>
                <div className="flex flex-wrap gap-2">
                  {Object.entries(EVENT_TYPES).map(([key, label]) => (
                    <button
                      key={key}
                      type="button"
                      onClick={() => toggleEventType(key)}
                      className={`px-3 py-1.5 text-xs font-medium rounded-full border transition-all ${
                        form.event_types.includes(key)
                          ? 'bg-blue-600 text-white border-blue-600'
                          : 'border-gray-200 text-gray-600 hover:border-blue-300'
                      }`}
                    >
                      {label}
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">
                  {form.type === 'band' ? t('Šta nudi vaš bend?') : t('Šta je uključeno u cenu?')}
                </label>
                <p className="text-xs text-gray-400 mb-3">
                  {form.type === 'band'
                    ? t('Označite usluge i specijalnosti koje vaš bend pruža.')
                    : t('Označite stavke koje su uključene u osnovnu cenu zakupa.')}
                </p>
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-2">
                  {Object.entries(amenitiesForType(form.type)).map(([key, { label, icon }]) => {
                    const active = form.amenities.includes(key)
                    return (
                      <button
                        key={key}
                        type="button"
                        onClick={() => toggleAmenity(key)}
                        className={`flex items-center gap-2 px-3 py-2 rounded-xl border text-xs font-medium transition-all ${
                          active
                            ? 'bg-blue-50 border-blue-400 text-blue-700'
                            : 'border-gray-200 text-gray-600 hover:border-blue-300'
                        }`}
                      >
                        <span className="text-base">{icon}</span>
                        <span className="truncate">{label}</span>
                      </button>
                    )
                  })}
                </div>
              </div>

              <div className="border-t border-gray-100 pt-5 mt-5">
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">
                  {t('Kontakt za rezervacije')}
                </label>
                <div className="space-y-3">
                  <FormField label={t('Ime kontakt osobe')} error={errors.contact_name?.[0]}>
                    <input
                      type="text"
                      name="contact_name"
                      value={form.contact_name}
                      onChange={handleChange}
                      placeholder={t('npr. Marko Nikolić')}
                      className={inputClass(errors.contact_name)}
                    />
                  </FormField>
                  <FormField label={t('Telefon')} error={errors.contact_phone?.[0]}>
                    <input
                      type="tel"
                      name="contact_phone"
                      value={form.contact_phone}
                      onChange={handleChange}
                      placeholder="npr. +381 64 123 4567"
                      className={inputClass(errors.contact_phone)}
                    />
                  </FormField>
                  <FormField label={t('Email za rezervacije')} error={errors.contact_email?.[0]}>
                    <input
                      type="email"
                      name="contact_email"
                      value={form.contact_email}
                      onChange={handleChange}
                      placeholder={isBand ? t('npr. booking@bend.rs') : t('npr. rezervacije@sala.rs')}
                      className={inputClass(errors.contact_email)}
                    />
                  </FormField>
                </div>
              </div>
            </div>
          )}

          {/* ── MEDIA ── */}
          {activeSection === 'media' && (
            <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
              <SectionTitle>{t('Slike i video')}</SectionTitle>
              <MediaUpload
                adId={isEdit ? id : null}
                adType={form.type}
                externalErrors={uploadErrors}
                media={media}
                pending={pendingMedia}
                setPending={setPendingMedia}
                onUploaded={m => { setMedia(prev => [...prev, m]); markMediaChanged() }}
                onDeleted={mediaId => { setMedia(prev => prev.filter(m => m.id !== mediaId)); markMediaChanged() }}
              />
            </div>
          )}

          {/* ── PRICING ── */}
          {activeSection === 'pricing' && (() => {
            const pricingErrors = [...new Set([...getPricingErrors(pricingSections, refMin, refCap), ...serverPricingErrors])]
            return (
              <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <SectionTitle>{t('Cenovnik')}</SectionTitle>
                <p className="text-xs text-gray-400 mb-4">
                  {isBand
                    ? t('Definišite cenu nastupa po danu u sedmici ili za određeni datum. Potrebna je bar jedna cena.')
                    : t('Definišite cene po danu u sedmici, datumu ili broju gostiju. Potrebna je bar jedna cena.')}
                </p>
                {pendingWarnings.length > 0 && (
                  <div className="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800">
                    <p className="font-semibold mb-1">{t('Upozorenje pre čuvanja:')}</p>
                    <ul className="list-disc list-inside space-y-0.5 mb-3">
                      {pendingWarnings.map((w, i) => <li key={i}>{w}</li>)}
                    </ul>
                    <div className="flex gap-2">
                      <button
                        type="button"
                        onClick={() => saveAd(true)}
                        disabled={loading}
                        className="px-3 py-1.5 bg-amber-500 text-white rounded-lg font-semibold hover:bg-amber-600 disabled:opacity-50"
                      >
                        {t('Sačuvaj ipak')}
                      </button>
                      <button
                        type="button"
                        onClick={() => setPendingWarnings([])}
                        className="px-3 py-1.5 border border-amber-300 rounded-lg hover:bg-amber-100"
                      >
                        {t('Ispraviću cene')}
                      </button>
                    </div>
                  </div>
                )}
                {pricingErrors.length > 0 && (
                  <div className="mb-4 p-3 bg-red-50 border border-red-200 rounded-xl text-xs text-red-700">
                    <p className="font-semibold mb-1">{t('⚠ Pravila cena imaju greške:')}</p>
                    <ul className="list-disc list-inside space-y-0.5">
                      {pricingErrors.map((err, i) => <li key={i}>{err}</li>)}
                    </ul>
                  </div>
                )}
                <PricingRules
                  sections={pricingSections}
                  onChange={(s) => { setPricingSections(s); setServerPricingErrors([]); setPendingWarnings([]) }}
                  minGuests={refMin}
                  capacity={refCap}
                  isBand={isBand}
                />
              </div>
            )
          })()}

          {/* ── CALENDAR ── */}
          {activeSection === 'calendar' && (
            <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
              <SectionTitle>{t('Zauzeti datumi')}</SectionTitle>
              <p className="text-xs text-gray-400 mb-4">
                {t('Kliknite na datum da ga označite kao zauzet ili slobodan.')}
              </p>
              {isEdit ? (
                <AvailabilityCalendar
                  adId={id}
                  readOnly={false}
                  onToggle={handleToggleBooking}
                />
              ) : (
                <AvailabilityCalendar
                  adId={null}
                  readOnly={false}
                  pendingDates={pendingBookings}
                  setPendingDates={setPendingBookings}
                />
              )}
              {!isEdit && pendingBookings.length > 0 && (
                <p className="mt-3 text-xs text-blue-700 bg-blue-50 border border-blue-100 rounded-lg p-2.5">
                  {tn(pendingBookings.length, 'ℹ Označen je {n} datum kao zauzet.|ℹ Označena su {n} datuma kao zauzeta.|ℹ Označeno je {n} datuma kao zauzeto.')} {t('Datumi će biti sačuvani kada kreirate oglas.')}
                </p>
              )}
            </div>
          )}

          {/* Bottom navigation */}
          <div className="flex gap-3 mt-4 pb-10">
            {isEdit ? (
              <>
                <button
                  type="button"
                  onClick={() => navigate('/ads')}
                  className="px-5 py-2.5 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50 transition-colors"
                >
                  {t('Otkaži')}
                </button>
                <button
                  type="submit"
                  disabled={loading}
                  className="flex-1 py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 disabled:opacity-50 transition-colors"
                >
                  {loading ? t('Čuvanje...') : t('Sačuvaj izmene')}
                </button>
              </>
            ) : (
              <>
                <button
                  type="button"
                  onClick={isFirstStep ? () => navigate('/ads') : goPrev}
                  className="px-5 py-2.5 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50 transition-colors"
                >
                  {isFirstStep ? t('Otkaži') : t('← Prethodni')}
                </button>
                {!isLastStep ? (
                  <button
                    type="button"
                    onClick={goNext}
                    className="flex-1 py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 transition-colors"
                  >
                    {t('Sledeći:')} {createSteps[stepIdx + 1].label} →
                  </button>
                ) : (
                  <button
                    type="button"
                    onClick={() => saveAd()}
                    disabled={loading}
                    className="flex-1 py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 disabled:opacity-50 transition-colors"
                  >
                    {loading ? t('Čuvanje...') : t('✓ Kreiraj oglas')}
                  </button>
                )}
              </>
            )}
          </div>
        </form>
      </div>
    </Layout>
  )
}
