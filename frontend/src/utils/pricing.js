// 'YYYY-MM-DD' → Date u lokalnoj zoni (new Date('YYYY-MM-DD') bi bio UTC i mogao bi da pomeri dan)
export function parseLocalDate(dateStr) {
  return new Date(String(dateStr).slice(0, 10) + 'T00:00:00')
}

// Pravilo je "posebno" ako je ograničeno na dane u nedelji ili na period datuma
function isDateSpecific(rule) {
  const hasDays = Array.isArray(rule.days_of_week)
    ? rule.days_of_week.length > 0
    : rule.day_of_week !== null && rule.day_of_week !== undefined && rule.day_of_week !== ''
  return hasDays || !!rule.date_from || !!rule.date_to
}

// Pravila koja važe za dati datum. Ako za taj datum postoji posebno (npr. subotnje)
// pravilo, opšta pravila ("Standardno") se izbacuju — važi samo posebna cena.
// Promocije se uvek zadržavaju. Bez datuma vraća sva pravila.
export function rulesForDate(rules, dateStr) {
  if (!dateStr) return rules
  const applicable = rules.filter(r => ruleAppliesToDate(r, dateStr))
  const hasSpecific = applicable.some(r => !r.is_promotion && isDateSpecific(r))
  if (!hasSpecific) return applicable
  return applicable.filter(r => r.is_promotion || isDateSpecific(r))
}

// Da li pravilo cene važi za odabrani datum (YYYY-MM-DD)?
// Bez datuma — vraća true (pravilo "uvek važi" iz aspekta datumskog filtera).
export function ruleAppliesToDate(rule, dateStr) {
  if (!dateStr) return true

  const dayOfWeek = parseLocalDate(dateStr).getDay()

  // Novi format: niz dana (npr. [1,2,3,4] za radne dane)
  if (Array.isArray(rule.days_of_week) && rule.days_of_week.length > 0) {
    if (!rule.days_of_week.map(Number).includes(dayOfWeek)) return false
  }
  // Stari format: jedan broj
  else if (rule.day_of_week !== null && rule.day_of_week !== undefined && rule.day_of_week !== '') {
    if (parseInt(rule.day_of_week) !== dayOfWeek) return false
  }

  if (rule.date_from) {
    const from = String(rule.date_from).slice(0, 10)
    if (dateStr < from) return false
  }
  if (rule.date_to) {
    const to = String(rule.date_to).slice(0, 10)
    if (dateStr > to) return false
  }

  return true
}

const DAY_SHORT = ['ned', 'pon', 'uto', 'sre', 'čet', 'pet', 'sub']

// Pozicija dana u sedmici (Pon=0, ..., Ned=6) — koristi se za sortiranje sa nedeljom na kraju
const POS_IN_WEEK = { 1: 0, 2: 1, 3: 2, 4: 3, 5: 4, 6: 5, 0: 6 }

// Formatira broj kao EUR
export function formatPrice(value) {
  return `${Math.round(Number(value)).toLocaleString('sr-Latn-RS')} EUR`
}

// Min-max range
export function formatRange(min, max) {
  if (min === max) return formatPrice(min)
  return `od ${formatPrice(min)} do ${formatPrice(max)}`
}

// Računa opseg cene za oglas. Per-guest cene imaju prioritet:
//   - Ako postoji bilo koje per_guest pravilo, koristi samo njega (flat se ignoriše)
//   - Ako nema per_guest, koristi flat
//
// Vraća: { mode: 'per_guest'|'flat', perGuest: {min,max}|null, total: {min,max}|null, hasGuests }
export function computeAdPriceRange(rules, { date, guests } = {}) {
  if (!rules || rules.length === 0) return null

  let applicable = rules
  if (guests) {
    const g = parseInt(guests)
    applicable = applicable.filter(r => {
      const min = r.guest_min != null ? Number(r.guest_min) : 0
      const max = r.guest_max != null ? Number(r.guest_max) : Number.MAX_SAFE_INTEGER
      return g >= min && g <= max
    })
  }
  if (date) applicable = rulesForDate(applicable, date)

  if (applicable.length === 0) return null

  const perGuestRules = applicable.filter(r => r.price_type === 'per_guest')
  const useRules = perGuestRules.length > 0 ? perGuestRules : applicable
  const mode = perGuestRules.length > 0 ? 'per_guest' : 'flat'

  const values = useRules.map(r => Number(r.price))
  const min = Math.min(...values)
  const max = Math.max(...values)

  if (mode === 'per_guest') {
    return {
      mode,
      perGuest: { min, max },
      total: guests ? { min: min * parseInt(guests), max: max * parseInt(guests) } : null,
      hasGuests: !!guests,
    }
  }
  return {
    mode,
    perGuest: null,
    total: { min, max },
    hasGuests: !!guests,
  }
}

// Formatira [1,2,3,4] → "pon–čet", [5,6,0] → "pet–ned"
export function formatDays(days) {
  if (!Array.isArray(days) || days.length === 0 || days.length === 7) return null

  // Sortiraj prema poziciji u sedmici (Pon prvi, Ned poslednji)
  const sorted = [...days].map(Number).sort((a, b) => POS_IN_WEEK[a] - POS_IN_WEEK[b])
  if (sorted.length === 1) return DAY_SHORT[sorted[0]]

  // Da li su uzastopni u sedmičnom redosledu?
  let consecutive = true
  for (let i = 1; i < sorted.length; i++) {
    if (POS_IN_WEEK[sorted[i]] !== POS_IN_WEEK[sorted[i - 1]] + 1) {
      consecutive = false
      break
    }
  }
  if (consecutive) {
    return `${DAY_SHORT[sorted[0]]}–${DAY_SHORT[sorted[sorted.length - 1]]}`
  }
  return sorted.map(d => DAY_SHORT[d]).join(', ')
}
