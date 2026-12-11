// Return path after login — only internal paths are allowed ("/something"),
// never "//domain", "/\domain", "http://..." and the like.
export function safeRedirect(from, fallback = '/dashboard') {
  if (typeof from !== 'string') return fallback
  if (!from.startsWith('/') || from.startsWith('//') || from.startsWith('/\\')) return fallback
  if (/^\/(login|register|forgot-password|reset-password)(\/|\?|#|$)/.test(from)) return fallback
  return from
}
