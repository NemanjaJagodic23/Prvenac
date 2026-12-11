import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import AuthLayout from '../components/AuthLayout'
import FormField from '../components/FormField'
import Alert from '../components/Alert'
import { t } from '../i18n'

const inputClass = (hasError) =>
  `w-full px-3 py-2.5 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors ${
    hasError ? 'border-red-300 bg-red-50' : 'border-gray-200 focus:border-blue-400'
  }`

export default function Register() {
  const [form, setForm] = useState({ name: '', email: '', password: '', password_confirmation: '', terms: false })
  const [errors, setErrors] = useState({})
  const [loading, setLoading] = useState(false)
  const { register } = useAuth()
  const navigate = useNavigate()

  const handleChange = (e) => {
    const { name, value, type, checked } = e.target
    setForm((f) => ({ ...f, [name]: type === 'checkbox' ? checked : value }))
    setErrors((e) => ({ ...e, [name]: null, general: null }))
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    if (form.password !== form.password_confirmation) {
      setErrors({ password_confirmation: [t('Potvrda lozinke se ne poklapa.')] })
      return
    }
    if (!form.terms) {
      setErrors({ terms: [t('Morate prihvatiti Uslove korišćenja i Politiku privatnosti.')] })
      return
    }
    setLoading(true)
    setErrors({})
    try {
      await register(form.name, form.email, form.password, form.password_confirmation, form.terms)
      navigate('/verify-email', { state: { email: form.email } })
    } catch (err) {
      const data = err.response?.data
      if (err.response?.status === 422) {
        setErrors(data.errors || {})
      } else {
        setErrors({ general: data?.message || t('Greška pri registraciji.') })
      }
    } finally {
      setLoading(false)
    }
  }

  return (
    <AuthLayout
      footer={
        <>
          {t('Već imate nalog?')}{' '}
          <Link to="/login" className="text-blue-600 hover:underline font-medium">
            {t('Prijavite se')}
          </Link>
        </>
      }
    >
      <h1 className="text-2xl font-bold text-gray-900 mb-1">{t('Kreirajte nalog')}</h1>
      <p className="text-sm text-gray-400 mb-6">{t('Besplatna registracija, bez obaveza.')}</p>

      <div className="mb-4">
        <Alert type="error">{errors.general}</Alert>
      </div>

      <form onSubmit={handleSubmit} className="space-y-4">
        <FormField label={t('Ime i prezime')} error={errors.name}>
          <input
            type="text"
            name="name"
            value={form.name}
            onChange={handleChange}
            autoComplete="name"
            required
            className={inputClass(errors.name)}
          />
        </FormField>

        <FormField label={t('Email adresa')} error={errors.email}>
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

        <FormField label={t('Lozinka')} hint={t('Minimalno 8 karaktera.')} error={errors.password}>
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

        <FormField error={errors.terms}>
          <label className="flex items-start gap-2.5 text-sm text-gray-600 cursor-pointer">
            <input
              type="checkbox"
              name="terms"
              checked={form.terms}
              onChange={handleChange}
              required
              className="mt-0.5 h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
            />
            <span>
              {t('Prihvatam')}{' '}
              <Link to="/uslovi-koriscenja" target="_blank" className="text-blue-600 hover:underline">{t('Uslove korišćenja')}</Link>
              {' '}i{' '}
              <Link to="/politika-privatnosti" target="_blank" className="text-blue-600 hover:underline">{t('Politiku privatnosti')}</Link>
            </span>
          </label>
        </FormField>

        <button
          type="submit"
          disabled={loading}
          className="w-full py-2.5 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 disabled:opacity-50 transition-colors mt-2"
        >
          {loading ? t('Registracija u toku...') : t('Registruj se')}
        </button>
      </form>
    </AuthLayout>
  )
}
