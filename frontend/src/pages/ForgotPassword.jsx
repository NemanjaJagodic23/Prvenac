import { useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/axios'
import AuthLayout from '../components/AuthLayout'
import FormField from '../components/FormField'
import Alert from '../components/Alert'
import { t, tc } from '../i18n'

export default function ForgotPassword() {
  const [email, setEmail] = useState('')
  const [errors, setErrors] = useState({})
  const [sent, setSent] = useState(null)
  const [loading, setLoading] = useState(false)

  const handleSubmit = async (e) => {
    e.preventDefault()
    setLoading(true)
    setErrors({})
    try {
      const { data } = await api.post('/api/forgot-password', { email })
      setSent(data.message)
    } catch (err) {
      const data = err.response?.data
      if (err.response?.status === 422) {
        setErrors(data.errors || {})
      } else {
        setErrors({ general: data?.message || t('Failed to send the link.') })
      }
    } finally {
      setLoading(false)
    }
  }

  return (
    <AuthLayout
      footer={
        <>
          {t('Remembered your password?')}{' '}
          <Link to="/login" className="text-blue-600 hover:underline font-medium">
            {tc('link', 'Log in')}
          </Link>
        </>
      }
    >
      <h1 className="text-2xl font-bold text-gray-900 mb-1">{t('Forgotten password')}</h1>
      <p className="text-sm text-gray-400 mb-6">
        {t("Enter your account's email address and we'll send you a link to set a new password.")}
      </p>

      {sent ? (
        <Alert type="success">{sent}</Alert>
      ) : (
        <>
          <div className="mb-4">
            <Alert type="error">{errors.general}</Alert>
          </div>

          <form onSubmit={handleSubmit} className="space-y-4">
            <FormField label={t('Email address')} error={errors.email}>
              <input
                type="email"
                name="email"
                value={email}
                onChange={(e) => { setEmail(e.target.value); setErrors({}) }}
                autoComplete="email"
                required
                className={`w-full px-3 py-2.5 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors ${
                  errors.email ? 'border-red-300 bg-red-50' : 'border-gray-200 focus:border-blue-400'
                }`}
              />
            </FormField>

            <button
              type="submit"
              disabled={loading}
              className="w-full py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 disabled:opacity-50 transition-colors mt-2"
            >
              {loading ? t('Sending...') : t('Send link')}
            </button>
          </form>
        </>
      )}
    </AuthLayout>
  )
}
