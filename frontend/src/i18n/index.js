// Site translation (Serbian / English). The code is written in English and the translation key is the English text itself;
// Serbian (the default site language) comes from sr.js:
//   t('Save')                                → "Sačuvaj" | "Save"
//   t('Hello, {name}!', { name })            → replaces {name}
//   tc('accusative', 'Terms of Service')     → same English text, a different Serbian form (key "accusative|Terms of Service")
//   tn(n, '{n} listing|{n} listings')        → English 'one|other', Serbian plural (1 / 2–4 / other) in sr.js
// Text without a translation is shown in English (with a console warning in dev mode).
import { useSyncExternalStore } from 'react'
import sr from './sr'
import { pluralSr } from '../utils/plural'

export const LANGUAGES = [
  { code: 'sr', label: 'SR', name: 'Srpski' },
  { code: 'en', label: 'EN', name: 'English' },
]
const CODES = LANGUAGES.map(l => l.code)
const STORAGE_KEY = 'lang'

function storedLang() {
  try {
    const v = localStorage.getItem(STORAGE_KEY)
    if (CODES.includes(v)) return v
  } catch { /* private browsing mode */ }
  return 'sr'
}

let lang = storedLang()
const listeners = new Set()

function applyToDocument() {
  if (typeof document !== 'undefined') document.documentElement.lang = lang === 'sr' ? 'sr-Latn' : 'en'
}
applyToDocument()

export function getLang() {
  return lang
}

export function setLang(next) {
  if (!CODES.includes(next) || next === lang) return
  lang = next
  try { localStorage.setItem(STORAGE_KEY, next) } catch { /* ignore */ }
  applyToDocument()
  listeners.forEach(l => l())
}

function subscribe(listener) {
  listeners.add(listener)
  return () => listeners.delete(listener)
}

// The component that calls it re-renders when the language changes (App calls it, so everything below re-renders)
export function useLang() {
  return useSyncExternalStore(subscribe, getLang)
}

// Locale for dates and numbers (Intl / toLocaleString)
export function locale() {
  return lang === 'en' ? 'en-GB' : 'sr-Latn-RS'
}

const warned = new Set()
function lookup(key, fallback = key) {
  if (lang === 'en') return fallback
  const translated = sr[key]
  if (translated !== undefined) return translated
  if (import.meta.env.DEV && !warned.has(key)) {
    warned.add(key)
    console.warn('[i18n] missing translation:', JSON.stringify(key))
  }
  return fallback
}

function interpolate(text, vars) {
  if (!vars) return text
  return text.replace(/\{(\w+)\}/g, (m, k) => (vars[k] !== undefined && vars[k] !== null ? String(vars[k]) : m))
}

export function t(text, vars) {
  if (typeof text !== 'string') return text
  return interpolate(lookup(text), vars)
}

// Translation with a context, for English text that needs a different Serbian form in some places
export function tc(context, text, vars) {
  if (typeof text !== 'string') return text
  return interpolate(lookup(`${context}|${text}`, text), vars)
}

// Translate only if a translation exists (no warning) — for text that may also be user-written (e.g. a section label)
export function tMaybe(text) {
  if (lang === 'en' || typeof text !== 'string') return text
  return sr[text] ?? text
}

// Plurals: the key is the English forms "singular|plural", the Serbian translation is "singular|2–4|other"
export function tn(n, forms, vars) {
  const list = lookup(forms).split('|')
  let form
  if (lang === 'sr') form = pluralSr(n, [list[0], list[1] ?? list[0], list[2] ?? list[1] ?? list[0]])
  else form = Math.abs(n) === 1 ? list[0] : (list[1] ?? list[0])
  return interpolate(form, { n, ...vars })
}
