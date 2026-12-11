import { Link } from 'react-router-dom'
import Logo from './Logo'
import { t } from '../i18n'

export default function Footer() {
  const year = new Date().getFullYear()
  return (
    <footer className="bg-white border-t border-gray-100 mt-auto">
      <div className="max-w-5xl mx-auto px-6 py-8">
        <div className="flex flex-col sm:flex-row items-center justify-between gap-4">
          <div className="flex items-baseline gap-3">
            <Logo size="sm" />
            <span className="text-xs text-gray-400">© {year}</span>
          </div>

          <nav className="flex items-center gap-5 text-xs text-gray-500">
            <Link to="/terms" className="hover:text-gray-900 transition-colors">
              {t('Terms of Service')}
            </Link>
            <Link to="/privacy" className="hover:text-gray-900 transition-colors">
              {t('Privacy Policy')}
            </Link>
            <a href="mailto:info@nadjisalu.rs" className="hover:text-gray-900 transition-colors">
              {t('Contact')}
            </a>
          </nav>
        </div>
      </div>
    </footer>
  )
}
