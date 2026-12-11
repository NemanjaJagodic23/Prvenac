import { useState, useEffect } from 'react'
import { formatDays, formatDaysCanonical, displayLabel } from '../utils/pricing'
import DatePicker from './DatePicker'
import { t } from '../i18n'

// Redosled prikaza: Pon → Ned (Nedelja na kraju)
// `day` je JS broj dana (0=Ned, 1=Pon, ..., 6=Sub) — koristi se za čuvanje u bazi
const DAYS = [
  { get label() { return t('Pon') }, day: 1 },
  { get label() { return t('Uto') }, day: 2 },
  { get label() { return t('Sre') }, day: 3 },
  { get label() { return t('Čet') }, day: 4 },
  { get label() { return t('Pet') }, day: 5 },
  { get label() { return t('Sub') }, day: 6 },
  { get label() { return t('Ned') }, day: 0 },
]

// Tier je "prazan" ako korisnik još nije uneo ni min ni max
function isEmptyTier(t) {
  const minEmpty = t.guest_min === '' || t.guest_min == null
  const maxEmpty = t.guest_max === '' || t.guest_max == null
  return minEmpty && maxEmpty
}

// Da li se dva tier-a preklapaju. Broj gostiju je ceo broj i granice su uključive:
// 20–50 i 50–100 SE preklapaju (50 pripada obema), 30–80 i 81–150 se ne preklapaju.
// Isto pravilo proverava i backend (AdController::validatePricingRuleRanges).
export function tiersOverlap(a, b) {
  if (isEmptyTier(a) || isEmptyTier(b)) return false
  const aMin = a.guest_min !== '' && a.guest_min != null ? parseInt(a.guest_min) : 0
  const aMax = a.guest_max !== '' && a.guest_max != null ? parseInt(a.guest_max) : Number.MAX_SAFE_INTEGER
  const bMin = b.guest_min !== '' && b.guest_min != null ? parseInt(b.guest_min) : 0
  const bMax = b.guest_max !== '' && b.guest_max != null ? parseInt(b.guest_max) : Number.MAX_SAFE_INTEGER
  return aMin <= bMax && bMin <= aMax
}

// Vraća listu indeksa tier-ova sa kojima se ovaj tier preklapa
function tierConflicts(tiers, idx) {
  const out = []
  if (isEmptyTier(tiers[idx])) return out
  for (let i = 0; i < tiers.length; i++) {
    if (i === idx) continue
    if (tiersOverlap(tiers[idx], tiers[i])) out.push(i)
  }
  return out
}

// Referentni opseg gostiju — ad-level kapacitet (min_guests / capacity iz "Podaci o sali")
export function getReferenceRange(minGuests, capacity) {
  const min = minGuests !== '' && minGuests != null ? parseInt(minGuests) : null
  const max = capacity   !== '' && capacity   != null ? parseInt(capacity)   : null
  if (min === null && max === null) return null
  return { min, max }
}

// Da li tier izlazi iz referentnog opsega
function tierOutOfBounds(tier, range) {
  if (!range) return null
  const tMin = tier.guest_min !== '' && tier.guest_min != null ? parseInt(tier.guest_min) : null
  const tMax = tier.guest_max !== '' && tier.guest_max != null ? parseInt(tier.guest_max) : null
  if (range.min !== null && tMin !== null && tMin < range.min) return 'min'
  if (range.max !== null && tMax !== null && tMax > range.max) return 'max'
  return null
}

// Validira sve sekcije i vraća listu grešaka (string poruka) — blokira čuvanje
export function getPricingErrors(sections, minGuests, capacity) {
  const errors = []
  const range = getReferenceRange(minGuests, capacity)

  // Bar jedna cena (isto pravilo i na backendu)
  const hasAnyPrice = sections.some(s => s.tiers.some(t => t.price !== '' && t.price != null))
  if (!hasAnyPrice) {
    errors.push(t('Dodajte bar jednu cenu.'))
  }

  sections.forEach((section, sIdx) => {
    section.tiers.forEach((tier, tIdx) => {
      const price = tier.price !== '' && tier.price != null ? parseFloat(tier.price) : null
      if (hasAnyPrice && (price === null || !(price > 0))) {
        errors.push(t('Sekcija {v0}: unesite cenu veću od 0.', { v0: sIdx + 1 }))
      }
      const min = tier.guest_min !== '' && tier.guest_min != null ? parseInt(tier.guest_min) : null
      const max = tier.guest_max !== '' && tier.guest_max != null ? parseInt(tier.guest_max) : null
      if (min !== null && max !== null && min > max) {
        errors.push(t('Sekcija {v0}: minimum ({min}) je veći od maksimuma ({max}).', { v0: sIdx + 1, min, max }))
      }
      const conflicts = tierConflicts(section.tiers, tIdx).filter(i => i < tIdx)
      if (conflicts.length > 0) {
        errors.push(t('Sekcija {v0}: opseg {v1}–{v2} se preklapa sa prethodnim cenama.', { v0: sIdx + 1, v1: tier.guest_min || '0', v2: tier.guest_max || '∞' }))
      }
      // Granice u odnosu na ad-level kapacitet
      if (range) {
        const oob = tierOutOfBounds(tier, range)
        if (oob === 'min') {
          errors.push(t('Sekcija {v0}: minimum gostiju ne može biti manji od {min} (minimum oglasa).', { v0: sIdx + 1, min: range.min }))
        } else if (oob === 'max') {
          errors.push(t('Sekcija {v0}: maksimum gostiju ne može biti veći od {max} (kapacitet).', { v0: sIdx + 1, max: range.max }))
        }
      }
    })
  })
  return errors
}

// Vraća listu UPOZORENJA pri čuvanju (nedostajući dani, rupe u opsezima)
// — korisnik može da nastavi, samo se obaveštava
export function getPricingWarnings(sections, minGuests, capacity) {
  const warnings = []
  const DAY_NAMES = ['nedelja', 'ponedeljak', 'utorak', 'sreda', 'četvrtak', 'petak', 'subota'].map(d => t(d))
  const range = getReferenceRange(minGuests, capacity)

  // 1) Dani u sedmici koji nisu pokriveni nijednom sekcijom
  const usedDays = new Set()
  let hasWeekdayMode = false
  sections.forEach(s => {
    if (s.mode === 'weekdays') {
      hasWeekdayMode = true
      s.days.forEach(d => usedDays.add(Number(d)))
    }
  })
  if (hasWeekdayMode) {
    const missing = []
    for (let d = 0; d < 7; d++) {
      if (!usedDays.has(d)) missing.push(DAY_NAMES[d])
    }
    if (missing.length > 0 && missing.length < 7) {
      warnings.push(t('Nije definisana cena za: {v0}.', { v0: missing.join(', ') }))
    }
  }

  // 2) Rupe u broju gostiju (donja ivica, unutar sekcije, gornja ivica)
  sections.forEach((s, sIdx) => {
    const sectionLabel = displayLabel(s.label) || t('Sekcija {v0}', { v0: sIdx + 1 })
    const tiers = s.tiers
      .filter(t => !isEmptyTier(t))
      .map(t => ({
        min: t.guest_min !== '' && t.guest_min != null ? parseInt(t.guest_min) : null,
        max: t.guest_max !== '' && t.guest_max != null ? parseInt(t.guest_max) : null,
      }))
      .filter(t => t.min !== null && t.max !== null)
      .sort((a, b) => a.min - b.min)

    if (tiers.length === 0) return

    // Broj gostiju je ceo broj: posle 80 sledi 81, pa 30–80 i 81–150 nemaju rupu
    const gap = (from, to) => from === to ? `${from}` : `${from}–${to}`

    // Donja ivica — ako prvi tier počinje iznad minimuma oglasa
    if (range && range.min !== null && tiers[0].min > range.min) {
      warnings.push(t('{section}: nema cene za {range} gostiju.', { section: sectionLabel, range: gap(range.min, tiers[0].min - 1) }))
    }

    // Rupe unutar sekcije
    for (let i = 1; i < tiers.length; i++) {
      const prev = tiers[i - 1]
      const curr = tiers[i]
      if (curr.min > prev.max + 1) {
        warnings.push(t('{section}: nema cene za {range} gostiju.', { section: sectionLabel, range: gap(prev.max + 1, curr.min - 1) }))
      }
    }

    // Gornja ivica — ako poslednji tier ne ide do kapaciteta
    if (range && range.max !== null && tiers[tiers.length - 1].max < range.max) {
      warnings.push(t('{section}: nema cene za {range} gostiju.', { section: sectionLabel, range: gap(tiers[tiers.length - 1].max + 1, range.max) }))
    }
  })

  return warnings
}

const PRESETS = [
  { label: 'Radni dani (pon–čet)', days: [1, 2, 3, 4] },
  { label: 'Petak',                days: [5] },
  { label: 'Subota',               days: [6] },
  { label: 'Nedelja',              days: [0] },
  { label: 'Vikend (pet–ned)',     days: [5, 6, 0] },
  { label: 'Svaki dan',            days: [0, 1, 2, 3, 4, 5, 6] },
]

const FULL_DAY_NAMES = ['Nedelja', 'Ponedeljak', 'Utorak', 'Sreda', 'Četvrtak', 'Petak', 'Subota']

// Generiše predefinisan label na osnovu selektovanih dana
function autoLabelForDays(days) {
  if (!days || days.length === 0) return ''
  const sorted = [...days].map(Number).sort((a, b) => a - b)

  // Da li se poklapa sa nekim preset-om?
  const match = PRESETS.find(p => {
    const ps = [...p.days].sort((a, b) => a - b)
    return ps.length === sorted.length && ps.every((d, i) => d === sorted[i])
  })
  if (match) return match.label

  // Jedan dan — pun naziv
  if (sorted.length === 1) return FULL_DAY_NAMES[sorted[0]]

  // Više dana — skraćeni zapis (kanonski, srpski — labela se čuva u bazi)
  return formatDaysCanonical(sorted) || ''
}

// Naziv preseta kad su neki njegovi dani već zauzeti u drugim sekcijama:
// "Svaki dan" bez Pon–Čet i Pet postaje "Ostali dani (Sub, Ned)"
function presetLabel(preset, cleanDays) {
  if (cleanDays.length === preset.days.length) return preset.label
  return `Ostali dani (${formatDaysCanonical(cleanDays) || cleanDays.map(d => FULL_DAY_NAMES[d]).join(', ')})`
}

const emptyTier = (isBand = false) => ({
  _key: Math.random(),
  guest_min: '',
  guest_max: '',
  price_type: isBand ? 'flat' : 'per_guest',
  price: '',
})

const emptySection = (isBand = false) => ({
  _key: Math.random(),
  _labelTouched: false,
  mode: 'weekdays',
  days: [],
  date_from: '',
  date_to: '',
  label: '',
  is_promotion: false,
  tiers: [emptyTier(isBand)],
})

// isBand: bend se plaća po nastupu — bez broja gostiju i cene po gostu
export default function PricingRules({ sections, onChange, minGuests, capacity, isBand = false }) {
  // Debouncing — validation se proverava 700ms posle poslednje izmene,
  // da ne iskače upozorenje dok korisnik još kuca
  const [validated, setValidated] = useState(sections)
  useEffect(() => {
    const t = setTimeout(() => setValidated(sections), 700)
    return () => clearTimeout(t)
  }, [sections])

  const addSection = (preset) => {
    const s = emptySection(isBand)
    if (preset) {
      s.days = preset.days
      s.label = preset.label
    }
    onChange([...sections, s])
  }

  const removeSection = (idx) => onChange(sections.filter((_, i) => i !== idx))

  const updateSection = (idx, patch) => {
    onChange(sections.map((s, i) => i === idx ? { ...s, ...patch } : s))
  }

  const toggleDay = (idx, day) => {
    const s = sections[idx]
    const days = s.days.includes(day) ? s.days.filter(d => d !== day) : [...s.days, day].sort((a, b) => a - b)
    const patch = { days }
    // Ako korisnik nije ručno editovao label — auto-update
    if (!s._labelTouched) {
      patch.label = autoLabelForDays(days)
    }
    updateSection(idx, patch)
  }

  const addTier = (idx) => {
    const s = sections[idx]
    updateSection(idx, { tiers: [...s.tiers, emptyTier(isBand)] })
  }

  const removeTier = (sIdx, tIdx) => {
    const s = sections[sIdx]
    updateSection(sIdx, { tiers: s.tiers.filter((_, i) => i !== tIdx) })
  }

  const updateTier = (sIdx, tIdx, patch) => {
    const s = sections[sIdx]
    const tiers = s.tiers.map((t, i) => i === tIdx ? { ...t, ...patch } : t)
    updateSection(sIdx, { tiers })
  }

  return (
    <div className="space-y-4">
      <div className="bg-blue-50 border border-blue-100 rounded-xl p-3 text-xs text-blue-800 leading-relaxed">
        {isBand
          ? <>{t('💡 Kreirajte')} <strong>{t('sekciju')}</strong> {t('za grupu dana (npr. radni dani, vikend, specifičan datum) i unesite cenu nastupa za te dane.')}</>
          : <>{t('💡 Kreirajte')} <strong>{t('sekciju')}</strong> {t('za grupu dana (npr. radni dani, subota, specifičan datum), pa unutar nje dodajte različite cene za različite brojeve gostiju.')}</>}
      </div>

      {sections.length === 0 && (
        <p className="text-xs text-gray-400 py-2">{t('Nema definisanih cena. Kliknite ispod da dodate prvu sekciju.')}</p>
      )}

      {sections.map((section, sIdx) => {
        // Dani već zauzeti u DRUGIM sekcijama — disable u ovoj
        const usedElsewhere = new Set()
        sections.forEach((s, i) => {
          if (i !== sIdx && s.mode === 'weekdays') {
            s.days.forEach(d => usedElsewhere.add(Number(d)))
          }
        })

        // Referentni opseg iz ad-level kapaciteta
        const refRange = getReferenceRange(minGuests, capacity)

        return (
        <div key={section._key} className={`rounded-2xl p-4 border-2 ${
          section.is_promotion ? 'border-amber-300 bg-amber-50/30' : 'border-gray-200 bg-white'
        }`}>
          {/* Header */}
          <div className="flex items-center justify-between mb-3">
            <span className="text-xs font-semibold text-gray-500 uppercase tracking-wide">{t('Sekcija #')}{sIdx + 1}</span>
            <button
              type="button"
              onClick={() => removeSection(sIdx)}
              className="text-xs text-red-400 hover:text-red-600"
            >
              {t('Ukloni sekciju')}
            </button>
          </div>

          {/* Mode tabs */}
          <div className="flex gap-1 bg-gray-100 rounded-xl p-1 mb-4">
            <button
              type="button"
              onClick={() => updateSection(sIdx, { mode: 'weekdays' })}
              className={`flex-1 py-1.5 text-xs font-semibold rounded-lg transition-all ${
                section.mode === 'weekdays' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'
              }`}
            >
              {t('Dani u sedmici')}
            </button>
            <button
              type="button"
              onClick={() => updateSection(sIdx, { mode: 'date' })}
              className={`flex-1 py-1.5 text-xs font-semibold rounded-lg transition-all ${
                section.mode === 'date' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'
              }`}
            >
              {t('Specifičan datum')}
            </button>
          </div>

          {/* Day selector */}
          {section.mode === 'weekdays' && (
            <div className="space-y-2 mb-4">
              <div className="flex flex-wrap gap-1.5">
                {DAYS.map(({ label, day }) => {
                  const isSelected   = section.days.includes(day)
                  const isLockedAway = usedElsewhere.has(day) && !isSelected
                  return (
                    <button
                      key={day}
                      type="button"
                      disabled={isLockedAway}
                      title={isLockedAway ? t('Ovaj dan je već u drugoj sekciji') : ''}
                      onClick={() => !isLockedAway && toggleDay(sIdx, day)}
                      className={`w-12 py-1.5 text-xs font-medium rounded-lg border transition-all ${
                        isSelected
                          ? 'bg-blue-600 text-white border-blue-600'
                          : isLockedAway
                          ? 'border-gray-100 text-gray-300 bg-gray-50 cursor-not-allowed line-through'
                          : 'border-gray-200 text-gray-600 hover:border-blue-300'
                      }`}
                    >
                      {label}
                    </button>
                  )
                })}
              </div>
              <div className="flex flex-wrap gap-1">
                {PRESETS.map(p => {
                  // Filtriraj dane preset-a koji su zauzeti u drugim sekcijama
                  const cleanDays = p.days.filter(d => !usedElsewhere.has(d))
                  const allBlocked = cleanDays.length === 0
                  return (
                    <button
                      key={p.label}
                      type="button"
                      disabled={allBlocked}
                      title={cleanDays.length < p.days.length ? t('Dani iz drugih sekcija se preskaču — ostaje: {v0}', { v0: formatDays(cleanDays) || '' }) : ''}
                      onClick={() => updateSection(sIdx, { days: cleanDays, label: presetLabel(p, cleanDays), _labelTouched: false })}
                      className={`px-2 py-1 text-[11px] border rounded-md transition-colors ${
                        allBlocked
                          ? 'border-gray-100 text-gray-300 cursor-not-allowed'
                          : 'text-gray-500 hover:text-blue-600 border-gray-200 hover:border-blue-300'
                      }`}
                    >
                      {displayLabel(cleanDays.length < p.days.length && !allBlocked ? presetLabel(p, cleanDays) : p.label)}
                    </button>
                  )
                })}
              </div>
              <p className="text-[11px] text-gray-400">
                {t('Svaki dan može biti samo u jednoj sekciji — dani zauzeti u drugim sekcijama su precrtani.')}
              </p>
            </div>
          )}

          {/* Date pickers */}
          {section.mode === 'date' && (
            <div className="grid grid-cols-2 gap-3 mb-4">
              <div>
                <label className="block text-xs text-gray-500 mb-1">{t('Datum od')}</label>
                <DatePicker
                  value={section.date_from}
                  onChange={(d) => updateSection(sIdx, { date_from: d })}
                  placeholder={t('Izaberi datum')}
                />
              </div>
              <div>
                <label className="block text-xs text-gray-500 mb-1">{t('Datum do (isti za jedan dan)')}</label>
                <DatePicker
                  value={section.date_to}
                  onChange={(d) => updateSection(sIdx, { date_to: d })}
                  placeholder={t('Izaberi datum')}
                />
              </div>
            </div>
          )}

          {/* Label */}
          <div className="mb-4">
            <label className="block text-xs text-gray-500 mb-1">{t('Naziv sekcije (opciono)')}</label>
            <input
              type="text"
              value={section._labelTouched ? section.label : displayLabel(section.label)}
              onChange={e => updateSection(sIdx, { label: e.target.value, _labelTouched: true })}
              placeholder={t('npr. Radni dani, Vikend, Nova godina...')}
              className="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>

          {/* Tiers */}
          <div className="bg-gray-50 rounded-xl p-3 space-y-2">
            <div className="text-xs font-semibold text-gray-500 mb-1">{isBand ? t('Cena nastupa:') : t('Cene za broj gostiju:')}</div>
            {section.tiers.map((tier, tIdx) => {
              // Validacija koristi debounced (validated) verziju da ne treperi dok korisnik kuca
              const validatedSection = validated[sIdx]
              const validatedTier = validatedSection?.tiers?.[tIdx]
              const conflicts = validatedSection && validatedTier
                ? tierConflicts(validatedSection.tiers, tIdx)
                : []
              const vMin = validatedTier && validatedTier.guest_min !== '' && validatedTier.guest_min != null
                ? parseInt(validatedTier.guest_min) : null
              const vMax = validatedTier && validatedTier.guest_max !== '' && validatedTier.guest_max != null
                ? parseInt(validatedTier.guest_max) : null
              const invalidRange = vMin !== null && vMax !== null && vMin > vMax
              // Provera granica iz prve sekcije (samo za sekcije 2+)
              const oob = refRange && validatedTier ? tierOutOfBounds(validatedTier, refRange) : null
              const hasError = conflicts.length > 0 || invalidRange || !!oob

              return (
                <div key={tier._key}>
                  <div className={`flex items-center gap-2 bg-white rounded-lg p-2 border ${
                    hasError ? 'border-red-300 ring-1 ring-red-200' : 'border-gray-100'
                  }`}>
                    {!isBand && (<>
                    <input
                      type="number"
                      min="1"
                      value={tier.guest_min}
                      onChange={e => updateTier(sIdx, tIdx, { guest_min: e.target.value })}
                      className={`w-16 px-2 py-1.5 border rounded text-sm text-center focus:outline-none focus:ring-2 focus:ring-blue-500 ${
                        hasError ? 'border-red-300 bg-red-50' : 'border-gray-200'
                      }`}
                    />
                    <span className="text-xs text-gray-400">–</span>
                    <input
                      type="number"
                      min="1"
                      value={tier.guest_max}
                      onChange={e => updateTier(sIdx, tIdx, { guest_max: e.target.value })}
                      className={`w-16 px-2 py-1.5 border rounded text-sm text-center focus:outline-none focus:ring-2 focus:ring-blue-500 ${
                        hasError ? 'border-red-300 bg-red-50' : 'border-gray-200'
                      }`}
                    />
                    <span className="text-xs text-gray-400 shrink-0">{t('gostiju')}</span>

                    <span className="text-xs text-gray-300 mx-1">→</span>
                    </>)}

                    <input
                      type="number"
                      min="0.01"
                      step="any"
                      placeholder={t('Cena')}
                      value={tier.price}
                      onChange={e => updateTier(sIdx, tIdx, { price: e.target.value })}
                      required
                      className="flex-1 min-w-0 px-2 py-1.5 border border-gray-200 rounded text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                    />
                    <span className="text-xs text-gray-500 px-1">EUR</span>
                    {isBand ? (
                      <span className="text-xs text-gray-500 shrink-0">{t('po nastupu')}</span>
                    ) : (
                      <select
                        value={tier.price_type}
                        onChange={e => updateTier(sIdx, tIdx, { price_type: e.target.value })}
                        className="px-2 py-1.5 border border-gray-200 rounded text-xs focus:outline-none focus:ring-2 focus:ring-blue-500"
                      >
                        <option value="per_guest">{t('/ gost')}</option>
                        <option value="flat">{t('ukupno')}</option>
                      </select>
                    )}

                    {section.tiers.length > 1 && (
                      <button
                        type="button"
                        onClick={() => removeTier(sIdx, tIdx)}
                        className="text-gray-300 hover:text-red-500 px-1"
                        title={t('Ukloni tier')}
                      >
                        ×
                      </button>
                    )}
                  </div>

                  {invalidRange && (
                    <p className="text-[11px] text-red-500 mt-1 ml-1">
                      {t('⚠ Minimum gostiju (')}{vMin}{t(') je veći od maksimuma (')}{vMax}).
                    </p>
                  )}
                  {!invalidRange && conflicts.length > 0 && (
                    <p className="text-[11px] text-red-500 mt-1 ml-1">
                      {t('⚠ Opseg se preklapa sa cenom #')}{conflicts.map(c => c + 1).join(', #')} {t('u istoj sekciji.')}
                    </p>
                  )}
                  {!invalidRange && conflicts.length === 0 && oob === 'min' && refRange && (
                    <p className="text-[11px] text-red-500 mt-1 ml-1">
                      {t('⚠ Minimum ne može biti manji od')} {refRange.min} {t('(minimum oglasa).')}
                    </p>
                  )}
                  {!invalidRange && conflicts.length === 0 && oob === 'max' && refRange && (
                    <p className="text-[11px] text-red-500 mt-1 ml-1">
                      {t('⚠ Maksimum ne može biti veći od')} {refRange.max} {t('(kapacitet).')}
                    </p>
                  )}
                </div>
              )
            })}

            {!isBand && (
              <button
                type="button"
                onClick={() => addTier(sIdx)}
                className="text-xs text-blue-600 hover:text-blue-700 font-medium"
              >
                {t('+ Dodaj cenu za drugi broj gostiju')}
              </button>
            )}
          </div>

          {/* Promo */}
          <label className="flex items-center gap-2 cursor-pointer pt-3 mt-1">
            <input
              type="checkbox"
              checked={section.is_promotion}
              onChange={e => updateSection(sIdx, { is_promotion: e.target.checked })}
              className="w-4 h-4 rounded text-blue-600 focus:ring-blue-500"
            />
            <span className="text-xs text-gray-700">
              {t('🏷️ Označi celu sekciju kao')} <strong>{t('promociju')}</strong>
            </span>
          </label>
        </div>
        )
      })}

      {/* Add section buttons */}
      <div className="space-y-2">
        <button
          type="button"
          onClick={() => addSection()}
          className="w-full py-2.5 border-2 border-dashed border-gray-200 rounded-xl text-sm text-gray-400 hover:border-blue-300 hover:text-blue-500 transition-colors"
        >
          {t('+ Dodaj novu sekciju cena')}
        </button>
        {sections.length === 0 && (
          <div className="flex flex-wrap gap-1.5">
            <span className="text-xs text-gray-400 py-1">{t('Brzi početak:')}</span>
            {PRESETS.slice(0, 4).map(p => (
              <button
                key={p.label}
                type="button"
                onClick={() => addSection(p)}
                className="px-2.5 py-1 text-xs text-blue-600 hover:text-blue-700 border border-blue-200 rounded-lg"
              >
                + {displayLabel(p.label)}
              </button>
            ))}
          </div>
        )}
      </div>
    </div>
  )
}
