import { useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import AuthLayout from '../components/AuthLayout'
import Alert from '../components/Alert'
import { t } from '../i18n'

export default function VerifyEmail() {
  const location = useLocation()
  const [email, setEmail] = useState(location.state?.email || '')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)
  const { resendVerification } = useAuth()

  const handleResend = async (e) => {
    e.preventDefault()
    setLoading(true)
    setMessage('')
    setError('')
    try {
      const data = await resendVerification(email)
      setMessage(data.message)
    } catch (err) {
      setError(err.response?.data?.message || t('Greška pri slanju emaila.'))
    } finally {
      setLoading(false)
    }
  }

  return (
    <AuthLayout footer={<Link to="/login" className="text-blue-600 hover:underline font-medium">{t('Nazad na prijavu')}</Link>}>
      <div className="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center mb-5">
        <svg className="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
            d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
        </svg>
      </div>

      <h1 className="text-2xl font-bold text-gray-900 mb-2">{t('Potvrdite email adresu')}</h1>
      <p className="text-sm text-gray-500 mb-6">
        {t('Poslali smo vam link za potvrdu. Proverite inbox i folder za neželjenu poštu.')}
      </p>

      <div className="space-y-3 mb-4">
        <Alert type="success">{message}</Alert>
        <Alert type="error">{error}</Alert>
      </div>

      <form onSubmit={handleResend} className="space-y-4">
        <div>
          <label className="block text-sm font-medium text-gray-700 mb-1">{t('Vaša email adresa')}</label>
          <input
            type="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            required
            className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>
        <button
          type="submit"
          disabled={loading}
          className="w-full py-2.5 bg-blue-600 text-white rounded-lg text-sm font-medium hover:bg-blue-700 disabled:opacity-50 transition-colors"
        >
          {loading ? t('Slanje...') : t('Pošalji link ponovo')}
        </button>
      </form>
    </AuthLayout>
  )
}
