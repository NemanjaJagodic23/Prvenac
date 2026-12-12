import { useState, useEffect } from 'react'
import { formatDays, formatDaysCanonical, displayLabel } from '../utils/pricing'
import DatePicker from './DatePicker'
import { t, tc } from '../i18n'

// Display order: Mon → Sun (Sunday last)
// `day` is the JS day number (0=Sun, 1=Mon, ..., 6=Sat) — used for storing in the database
const DAYS = [
  { get label() { return t('Mon') }, day: 1 },
  { get label() { return t('Tue') }, day: 2 },
  { get label() { return t('Wed') }, day: 3 },
  { get label() { return t('Thu') }, day: 4 },
  { get label() { return t('Fri') }, day: 5 },
  { get label() { return t('Sat') }, day: 6 },
  { get label() { return t('Sun') }, day: 0 },
]

// A tier is "empty" if the user has entered neither min nor max yet
function isEmptyTier(t) {
  const minEmpty = t.guest_min === '' || t.guest_min == null
  const maxEmpty = t.guest_max === '' || t.guest_max == null
  return minEmpty && maxEmpty
}

// Whether two tiers overlap. The guest count is a whole number and the bounds are inclusive:
// 20–50 and 50–100 DO overlap (50 belongs to both), 30–80 and 81–150 do not overlap.
// The backend checks the same rule (AdController::validatePricingRuleRanges).
export function tiersOverlap(a, b) {
  if (isEmptyTier(a) || isEmptyTier(b)) return false
  const aMin = a.guest_min !== '' && a.guest_min != null ? parseInt(a.guest_min) : 0
  const aMax = a.guest_max !== '' && a.guest_max != null ? parseInt(a.guest_max) : Number.MAX_SAFE_INTEGER
  const bMin = b.guest_min !== '' && b.guest_min != null ? parseInt(b.guest_min) : 0
  const bMax = b.guest_max !== '' && b.guest_max != null ? parseInt(b.guest_max) : Number.MAX_SAFE_INTEGER
  return aMin <= bMax && bMin <= aMax
}

// Returns the indexes of the tiers this tier overlaps with
function tierConflicts(tiers, idx) {
  const out = []
  if (isEmptyTier(tiers[idx])) return out
  for (let i = 0; i < tiers.length; i++) {
    if (i === idx) continue
    if (tiersOverlap(tiers[idx], tiers[i])) out.push(i)
  }
  return out
}

// Reference guest range — the ad-level capacity (min_guests / capacity from "Podaci o sali")
export function getReferenceRange(minGuests, capacity) {
  const min = minGuests !== '' && minGuests != null ? parseInt(minGuests) : null
  const max = capacity   !== '' && capacity   != null ? parseInt(capacity)   : null
  if (min === null && max === null) return null
  return { min, max }
}

// Whether the tier goes outside the reference range
function tierOutOfBounds(tier, range) {
  if (!range) return null
  const tMin = tier.guest_min !== '' && tier.guest_min != null ? parseInt(tier.guest_min) : null
  const tMax = tier.guest_max !== '' && tier.guest_max != null ? parseInt(tier.guest_max) : null
  if (range.min !== null && tMin !== null && tMin < range.min) return 'min'
  if (range.max !== null && tMax !== null && tMax > range.max) return 'max'
  return null
}

// Validates all sections and returns a list of errors (string messages) — blocks saving
export function getPricingErrors(sections, minGuests, capacity) {
  const errors = []
  const range = getReferenceRange(minGuests, capacity)

  // At least one price (the backend has the same rule)
  const hasAnyPrice = sections.some(s => s.tiers.some(t => t.price !== '' && t.price != null))
  if (!hasAnyPrice) {
    errors.push(t('Add at least one price.'))
  }

  sections.forEach((section, sIdx) => {
    section.tiers.forEach((tier, tIdx) => {
      const price = tier.price !== '' && tier.price != null ? parseFloat(tier.price) : null
      if (hasAnyPrice && (price === null || !(price > 0))) {
        errors.push(t('Section {v0}: enter a price greater than 0.', { v0: sIdx + 1 }))
      }
      const min = tier.guest_min !== '' && tier.guest_min != null ? parseInt(tier.guest_min) : null
      const max = tier.guest_max !== '' && tier.guest_max != null ? parseInt(tier.guest_max) : null
      if (min !== null && max !== null && min > max) {
        errors.push(t('Section {v0}: the minimum ({min}) is greater than the maximum ({max}).', { v0: sIdx + 1, min, max }))
      }
      const conflicts = tierConflicts(section.tiers, tIdx).filter(i => i < tIdx)
      if (conflicts.length > 0) {
        errors.push(t('Section {v0}: the range {v1}–{v2} overlaps earlier prices.', { v0: sIdx + 1, v1: tier.guest_min || '0', v2: tier.guest_max || '∞' }))
      }
      // Bounds relative to the ad-level capacity
      if (range) {
        const oob = tierOutOfBounds(tier, range)
        if (oob === 'min') {
          errors.push(t("Section {v0}: the minimum number of guests cannot be less than {min} (the listing's minimum).", { v0: sIdx + 1, min: range.min }))
        } else if (oob === 'max') {
          errors.push(t('Section {v0}: the maximum number of guests cannot be greater than {max} (capacity).', { v0: sIdx + 1, max: range.max }))
        }
      }
    })
  })
  return errors
}

// Returns a list of WARNINGS on save (missing days, gaps in the ranges)
// — the user can continue, they are only informed
export function getPricingWarnings(sections, minGuests, capacity) {
  const warnings = []
  const DAY_NAMES = FULL_DAY_NAMES.map(d => tc('lowercase', d))
  const range = getReferenceRange(minGuests, capacity)

  // 1) Days of the week not covered by any section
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
      warnings.push(t('No price is set for: {v0}.', { v0: missing.join(', ') }))
    }
  }

  // 2) Gaps in the guest count (lower edge, inside a section, upper edge)
  sections.forEach((s, sIdx) => {
    const sectionLabel = displayLabel(s.label) || t('Section {v0}', { v0: sIdx + 1 })
    const tiers = s.tiers
      .filter(t => !isEmptyTier(t))
      .map(t => ({
        min: t.guest_min !== '' && t.guest_min != null ? parseInt(t.guest_min) : null,
        max: t.guest_max !== '' && t.guest_max != null ? parseInt(t.guest_max) : null,
      }))
      .filter(t => t.min !== null && t.max !== null)
      .sort((a, b) => a.min - b.min)

    if (tiers.length === 0) return

    // The guest count is a whole number: 80 is followed by 81, so 30–80 and 81–150 have no gap
    const gap = (from, to) => from === to ? `${from}` : `${from}–${to}`

    // Lower edge — if the first tier starts above the ad minimum
    if (range && range.min !== null && tiers[0].min > range.min) {
      warnings.push(t('{section}: no price for {range} guests.', { section: sectionLabel, range: gap(range.min, tiers[0].min - 1) }))
    }

    // Gaps inside a section
    for (let i = 1; i < tiers.length; i++) {
      const prev = tiers[i - 1]
      const curr = tiers[i]
      if (curr.min > prev.max + 1) {
        warnings.push(t('{section}: no price for {range} guests.', { section: sectionLabel, range: gap(prev.max + 1, curr.min - 1) }))
      }
    }

    // Upper edge — if the last tier does not reach the capacity
    if (range && range.max !== null && tiers[tiers.length - 1].max < range.max) {
      warnings.push(t('{section}: no price for {range} guests.', { section: sectionLabel, range: gap(tiers[tiers.length - 1].max + 1, range.max) }))
    }
  })

  return warnings
}

const PRESETS = [
  { label: 'Weekdays (Mon–Thu)', days: [1, 2, 3, 4] },
  { label: 'Friday',             days: [5] },
  { label: 'Saturday',           days: [6] },
  { label: 'Sunday',             days: [0] },
  { label: 'Weekend (Fri–Sun)',  days: [5, 6, 0] },
  { label: 'Every day',          days: [0, 1, 2, 3, 4, 5, 6] },
]

const FULL_DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']

// Generates a predefined label from the selected days
function autoLabelForDays(days) {
  if (!days || days.length === 0) return ''
  const sorted = [...days].map(Number).sort((a, b) => a - b)

  // Does it match one of the presets?
  const match = PRESETS.find(p => {
    const ps = [...p.days].sort((a, b) => a - b)
    return ps.length === sorted.length && ps.every((d, i) => d === sorted[i])
  })
  if (match) return match.label

  // A single day — full name
  if (sorted.length === 1) return FULL_DAY_NAMES[sorted[0]]

  // Several days — short form (canonical English — the label is stored in the database)
  return formatDaysCanonical(sorted) || ''
}

// Preset name when some of its days are already used in other sections:
// "Every day" without Mon–Thu and Fri becomes "Other days (Sat–Sun)"
function presetLabel(preset, cleanDays) {
  if (cleanDays.length === preset.days.length) return preset.label
  return `Other days (${formatDaysCanonical(cleanDays) || cleanDays.map(d => FULL_DAY_NAMES[d]).join(', ')})`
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

// isBand: a band is paid per performance — no guest count and no per-guest price
export default function PricingRules({ sections, onChange, minGuests, capacity, isBand = false }) {
  // Debouncing — validation runs 700ms after the last change,
  // so the warning does not pop up while the user is still typing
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
    // If the user has not edited the label by hand — auto-update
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
          ? <>{t('💡 Create a')} <strong>{t('section')}</strong> {t('for a group of days (e.g. weekdays, weekend, a specific date) and enter the performance price for those days.')}</>
          : <>{t('💡 Create a')} <strong>{t('section')}</strong> {t('for a group of days (e.g. weekdays, Saturday, a specific date), then add different prices for different numbers of guests inside it.')}</>}
      </div>

      {sections.length === 0 && (
        <p className="text-xs text-gray-400 py-2">{t('No prices yet. Click below to add the first section.')}</p>
      )}

      {sections.map((section, sIdx) => {
        // Days already used in OTHER sections — disabled in this one
        const usedElsewhere = new Set()
        sections.forEach((s, i) => {
          if (i !== sIdx && s.mode === 'weekdays') {
            s.days.forEach(d => usedElsewhere.add(Number(d)))
          }
        })

        // Reference range from the ad-level capacity
        const refRange = getReferenceRange(minGuests, capacity)

        return (
        <div key={section._key} className={`rounded-2xl p-4 border-2 ${
          section.is_promotion ? 'border-amber-300 bg-amber-50/30' : 'border-gray-200 bg-white'
        }`}>
          {/* Header */}
          <div className="flex items-center justify-between mb-3">
            <span className="text-xs font-semibold text-gray-500 uppercase tracking-wide">{t('Section #')}{sIdx + 1}</span>
            <button
              type="button"
              onClick={() => removeSection(sIdx)}
              className="text-xs text-red-400 hover:text-red-600"
            >
              {t('Remove section')}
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
              {t('Days of the week')}
            </button>
            <button
              type="button"
              onClick={() => updateSection(sIdx, { mode: 'date' })}
              className={`flex-1 py-1.5 text-xs font-semibold rounded-lg transition-all ${
                section.mode === 'date' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'
              }`}
            >
              {t('Specific date')}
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
                      title={isLockedAway ? t('This day is already in another section') : ''}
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
                  // Filter out preset days that are used in other sections
                  const cleanDays = p.days.filter(d => !usedElsewhere.has(d))
                  const allBlocked = cleanDays.length === 0
                  return (
                    <button
                      key={p.label}
                      type="button"
                      disabled={allBlocked}
                      title={cleanDays.length < p.days.length ? t('Days from other sections are skipped — remaining: {v0}', { v0: formatDays(cleanDays) || '' }) : ''}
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
                {t('Each day can be in only one section — days used in other sections are crossed out.')}
              </p>
            </div>
          )}

          {/* Date pickers */}
          {section.mode === 'date' && (
            <div className="grid grid-cols-2 gap-3 mb-4">
              <div>
                <label className="block text-xs text-gray-500 mb-1">{t('Date from')}</label>
                <DatePicker
                  value={section.date_from}
                  onChange={(d) => updateSection(sIdx, { date_from: d })}
                  placeholder={t('Pick a date')}
                />
              </div>
              <div>
                <label className="block text-xs text-gray-500 mb-1">{t('Date to (same for a single day)')}</label>
                <DatePicker
                  value={section.date_to}
                  onChange={(d) => updateSection(sIdx, { date_to: d })}
                  placeholder={t('Pick a date')}
                />
              </div>
            </div>
          )}

          {/* Label */}
          <div className="mb-4">
            <label className="block text-xs text-gray-500 mb-1">{t('Section name (optional)')}</label>
            <input
              type="text"
              value={section._labelTouched ? section.label : displayLabel(section.label)}
              onChange={e => updateSection(sIdx, { label: e.target.value, _labelTouched: true })}
              placeholder={t("e.g. Weekdays, Weekend, New Year's Eve...")}
              className="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>

          {/* Tiers */}
          <div className="bg-gray-50 rounded-xl p-3 space-y-2">
            <div className="text-xs font-semibold text-gray-500 mb-1">{isBand ? t('Performance price:') : t('Prices by number of guests:')}</div>
            {section.tiers.map((tier, tIdx) => {
              // Validation uses the debounced (validated) version so it does not flicker while the user types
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
              // Bounds check from the first section (only for sections 2+)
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
                    <span className="text-xs text-gray-400 shrink-0">{t('guests')}</span>

                    <span className="text-xs text-gray-300 mx-1">→</span>
                    </>)}

                    <input
                      type="number"
                      min="0.01"
                      step="any"
                      placeholder={t('Price')}
                      value={tier.price}
                      onChange={e => updateTier(sIdx, tIdx, { price: e.target.value })}
                      required
                      className="flex-1 min-w-0 px-2 py-1.5 border border-gray-200 rounded text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                    />
                    <span className="text-xs text-gray-500 px-1">EUR</span>
                    {isBand ? (
                      <span className="text-xs text-gray-500 shrink-0">{t('per performance')}</span>
                    ) : (
                      <select
                        value={tier.price_type}
                        onChange={e => updateTier(sIdx, tIdx, { price_type: e.target.value })}
                        className="px-2 py-1.5 border border-gray-200 rounded text-xs focus:outline-none focus:ring-2 focus:ring-blue-500"
                      >
                        <option value="per_guest">{t('/ guest')}</option>
                        <option value="flat">{t('total')}</option>
                      </select>
                    )}

                    {section.tiers.length > 1 && (
                      <button
                        type="button"
                        onClick={() => removeTier(sIdx, tIdx)}
                        className="text-gray-300 hover:text-red-500 px-1"
                        title={t('Remove tier')}
                      >
                        ×
                      </button>
                    )}
                  </div>

                  {invalidRange && (
                    <p className="text-[11px] text-red-500 mt-1 ml-1">
                      {t('⚠ Minimum guests (')}{vMin}{t(') is greater than the maximum (')}{vMax}).
                    </p>
                  )}
                  {!invalidRange && conflicts.length > 0 && (
                    <p className="text-[11px] text-red-500 mt-1 ml-1">
                      {t('⚠ The range overlaps price #')}{conflicts.map(c => c + 1).join(', #')} {t('in the same section.')}
                    </p>
                  )}
                  {!invalidRange && conflicts.length === 0 && oob === 'min' && refRange && (
                    <p className="text-[11px] text-red-500 mt-1 ml-1">
                      {t('⚠ The minimum cannot be less than')} {refRange.min} {t("(the listing's minimum).")}
                    </p>
                  )}
                  {!invalidRange && conflicts.length === 0 && oob === 'max' && refRange && (
                    <p className="text-[11px] text-red-500 mt-1 ml-1">
                      {t('⚠ The maximum cannot be greater than')} {refRange.max} {t('(capacity).')}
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
                {t('+ Add a price for another number of guests')}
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
              {t('🏷️ Mark the whole section as a')} <strong>{t('promotion')}</strong>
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
          {t('+ Add a new price section')}
        </button>
        {sections.length === 0 && (
          <div className="flex flex-wrap gap-1.5">
            <span className="text-xs text-gray-400 py-1">{t('Quick start:')}</span>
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
