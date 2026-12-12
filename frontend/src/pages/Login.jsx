import { useState } from 'react'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { safeRedirect } from '../utils/redirect'
import { useAuth } from '../context/AuthContext'
import AuthLayout from '../components/AuthLayout'
import FormField from '../components/FormField'
import Alert from '../components/Alert'
import { t, tc } from '../i18n'

const inputClass = (hasError) =>
  `w-full px-3 py-2.5 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors ${
    hasError ? 'border-red-300 bg-red-50' : 'border-gray-200 focus:border-blue-400'
  }`

export default function Login() {
  const [form, setForm] = useState({ email: '', password: '' })
  const [errors, setErrors] = useState({})
  const [loading, setLoading] = useState(false)
  const { login } = useAuth()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const location = useLocation()

  const handleChange = (e) => {
    const { name, value } = e.target
    setForm((f) => ({ ...f, [name]: value }))
    setErrors((e) => ({ ...e, [name]: null, general: null }))
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setLoading(true)
    setErrors({})
    try {
      await login(form.email, form.password)
      navigate(safeRedirect(location.state?.from), { replace: true })
    } catch (err) {
      const data = err.response?.data
      if (err.response?.status === 422) {
        setErrors(data.errors || {})
      } else {
        setErrors({ general: data?.message || t('Login failed.') })
      }
    } finally {
      setLoading(false)
    }
  }

  return (
    <AuthLayout
      footer={
        <>
          {t("Don't have an account?")}{' '}
          <Link to="/register" className="text-blue-600 hover:underline font-medium">
            {tc('link', 'Sign up')}
          </Link>
        </>
      }
    >
      <h1 className="text-2xl font-bold text-gray-900 mb-1">{t('Welcome')}</h1>
      <p className="text-sm text-gray-400 mb-6">{t('Log in to your account.')}</p>

      {searchParams.get('verified') === '1' && (
        <Alert type="success" children={t('Your email address has been verified. You can log in now.')} />
      )}
      {searchParams.get('reset') === '1' && (
        <Alert type="success" children={t('Your password has been changed. Log in with your new password.')} />
      )}

      <div className="mt-4 mb-2">
        <Alert type="error">{errors.general}</Alert>
      </div>

      <form onSubmit={handleSubmit} className="space-y-4">
        <FormField label={t('Email address')} error={errors.email}>
          <input
            type="email"
            name="email"
            value={form.email}
            onChange={handleChange}
            autoComplete="email"
            required
            className={inputClass(errors.email)}
          />
        </FormField>

        <FormField label={t('Password')} error={errors.password}>
          <input
            type="password"
            name="password"
            value={form.password}
            onChange={handleChange}
            autoComplete="current-password"
            required
            className={inputClass(errors.password)}
          />
          <div className="mt-1.5 text-right">
            <Link to="/forgot-password" className="text-xs text-blue-600 hover:underline">
              {t('Forgot your password?')}
            </Link>
          </div>
        </FormField>

        <button
          type="submit"
          disabled={loading}
          className="w-full py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 disabled:opacity-50 transition-colors mt-2"
        >
          {loading ? t('Logging in...') : t('Log in')}
        </button>
      </form>
    </AuthLayout>
  )
}
