import { t, tc, tMaybe, locale } from '../i18n'

// 'YYYY-MM-DD' → Date in the local zone (new Date('YYYY-MM-DD') would be UTC and could shift the day)
export function parseLocalDate(dateStr) {
  return new Date(String(dateStr).slice(0, 10) + 'T00:00:00')
}

// A rule is "special" if it is limited to days of the week or to a date period
function isDateSpecific(rule) {
  const hasDays = Array.isArray(rule.days_of_week)
    ? rule.days_of_week.length > 0
    : rule.day_of_week !== null && rule.day_of_week !== undefined && rule.day_of_week !== ''
  return hasDays || !!rule.date_from || !!rule.date_to
}

// Rules that apply on the given date. If a special (e.g. Saturday) rule exists for that date,
// the general rules ("Standardno") are dropped — only the special price applies.
// Promotions are always kept. Without a date, returns all rules.
export function rulesForDate(rules, dateStr) {
  if (!dateStr) return rules
  const applicable = rules.filter(r => ruleAppliesToDate(r, dateStr))
  const hasSpecific = applicable.some(r => !r.is_promotion && isDateSpecific(r))
  if (!hasSpecific) return applicable
  return applicable.filter(r => r.is_promotion || isDateSpecific(r))
}

// Does the pricing rule apply on the selected date (YYYY-MM-DD)?
// Without a date — returns true (the rule "always applies" from the date filter's point of view).
export function ruleAppliesToDate(rule, dateStr) {
  if (!dateStr) return true

  const dayOfWeek = parseLocalDate(dateStr).getDay()

  // New format: an array of days (e.g. [1,2,3,4] for weekdays)
  if (Array.isArray(rule.days_of_week) && rule.days_of_week.length > 0) {
    if (!rule.days_of_week.map(Number).includes(dayOfWeek)) return false
  }
  // Old format: a single number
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

const DAY_SHORT = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']

// Position of the day in the week (Mon=0, ..., Sun=6) — used for sorting with Sunday last
const POS_IN_WEEK = { 1: 0, 2: 1, 3: 2, 4: 3, 5: 4, 6: 5, 0: 6 }

// Formats a number as EUR
export function formatPrice(value) {
  return `${Math.round(Number(value)).toLocaleString(locale())} EUR`
}

// Min-max range
export function formatRange(min, max) {
  if (min === max) return formatPrice(min)
  return t('from {min} to {max}', { min: formatPrice(min), max: formatPrice(max) })
}

// The price on the ad card is no longer computed here: the backend (App\Support\AdPricing) sends
// a `price` summary with each ad, using the same function it filters by price with.

// Formats [1,2,3,4] → "Mon–Thu", [5,6,0] → "Fri–Sun" (in the site language)
export function formatDays(days) {
  if (!Array.isArray(days) || days.length === 0 || days.length === 7) return null

  // Sort by position in the week (Mon first, Sun last)
  const sorted = [...days].map(Number).sort((a, b) => POS_IN_WEEK[a] - POS_IN_WEEK[b])
  const day = d => tc('lowercase', DAY_SHORT[d])
  if (sorted.length === 1) return day(sorted[0])

  // Are they consecutive in weekly order?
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

// Canonical (English) form of the days for a section label stored in the database — independent of the site language
export function formatDaysCanonical(days) {
  if (!Array.isArray(days) || days.length === 0 || days.length === 7) return null
  const sorted = [...days].map(Number).sort((a, b) => POS_IN_WEEK[a] - POS_IN_WEEK[b])
  if (sorted.length === 1) return DAY_SHORT[sorted[0]]
  const consecutive = sorted.every((d, i) => i === 0 || POS_IN_WEEK[d] === POS_IN_WEEK[sorted[i - 1]] + 1)
  if (consecutive) return `${DAY_SHORT[sorted[0]]}–${DAY_SHORT[sorted[sorted.length - 1]]}`
  return sorted.map(d => DAY_SHORT[d]).join(', ')
}

// Display of a price section label. Automatic labels are stored in English in the database ("Weekdays (Mon–Thu)",
// "Saturday", "Fri–Sun", "Other days (Sat, Sun)") — they are translated on display; a label the
// owner wrote themselves is shown as written.
const DAY_TOKEN = new Set(DAY_SHORT)
function translateDayList(text) {
  const parts = text.split(/(–|, )/)
  const ok = parts.every((x, i) => i % 2 === 1 || DAY_TOKEN.has(x))
  return ok ? parts.map((x, i) => (i % 2 === 1 ? x : tc('lowercase', x))).join('') : null
}
export function displayLabel(label) {
  if (!label) return label
  const direct = tMaybe(label)
  if (direct !== label) return direct
  const days = translateDayList(label)
  if (days) return days
  const other = label.match(/^Other days \((.+)\)$/)
  if (other) {
    const inner = translateDayList(other[1]) ?? other[1].split(', ').map(d => tMaybe(d)).join(', ')
    return t('Other days ({days})', { days: inner })
  }
  return label
}
