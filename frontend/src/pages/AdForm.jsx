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
  get wedding() { return t('Wedding') },
  get birthday_child() { return t("Children's birthday") },
  get birthday_adult() { return t('Private celebration') },
  get corporate() { return t('Corporate event') },
  get baptism() { return t('Christening') },
  get prom() { return t('Prom') },
  get anniversary() { return t('Anniversary') },
}

const inputClass = (hasError) =>
  `w-full px-3 py-2.5 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors ${
    hasError ? 'border-red-300 bg-red-50' : 'border-gray-200 focus:border-blue-400'
  }`

const SectionTitle = ({ children }) => (
  <h2 className="text-sm font-bold text-gray-700 uppercase tracking-wide mb-4">{children}</h2>
)

// Groups flat rules into sections + tiers (by the same set: days / date / label / promo)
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
        _labelTouched: true,  // A saved label is not changed automatically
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

// Flatten sections + tiers into a flat list of rules ready for the API
// (band: price per performance, no guest count)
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
  // Upload errors left after the ad was created (redirect to edit, "Slike & Video" tab)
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
  // Moderation status of the ad being edited (edit only) and whether an image change already sent the ad for approval
  const [adStatus, setAdStatus] = useState(null)
  const [movedToModeration, setMovedToModeration] = useState(false)
  const [errors, setErrors] = useState(uploadErrors.length
    ? { general: t('The listing has been saved, but some files were not uploaded — the reasons are listed below.') }
    : {})
  const [loading, setLoading] = useState(false)
  const [fetching, setFetching] = useState(isEdit)
  const [activeSection, setActiveSection] = useState(location.state?.section || 'basic')
  // Price warnings the user must confirm before saving (instead of a native confirm)
  const [pendingWarnings, setPendingWarnings] = useState([])
  // Price errors returned by the server (422)
  const [serverPricingErrors, setServerPricingErrors] = useState([])
  const isBand = form.type === 'band'

  // Adding/deleting an image on an approved ad sends it back for approval immediately (the server does the same)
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
        const ad = res.data.data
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

  // After creating with failed uploads the form switches to edit — show the reasons on the "Slike & Video" tab
  useEffect(() => {
    if (location.state?.uploadErrors?.length) {
      setErrors({ general: t('The listing has been saved, but some files were not uploaded — the reasons are listed below.') })
      setActiveSection(location.state.section || 'media')
    }
  }, [location.state])

  // Release blob URLs on unmount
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

  // A band has no capacity or guest minimum
  const refMin = isBand ? null : form.min_guests
  const refCap = isBand ? null : form.capacity

  // All errors of the "Osnovni podaci" step at once, each next to its field
  const validateBasic = () => {
    const e = {}
    if (!form.title.trim()) e.title = [t('Enter a name.')]
    if (!form.location)     e.location = [t('Choose a city from the list.')]

    if (form.contact_email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.contact_email.trim())) {
      e.contact_email = [t('The email address is not valid.')]
    }

    // Phone — only digits, spaces, "+", "-" and at least 6 digits
    const phone = form.contact_phone?.trim() || ''
    if (phone && phone !== '+381') {
      if (!/^\+?[\d\s\-]+$/.test(phone)) {
        e.contact_phone = [t('The phone number may contain only digits, spaces and the "+" sign.')]
      } else if (phone.replace(/\D/g, '').length < 6) {
        e.contact_phone = [t('The phone number must have at least 6 digits.')]
      }
    }

    if (!isBand) {
      const cap = form.capacity   ? parseInt(form.capacity)   : null
      const min = form.min_guests ? parseInt(form.min_guests) : null
      if (cap !== null && min !== null && min > cap) {
        e.min_guests = [t('The minimum cannot be greater than the capacity.')]
      }
      // A typed address not picked from the list has no coordinates → the ad would not be on the map
      if (form.address?.trim() && !(form.latitude && form.longitude)) {
        e.address = [t('Choose an address from the list so the listing appears on the map.')]
      }
    }
    return e
  }

  const showBasicErrors = (e) => {
    setErrors({ ...e, general: t('Please correct the highlighted fields.') })
    setActiveSection('basic')
  }

  // Actually saving the ad — called ONLY explicitly (click on "Kreiraj oglas" / "Sačuvaj izmene")
  // confirmed = the user has already seen the price warnings and chose "Sačuvaj ipak"
  const saveAd = async (confirmed = false) => {
    const basicErrors = validateBasic()
    if (Object.keys(basicErrors).length > 0) {
      showBasicErrors(basicErrors)
      return
    }

    const pricingErrors = getPricingErrors(pricingSections, refMin, refCap)
    if (pricingErrors.length > 0) {
      setErrors({ general: t('The prices have errors — see the list below.') })
      setActiveSection('pricing')
      return
    }

    // Soft warnings — shown in the form, the user decides whether to continue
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
        moderationMessage = res.data.meta?.requires_moderation || movedToModeration
          ? t('Your changes have been saved and are awaiting administrator approval. Until then, the listing is not publicly visible.')
          : null
      } else {
        const res = await api.post('/api/ads', payload)
        newAdId = res.data.data?.id
      }

      // Upload all local (pending) files after creating — the error reason comes from the server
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
            failures.push(t('{name} – the connection to the server was lost', { name: item.file.name }))
          }
          URL.revokeObjectURL(item.preview)
        }
        setPendingMedia([])
      }

      // Send pending bookings (new ad only)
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
        // The ad is saved — switch to edit, the media tab, and show the reasons in the form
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
            return msgs.map(msg => (m ? t('Price #{v0}: ', { v0: Number(m[1]) + 1 }) : '') + msg)
          }))]
        const basic = Object.fromEntries(Object.entries(all).filter(([k]) => !k.startsWith('pricing_rules')))
        if (Object.keys(basic).length > 0) {
          showBasicErrors(basic)
          setServerPricingErrors(pricing)
        } else {
          setServerPricingErrors(pricing)
          setErrors({ general: t('The prices have errors — see the list below.') })
          setActiveSection('pricing')
        }
      } else {
        setErrors({ general: err.response?.data?.message || t('Error.') })
        setActiveSection('basic')
      }
    } finally {
      setLoading(false)
    }
  }

  // Form submit handler — only navigation in create mode, saving only in edit mode
  const handleSubmit = (e) => {
    e.preventDefault()
    if (isEdit) {
      saveAd()
      return
    }
    // In create mode — Enter / form submit never saves the ad, it only goes to the next step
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
    { key: 'basic',     label: t('Basic details') },
    { key: 'media',     label: t('Photos & Video') },
    { key: 'pricing',   label: t('Prices') },
    { key: 'calendar',  label: t('Calendar') },
  ]

  // Wizard steps (create mode only): basic → pricing → media → calendar
  const createSteps = [
    { key: 'basic',    label: t('Basic details'), short: t('Details') },
    { key: 'pricing',  label: t('Prices'),           short: t('Prices') },
    { key: 'media',    label: t('Photos & Video'),  short: t('Media') },
    { key: 'calendar', label: t('Calendar'),       short: t('Calendar') },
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
        setErrors({ general: t('The prices have errors — see the list below.') })
        return false
      }
    }
    return true
  }

  // Changing the type (venue ↔ band) clears the prices and fields that apply only to the other type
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
        <Navbar title={t('My listings')} backTo="/ads" />

        <div className="mb-6">
          <h1 className="text-xl font-bold text-gray-900">
            {isEdit ? t('Edit listing') : t('New listing')}
          </h1>
          {!isEdit && (
            <p className="text-xs text-gray-400 mt-1">
              {t('Step')} {stepIdx + 1} {t('of')} {createSteps.length}.
            </p>
          )}
        </div>

        {isEdit && adStatus === 'approved' && (
          <div className="mb-6 p-3 bg-amber-50 border border-amber-100 rounded-xl text-amber-800 text-xs leading-relaxed">
            <strong>{t('The listing is approved and publicly visible.')}</strong> {t('Changing the content (name, description, photos, video, contact, prices…) sends the listing for approval again — until an administrator approves it, the listing will not be publicly visible. You can change booked dates without approval.')}
          </div>
        )}
        {isEdit && adStatus === 'pending' && (
          <div className="mb-6 p-3 bg-yellow-50 border border-yellow-100 rounded-xl text-yellow-800 text-xs">
            {t('The listing is awaiting administrator approval and is not publicly visible until then.')}
          </div>
        )}

        {/* Wizard step indicator (create) or tabs (edit) */}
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
              <SectionTitle>{form.type === 'band' ? t('Band details') : t('Venue details')}</SectionTitle>

              {/* Ad type — selector */}
              {!isEdit && (
                <div>
                  <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">
                    {t('What are you listing?')}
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
                      <p className="text-sm font-semibold text-gray-900">{t('Venue')}</p>
                      <p className="text-[10px] text-gray-400 mt-0.5">{t('A space for celebrations, weddings and events')}</p>
                    </button>
                    <button
                      type="button"
                      onClick={() => changeType('band')}
                      className={`p-4 rounded-xl border-2 text-left transition-all ${
                        form.type === 'band' ? 'border-purple-500 bg-purple-50' : 'border-gray-200 hover:border-gray-300'
                      }`}
                    >
                      <div className="text-2xl mb-1">🎵</div>
                      <p className="text-sm font-semibold text-gray-900">{t('Band')}</p>
                      <p className="text-[10px] text-gray-400 mt-0.5">{t('A music band, DJ or singer for celebrations')}</p>
                    </button>
                  </div>
                </div>
              )}

              <FormField label={form.type === 'band' ? t('Band name') : t('Listing name')} error={errors.title?.[0]}>
                <input
                  type="text"
                  name="title"
                  value={form.title}
                  onChange={handleChange}
                  required
                  placeholder={form.type === 'band' ? t('e.g. Bend Veselje') : t('e.g. Svečana sala Magnolija')}
                  className={inputClass(errors.title)}
                />
              </FormField>

              <FormField
                label={form.type === 'band' ? t('Band home city') : t('City')}
                error={errors.location?.[0]}
                hint={form.type === 'band'
                  ? t('The city where the band is based. The band can also perform outside this city.')
                  : t('Start typing and choose one of the suggested cities.')}
              >
                <CityAutocomplete
                  value={form.location}
                  onChange={(city) => {
                    setForm(f => ({ ...f, location: city }))
                    setErrors(e => ({ ...e, location: null }))
                  }}
                  placeholder={t('e.g. Beograd, Novi Sad...')}
                  hasError={!!errors.location}
                />
              </FormField>

              {/* Address and capacity — venues only */}
              {form.type === 'venue' && (
                <>
                  <FormField
                    label={t('Address (optional)')}
                    error={errors.address?.[0]}
                    hint={form.latitude && form.longitude
                      ? t('✓ The address is verified on the map.')
                      : form.address?.trim()
                      ? t('⚠ Choose an address from the list so the listing appears on the map (type it, then click "Find").')
                      : t('Type the street and number, click "Find" and choose the address from the list.')}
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
                    <FormField label={t('Min. guests')} error={errors.min_guests?.[0]} hint={t('Smallest number')}>
                      <input
                        type="number"
                        name="min_guests"
                        value={form.min_guests}
                        onChange={handleChange}
                        min="1"
                        max="10000"
                        placeholder={t('e.g. {example}', { example: 30 })}
                        className={inputClass(errors.min_guests)}
                      />
                    </FormField>
                    <FormField label={t('Max. guests (capacity)')} error={errors.capacity?.[0]} hint={t('Maximum')}>
                      <input
                        type="number"
                        name="capacity"
                        value={form.capacity}
                        onChange={handleChange}
                        min="1"
                        max="10000"
                        placeholder={t('e.g. {example}', { example: 200 })}
                        className={inputClass(errors.capacity)}
                      />
                    </FormField>
                  </div>
                </>
              )}

              <FormField label={isBand ? t('Band description (optional)') : t('Venue description (optional)')} error={errors.content?.[0]}>
                <textarea
                  name="content"
                  value={form.content}
                  onChange={handleChange}
                  rows={5}
                  placeholder={isBand
                    ? t('Describe the repertoire, line-up, experience…')
                    : t('Describe the venue, the services you offer, what is included in the price...')}
                  className={`${inputClass(errors.content)} resize-none`}
                />
                <p className="mt-1 text-xs text-gray-300 text-right">{form.content.length} / 5000</p>
              </FormField>

              <div>
                <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">
                  {t('Types of celebrations')}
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
                  {form.type === 'band' ? t('What does your band offer?') : t('What is included in the price?')}
                </label>
                <p className="text-xs text-gray-400 mb-3">
                  {form.type === 'band'
                    ? t('Select the services and specialties your band provides.')
                    : t('Select the items included in the base rental price.')}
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
                  {t('Booking contact')}
                </label>
                <div className="space-y-3">
                  <FormField label={t('Contact person')} error={errors.contact_name?.[0]}>
                    <input
                      type="text"
                      name="contact_name"
                      value={form.contact_name}
                      onChange={handleChange}
                      placeholder={t('e.g. Marko Nikolić')}
                      className={inputClass(errors.contact_name)}
                    />
                  </FormField>
                  <FormField label={t('Phone')} error={errors.contact_phone?.[0]}>
                    <input
                      type="tel"
                      name="contact_phone"
                      value={form.contact_phone}
                      onChange={handleChange}
                      placeholder={t('e.g. {example}', { example: '+381 64 123 4567' })}
                      className={inputClass(errors.contact_phone)}
                    />
                  </FormField>
                  <FormField label={t('Booking email')} error={errors.contact_email?.[0]}>
                    <input
                      type="email"
                      name="contact_email"
                      value={form.contact_email}
                      onChange={handleChange}
                      placeholder={isBand ? t('e.g. booking@band.rs') : t('e.g. bookings@venue.rs')}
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
              <SectionTitle>{t('Photos and video')}</SectionTitle>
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
                <SectionTitle>{t('Price list')}</SectionTitle>
                <p className="text-xs text-gray-400 mb-4">
                  {isBand
                    ? t('Set the performance price by day of the week or for a specific date. At least one price is required.')
                    : t('Set prices by day of the week, date or number of guests. At least one price is required.')}
                </p>
                {pendingWarnings.length > 0 && (
                  <div className="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800">
                    <p className="font-semibold mb-1">{t('Warning before saving:')}</p>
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
                        {t('Save anyway')}
                      </button>
                      <button
                        type="button"
                        onClick={() => setPendingWarnings([])}
                        className="px-3 py-1.5 border border-amber-300 rounded-lg hover:bg-amber-100"
                      >
                        {t("I'll fix the prices")}
                      </button>
                    </div>
                  </div>
                )}
                {pricingErrors.length > 0 && (
                  <div className="mb-4 p-3 bg-red-50 border border-red-200 rounded-xl text-xs text-red-700">
                    <p className="font-semibold mb-1">{t('⚠ The price rules have errors:')}</p>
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
              <SectionTitle>{t('Booked dates')}</SectionTitle>
              <p className="text-xs text-gray-400 mb-4">
                {t('Click a date to mark it as booked or available.')}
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
                  {tn(pendingBookings.length, 'ℹ {n} date is marked as booked.|ℹ {n} dates are marked as booked.')} {t('The dates will be saved when you create the listing.')}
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
                  {t('Cancel')}
                </button>
                <button
                  type="submit"
                  disabled={loading}
                  className="flex-1 py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 disabled:opacity-50 transition-colors"
                >
                  {loading ? t('Saving...') : t('Save changes')}
                </button>
              </>
            ) : (
              <>
                <button
                  type="button"
                  onClick={isFirstStep ? () => navigate('/ads') : goPrev}
                  className="px-5 py-2.5 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50 transition-colors"
                >
                  {isFirstStep ? t('Cancel') : t('← Previous')}
                </button>
                {!isLastStep ? (
                  <button
                    type="button"
                    onClick={goNext}
                    className="flex-1 py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 transition-colors"
                  >
                    {t('Next:')} {createSteps[stepIdx + 1].label} →
                  </button>
                ) : (
                  <button
                    type="button"
                    onClick={() => saveAd()}
                    disabled={loading}
                    className="flex-1 py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 disabled:opacity-50 transition-colors"
                  >
                    {loading ? t('Saving...') : t('✓ Create listing')}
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
