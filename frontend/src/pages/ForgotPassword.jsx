import { useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/axios'
import AuthLayout from '../components/AuthLayout'
import FormField from '../components/FormField'
import Alert from '../components/Alert'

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
        setErrors({ general: data?.message || 'Greška pri slanju linka.' })
      }
    } finally {
      setLoading(false)
    }
  }

  return (
    <AuthLayout
      footer={
        <>
          Setili ste se lozinke?{' '}
          <Link to="/login" className="text-blue-600 hover:underline font-medium">
            Prijavite se
          </Link>
        </>
      }
    >
      <h1 className="text-2xl font-bold text-gray-900 mb-1">Zaboravljena lozinka</h1>
      <p className="text-sm text-gray-400 mb-6">
        Unesite email adresu naloga i poslaćemo vam link za postavljanje nove lozinke.
      </p>

      {sent ? (
        <Alert type="success">{sent}</Alert>
      ) : (
        <>
          <div className="mb-4">
            <Alert type="error">{errors.general}</Alert>
          </div>

          <form onSubmit={handleSubmit} className="space-y-4">
            <FormField label="Email adresa" error={errors.email}>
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
              {loading ? 'Slanje...' : 'Pošalji link'}
            </button>
          </form>
        </>
      )}
    </AuthLayout>
  )
}
