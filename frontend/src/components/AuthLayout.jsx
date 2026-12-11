import Logo from './Logo'
import LanguageSwitcher from './LanguageSwitcher'
import { t } from '../i18n'

export default function AuthLayout({ children, footer }) {
  return (
    <div className="min-h-screen bg-slate-50 flex flex-col items-center justify-center p-4">
      <LanguageSwitcher className="fixed top-4 right-4" />
      <div className="mb-6 text-center">
        <a href="/" className="inline-flex hover:opacity-80 transition-opacity">
          <Logo size="lg" />
        </a>
      </div>
      <div className="w-full max-w-md">
        <div className="bg-white rounded-2xl shadow-sm border border-gray-100 p-8">
          {children}
        </div>
        {footer && (
          <p className="text-center text-sm text-gray-400 mt-5">{footer}</p>
        )}
        <div className="text-center text-xs text-gray-400 mt-6 space-x-3">
          <a href="/uslovi-koriscenja" className="hover:text-gray-700 transition-colors">{t('Uslovi korišćenja')}</a>
          <span>·</span>
          <a href="/politika-privatnosti" className="hover:text-gray-700 transition-colors">{t('Politika privatnosti')}</a>
        </div>
      </div>
    </div>
  )
}
