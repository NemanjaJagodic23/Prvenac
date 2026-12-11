// Prevod sajta (srpski / engleski). Ključ prevoda je sam srpski tekst:
//   t('Sačuvaj')                         → "Sačuvaj" | "Save"
//   t('Zdravo, {name}!', { name })       → zamena {name}
//   tn(n, '{n} oglas|{n} oglasa|{n} oglasa')  → srpska množina (1 / 2–4 / ostalo), engleski 'one|other' u en.js
// Bez prevoda za neki tekst prikazuje se srpski original (i upozorenje u konzoli u dev režimu).
import { useSyncExternalStore } from 'react'
import en from './en'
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
  } catch { /* privatni režim pregledača */ }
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
  try { localStorage.setItem(STORAGE_KEY, next) } catch { /* ignoriši */ }
  applyToDocument()
  listeners.forEach(l => l())
}

function subscribe(listener) {
  listeners.add(listener)
  return () => listeners.delete(listener)
}

// Komponenta koja ga pozove ponovo se iscrtava pri promeni jezika (App ga poziva, pa se iscrtava sve ispod)
export function useLang() {
  return useSyncExternalStore(subscribe, getLang)
}

// Locale za datume i brojeve (Intl / toLocaleString)
export function locale() {
  return lang === 'en' ? 'en-GB' : 'sr-Latn-RS'
}

const warned = new Set()
function lookup(text) {
  if (lang === 'sr') return text
  const translated = en[text]
  if (translated !== undefined) return translated
  if (import.meta.env.DEV && !warned.has(text)) {
    warned.add(text)
    console.warn('[i18n] nema prevoda:', JSON.stringify(text))
  }
  return text
}

function interpolate(text, vars) {
  if (!vars) return text
  return text.replace(/\{(\w+)\}/g, (m, k) => (vars[k] !== undefined && vars[k] !== null ? String(vars[k]) : m))
}

export function t(text, vars) {
  if (typeof text !== 'string') return text
  return interpolate(lookup(text), vars)
}

// Prevod samo ako postoji (bez upozorenja) — za tekst koji može biti i korisnički (npr. labela sekcije)
export function tMaybe(text) {
  if (lang === 'sr' || typeof text !== 'string') return text
  return en[text] ?? text
}

// Množina: ključ su srpski oblici "jednina|2–4|ostalo", prevod engleski "jednina|množina"
export function tn(n, forms, vars) {
  const list = lookup(forms).split('|')
  let form
  if (lang === 'sr') form = pluralSr(n, [list[0], list[1] ?? list[0], list[2] ?? list[1] ?? list[0]])
  else form = Math.abs(n) === 1 ? list[0] : (list[1] ?? list[0])
  return interpolate(form, { n, ...vars })
}
