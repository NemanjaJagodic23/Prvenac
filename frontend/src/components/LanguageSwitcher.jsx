import { LANGUAGES, setLang, useLang } from '../i18n'

// Prekidač jezika (SR / EN) za zaglavlja. tone: 'light' (svetlo zaglavlje) ili 'dark' (admin, tamno).
export default function LanguageSwitcher({ tone = 'light', className = '' }) {
  const lang = useLang()
  const dark = tone === 'dark'

  return (
    <div
      role="group"
      aria-label="Jezik / Language"
      className={`inline-flex items-center rounded-lg border p-0.5 text-[11px] font-semibold ${
        dark ? 'border-gray-600' : 'border-gray-200'
      } ${className}`}
    >
      {LANGUAGES.map(l => {
        const active = l.code === lang
        return (
          <button
            key={l.code}
            type="button"
            lang={l.code === 'sr' ? 'sr-Latn' : 'en'}
            title={l.name}
            aria-pressed={active}
            onClick={() => setLang(l.code)}
            className={`px-2 py-1 rounded-md transition-colors ${
              active
                ? dark ? 'bg-white text-gray-900' : 'bg-blue-600 text-white'
                : dark ? 'text-gray-300 hover:text-white' : 'text-gray-500 hover:text-gray-900'
            }`}
          >
            {l.label}
          </button>
        )
      })}
    </div>
  )
}
