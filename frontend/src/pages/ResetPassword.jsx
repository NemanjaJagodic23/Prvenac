import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import api from '../api/axios'
import AuthLayout from '../components/AuthLayout'
import FormField from '../components/FormField'
import Alert from '../components/Alert'
import { t } from '../i18n'

const inputClass = (hasError) =>
  `w-full px-3 py-2.5 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors ${
    hasError ? 'border-red-300 bg-red-50' : 'border-gray-200 focus:border-blue-400'
  }`

export default function ResetPassword() {
  const [searchParams] = useSearchParams()
  const token = searchParams.get('token') || ''
  const email = searchParams.get('email') || ''
  const [form, setForm] = useState({ password: '', password_confirmation: '' })
  const [errors, setErrors] = useState({})
  const [loading, setLoading] = useState(false)
  const navigate = useNavigate()

  const handleChange = (e) => {
    const { name, value } = e.target
    setForm((f) => ({ ...f, [name]: value }))
    setErrors((er) => ({ ...er, [name]: null, general: null }))
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    if (form.password !== form.password_confirmation) {
      setErrors({ password_confirmation: [t('Potvrda lozinke se ne poklapa.')] })
      return
    }
    setLoading(true)
    setErrors({})
    try {
      await api.post('/api/reset-password', { token, email, ...form })
      navigate('/login?reset=1')
    } catch (err) {
      const data = err.response?.data
      if (err.response?.status === 422 && data?.errors) {
        setErrors(data.errors)
      } else {
        setErrors({ general: data?.message || t('Greška pri promeni lozinke.') })
      }
    } finally {
      setLoading(false)
    }
  }

  if (!token || !email) {
    return (
      <AuthLayout>
        <h1 className="text-2xl font-bold text-gray-900 mb-4">{t('Neispravan link')}</h1>
        <Alert type="error">{t('Link za resetovanje lozinke nije ispravan ili je nepotpun.')}</Alert>
        <Link to="/forgot-password" className="inline-block mt-4 text-sm text-blue-600 hover:underline font-medium">
          {t('Zatražite novi link')}
        </Link>
      </AuthLayout>
    )
  }

  return (
    <AuthLayout>
      <h1 className="text-2xl font-bold text-gray-900 mb-1">{t('Nova lozinka')}</h1>
      <p className="text-sm text-gray-400 mb-6">{t('Postavite novu lozinku za nalog')} {email}.</p>

      <div className="mb-4">
        <Alert type="error">
          {errors.general || errors.email?.[0]}
          {errors.general && (
            <Link to="/forgot-password" className="block mt-1 underline font-medium">
              {t('Zatražite novi link')}
            </Link>
          )}
        </Alert>
      </div>

      <form onSubmit={handleSubmit} className="space-y-4">
        <FormField label={t('Nova lozinka')} hint={t('Minimalno 8 karaktera.')} error={errors.password}>
          <input
            type="password"
            name="password"
            value={form.password}
            onChange={handleChange}
            autoComplete="new-password"
            required
            minLength={8}
            className={inputClass(errors.password)}
          />
        </FormField>

        <FormField label={t('Potvrda lozinke')} error={errors.password_confirmation}>
          <input
            type="password"
            name="password_confirmation"
            value={form.password_confirmation}
            onChange={handleChange}
            autoComplete="new-password"
            required
            minLength={8}
            className={inputClass(errors.password_confirmation)}
          />
        </FormField>

        <button
          type="submit"
          disabled={loading}
          className="w-full py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 disabled:opacity-50 transition-colors mt-2"
        >
          {loading ? t('Čuvanje...') : t('Sačuvaj novu lozinku')}
        </button>
      </form>
    </AuthLayout>
  )
}
