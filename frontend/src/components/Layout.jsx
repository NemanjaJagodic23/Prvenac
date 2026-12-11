import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import Logo from './Logo'
import LanguageSwitcher from './LanguageSwitcher'
import { t } from '../i18n'

export default function Layout({ children }) {
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const [loggingOut, setLoggingOut] = useState(false)

  const handleLogout = async () => {
    setLoggingOut(true)
    await logout()
    navigate('/login')
  }

  return (
    <div className="min-h-screen bg-slate-50">
      <header className="fixed top-0 left-0 right-0 z-50 bg-white border-b border-gray-100 shadow-sm">
        <div className="max-w-3xl mx-auto px-6 h-14 flex items-center justify-between">
          <button onClick={() => navigate('/')} className="hover:opacity-80 transition-opacity">
            <Logo size="md" />
          </button>
          <div className="flex items-center gap-3">
            <span className="hidden sm:block text-xs text-gray-400">{user?.email}</span>
            <LanguageSwitcher />
            <button
              onClick={handleLogout}
              disabled={loggingOut}
              className="px-3 py-1.5 text-xs font-semibold text-red-600 border border-red-200 rounded-lg hover:bg-red-50 disabled:opacity-50 transition-colors"
            >
              {loggingOut ? '...' : t('Odjavi se')}
            </button>
          </div>
        </div>
      </header>
      <main className="pt-14">{children}</main>
    </div>
  )
}
