import { Link } from 'react-router-dom'
import Footer from '../components/Footer'
import Logo from '../components/Logo'
import LanguageSwitcher from '../components/LanguageSwitcher'
import { t } from '../i18n'

export default function NotFound() {
  return (
    <div className="min-h-screen bg-slate-50 flex flex-col">
      <header className="bg-white border-b border-gray-100 shadow-sm">
        <div className="max-w-3xl mx-auto px-6 h-14 flex items-center justify-between">
          <Link to="/" className="hover:opacity-80 transition-opacity">
            <Logo size="md" />
          </Link>
          <LanguageSwitcher />
        </div>
      </header>

      <div className="flex-1 flex items-center justify-center px-6 py-16">
        <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-8 max-w-md w-full text-center">
          <p className="text-5xl font-bold text-gray-200 mb-3">404</p>
          <h1 className="text-lg font-semibold text-gray-900 mb-2">{t('Page not found')}</h1>
          <p className="text-sm text-gray-500 mb-6">{t('Check the address or go back to the home page.')}</p>
          <Link
            to="/"
            className="inline-block px-5 py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 transition-colors"
          >
            {t('Back to the home page')}
          </Link>
        </div>
      </div>

      <Footer />
    </div>
  )
}
