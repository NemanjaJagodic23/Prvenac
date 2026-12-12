import { useState, useMemo, useEffect } from 'react'
import { rulesForDate, parseLocalDate, displayLabel } from '../utils/pricing'
import { t, tc, tn, locale } from '../i18n'

const DAY_LABELS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']

export default function PriceCalculator({ rules, capacity, minGuests, date, initialGuests, isBand = false }) {
  // Allowed guest range: [min_guests, capacity]
  const lo = Math.max(1, Number(minGuests) || 1)
  const hi = Math.max(lo, Number(capacity) || 10000)
  const clamp = (n) => Math.max(lo, Math.min(hi, n))

  const [guests, setGuests] = useState(() => clamp(initialGuests || 50))
  // Text in the field — free typing is allowed, clamped to the limit on blur
  const [draft, setDraft] = useState(String(guests))

  useEffect(() => { setDraft(String(guests)) }, [guests])

  const matching = useMemo(() => {
    if (!rules?.length) return []
    // Band: the price does not depend on the guest count
    const forGuests = isBand ? rules : rules.filter(r => {
      const min = r.guest_min ?? 0
      const max = r.guest_max ?? Number.MAX_SAFE_INTEGER
      return guests >= min && guests <= max
    })
    return rulesForDate(forGuests, date)
      .map(r => ({
        ...r,
        total: r.price_type === 'per_guest' && !isBand ? Number(r.price) * guests : Number(r.price),
      }))
      .sort((a, b) => a.total - b.total)
  }, [rules, guests, date, isBand])

  const typed = parseInt(draft, 10)
  const overCapacity = !isBand && capacity  && typed > hi
  const underMinimum = !isBand && minGuests && typed < lo
  const outOfRange = !(typed >= lo && typed <= hi)

  const step = (delta) => setGuests(g => clamp(g + delta))

  const handleChange = (value) => {
    setDraft(value)
    const n = parseInt(value, 10)
    if (n >= lo && n <= hi) setGuests(n)
  }

  const handleBlur = () => {
    const n = parseInt(draft, 10)
    const fixed = Number.isNaN(n) ? guests : clamp(n)
    setGuests(fixed)
    setDraft(String(fixed))
  }

  const dayName = date ? tc('lowercase', DAY_LABELS[parseLocalDate(date).getDay()]) : null
  const hasPromo = matching.some(r => r.is_promotion)

  return (
    <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
      <h2 className="text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">
        {isBand ? t('Estimated price') : t('Calculate the price')}
      </h2>
      <p className="text-xs text-gray-400 mb-4">
        {date
          ? <>{t('Prices for')} <strong>{parseLocalDate(date).toLocaleDateString(locale(), { day: 'numeric', month: 'long', year: 'numeric' })}</strong> ({dayName}):</>
          : <>{t('Pick a date in the calendar above or look at all available prices.')}</>}
      </p>

      {!isBand && (
        <>
          {/* Guest count */}
          <div>
            <label className="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1.5">{t('Number of guests')}</label>
            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={() => step(-10)}
                disabled={guests <= lo}
                className="w-10 h-10 rounded-lg border border-gray-200 text-gray-500 hover:bg-gray-50 transition-colors text-sm font-medium disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-transparent"
              >
                −10
              </button>
              <input
                type="number"
                min={lo}
                max={hi}
                value={draft}
                onChange={e => handleChange(e.target.value)}
                onBlur={handleBlur}
                onKeyDown={e => { if (e.key === 'Enter') e.currentTarget.blur() }}
                className="flex-1 px-3 py-2 border border-gray-200 rounded-xl text-center text-lg font-bold text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500"
              />
              <button
                type="button"
                onClick={() => step(10)}
                disabled={guests >= hi}
                className="w-10 h-10 rounded-lg border border-gray-200 text-gray-500 hover:bg-gray-50 transition-colors text-sm font-medium disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-transparent"
              >
                +10
              </button>
            </div>
          </div>

          <p className="text-xs text-gray-400 text-center my-4">
            {tn(guests, '{n} guest|{n} guests')}
          </p>
        </>
      )}

      {/* Promo banner */}
      {hasPromo && (
        <div className="p-2.5 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-800 mb-3 flex items-center gap-2">
          <span>🏷️</span>
          <span><strong>{t('Promotion active')}</strong> {t('for the selected date!')}</span>
        </div>
      )}

      {/* Warnings */}
      {overCapacity && (
        <div className="p-2.5 bg-orange-50 border border-orange-100 rounded-lg text-xs text-orange-700 mb-4">
          {t('⚠ The venue has a maximum capacity of')} {capacity} {t('guests.')}
        </div>
      )}

      {underMinimum && (
        <div className="p-2.5 bg-orange-50 border border-orange-100 rounded-lg text-xs text-orange-700 mb-4">
          {t('⚠ The venue is not rented for fewer than')} {minGuests} {t('guests.')}
        </div>
      )}

      {/* Price list */}
      {!isBand && outOfRange ? null : matching.length === 0 ? (
        <div className="p-4 bg-gray-50 rounded-xl text-center">
          <p className="text-sm text-gray-500">{t('No price available')}</p>
          <p className="text-xs text-gray-400 mt-1">
            {isBand
              ? (date ? t('for {day}', { day: dayName }) : '')
              : (date ? t('for {guests} guests ({day})', { guests, day: dayName }) : t('for {guests} guests', { guests }))}
          </p>
        </div>
      ) : (
        <div className="space-y-2">
          {matching.map((rule, i) => {
            const isCheapest = i === 0 && matching.length > 1
            return (
              <div
                key={rule.id}
                className={`p-3 rounded-xl ${
                  rule.is_promotion
                    ? 'bg-amber-50 border-2 border-amber-400'
                    : isCheapest
                    ? 'bg-blue-50 border-2 border-blue-500'
                    : 'bg-gray-50 border border-gray-100'
                }`}
              >
                <div className="flex items-start justify-between gap-3">
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-1.5 flex-wrap">
                      <p className="text-sm font-medium text-gray-800">
                        {displayLabel(rule.label) || t('Base price')}
                      </p>
                      {rule.is_promotion && (
                        <span className="text-[10px] px-1.5 py-0.5 bg-amber-500 text-white rounded-full font-bold uppercase tracking-wide">
                          {t('🏷️ Promo')}
                        </span>
                      )}
                      {isCheapest && !rule.is_promotion && (
                        <span className="text-[10px] px-1.5 py-0.5 bg-blue-600 text-white rounded-full font-bold uppercase tracking-wide">
                          {t('Best price')}
                        </span>
                      )}
                    </div>
                    <p className="text-xs text-gray-400 mt-0.5">
                      {rule.price_type === 'per_guest' && !isBand
                        ? `${guests} × ${Number(rule.price).toLocaleString(locale())} EUR`
                        : t('Fixed price (whole evening)')}
                    </p>
                  </div>
                  <div className="text-right shrink-0">
                    <p className="text-base font-bold text-gray-900">
                      {rule.total.toLocaleString(locale())}
                    </p>
                    <p className="text-[10px] text-gray-400 uppercase tracking-wide">EUR</p>
                  </div>
                </div>
                {rule.price_type === 'per_guest' && !isBand && rule.total > 0 && (
                  <p className="text-[10px] text-gray-400 mt-1.5">
                    ≈ {Math.round(rule.total / guests).toLocaleString(locale())} {t('EUR / guest')}
                  </p>
                )}
              </div>
            )
          })}
        </div>
      )}

      <p className="text-[10px] text-gray-300 text-center mt-4 leading-relaxed">
        {isBand
          ? t('* The price is an estimate. Contact the band for an exact quote.')
          : t('* Contact the venue owner for an exact quote and booking.')}
      </p>
    </div>
  )
}
