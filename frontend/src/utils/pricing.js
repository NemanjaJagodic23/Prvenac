import { t, tMaybe, locale } from '../i18n'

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
  return `${Math.round(Number(value)).toLocaleString(locale())} EUR`
}

// Min-max range
export function formatRange(min, max) {
  if (min === max) return formatPrice(min)
  return t('od {min} do {max}', { min: formatPrice(min), max: formatPrice(max) })
}

// Cena na kartici oglasa se više ne računa ovde: backend (App\Support\AdPricing) šalje
// sažetak `price` uz svaki oglas, istom funkcijom kojom filtrira po ceni.

// Formatira [1,2,3,4] → "pon–čet", [5,6,0] → "pet–ned"
export function formatDays(days) {
  if (!Array.isArray(days) || days.length === 0 || days.length === 7) return null

  // Sortiraj prema poziciji u sedmici (Pon prvi, Ned poslednji)
  const sorted = [...days].map(Number).sort((a, b) => POS_IN_WEEK[a] - POS_IN_WEEK[b])
  const day = d => t(DAY_SHORT[d])
  if (sorted.length === 1) return day(sorted[0])

  // Da li su uzastopni u sedmičnom redosledu?
  let consecutive = true
  for (let i = 1; i < sorted.length; i++) {
    if (POS_IN_WEEK[sorted[i]] !== POS_IN_WEEK[sorted[i - 1]] + 1) {
      consecutive = false
      break
    }
  }
  if (consecutive) {
    return `${day(sorted[0])}–${day(sorted[sorted.length - 1])}`
  }
  return sorted.map(day).join(', ')
}

// Kanonski (srpski) zapis dana za labelu sekcije koja se čuva u bazi — ne zavisi od jezika sajta
export function formatDaysCanonical(days) {
  if (!Array.isArray(days) || days.length === 0 || days.length === 7) return null
  const sorted = [...days].map(Number).sort((a, b) => POS_IN_WEEK[a] - POS_IN_WEEK[b])
  if (sorted.length === 1) return DAY_SHORT[sorted[0]]
  const consecutive = sorted.every((d, i) => i === 0 || POS_IN_WEEK[d] === POS_IN_WEEK[sorted[i - 1]] + 1)
  if (consecutive) return `${DAY_SHORT[sorted[0]]}–${DAY_SHORT[sorted[sorted.length - 1]]}`
  return sorted.map(d => DAY_SHORT[d]).join(', ')
}

// Prikaz labele sekcije cena. U bazi su automatske labele na srpskom ("Radni dani (pon–čet)",
// "Subota", "pet–ned", "Ostali dani (sub, ned)") — prevode se pri prikazu; labela koju je
// vlasnik sam upisao prikazuje se kako je upisana.
const DAY_TOKEN = new Set(DAY_SHORT)
function translateDayList(text) {
  const parts = text.split(/(–|, )/)
  const ok = parts.every((x, i) => i % 2 === 1 || DAY_TOKEN.has(x))
  return ok ? parts.map((x, i) => (i % 2 === 1 ? x : t(x))).join('') : null
}
export function displayLabel(label) {
  if (!label) return label
  const direct = tMaybe(label)
  if (direct !== label) return direct
  const days = translateDayList(label)
  if (days) return days
  const other = label.match(/^Ostali dani \((.+)\)$/)
  if (other) {
    const inner = translateDayList(other[1]) ?? other[1].split(', ').map(d => tMaybe(d)).join(', ')
    return t('Ostali dani ({days})', { days: inner })
  }
  return label
}
