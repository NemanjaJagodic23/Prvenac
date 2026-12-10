// Putanja za povratak posle prijave — dozvoljene su samo interne putanje ("/nesto"),
// nikad "//domen", "/\domen", "http://..." i slično.
export function safeRedirect(from, fallback = '/dashboard') {
  if (typeof from !== 'string') return fallback
  if (!from.startsWith('/') || from.startsWith('//') || from.startsWith('/\\')) return fallback
  if (/^\/(login|register|forgot-password|reset-password)(\/|\?|#|$)/.test(from)) return fallback
  return from
}
