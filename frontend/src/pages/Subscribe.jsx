import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import api from '../api/axios'
import { t, locale } from '../i18n'

const PLANS = [
  { key: 'monthly',     label: '1 mesec',  price: 500,  saving: null },
  { key: 'quarterly',   label: '3 meseca', price: 1200, saving: 'Uštedite 300 RSD' },
  { key: 'semi_annual', label: '6 meseci', price: 2000, saving: 'Uštedite 1.000 RSD' },
  { key: 'annual',      label: '1 godina', price: 3500, saving: 'Uštedite 2.500 RSD' },
]

export default function Subscribe() {
  const [selected, setSelected] = useState(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState(null)
  const navigate = useNavigate()

  const handlePay = async () => {
    if (!selected) return
    setLoading(true)
    setError(null)
    try {
      await api.post('/api/subscription', { plan: selected })
      navigate('/')
    } catch (err) {
      setError(err.response?.data?.message || t('Greška pri aktivaciji pretplate.'))
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="min-h-screen bg-gray-50 flex items-center justify-center p-4">
      <div className="w-full max-w-2xl">
        <div className="text-center mb-8">
          <h1 className="text-3xl font-bold text-gray-900">{t('Odaberite plan')}</h1>
          <p className="text-gray-500 mt-2">{t('Aktivirajte pretplatu da biste mogli da postavljate oglase.')}</p>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
          {PLANS.map((plan) => (
            <button
              key={plan.key}
              onClick={() => setSelected(plan.key)}
              className={`relative text-left p-5 rounded-2xl border-2 transition-all ${
                selected === plan.key
                  ? 'border-blue-600 bg-blue-50'
                  : 'border-gray-200 bg-white hover:border-gray-300'
              }`}
            >
              {plan.saving && (
                <span className="absolute top-3 right-3 text-xs bg-green-100 text-green-700 px-2 py-0.5 rounded-full font-medium">
                  {plan.saving}
                </span>
              )}
              <p className="text-lg font-semibold text-gray-900">{plan.label}</p>
              <p className="text-2xl font-bold text-blue-600 mt-1">
                {plan.price.toLocaleString(locale())} <span className="text-base font-medium text-gray-500">RSD</span>
              </p>
            </button>
          ))}
        </div>

        {error && (
          <div className="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">
            {error}
          </div>
        )}

        <button
          onClick={handlePay}
          disabled={!selected || loading}
          className="w-full py-3 bg-blue-600 text-white rounded-xl font-semibold text-sm hover:bg-blue-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
        >
          {loading ? t('Obrada plaćanja...') : selected ? t('Plati {v0} RSD', { v0: PLANS.find(p => p.key === selected)?.price.toLocaleString(locale()) }) : t('Odaberite plan')}
        </button>

        <p className="text-center text-xs text-gray-400 mt-3">
          {t('Simulacija plaćanja — podaci kartice nisu potrebni.')}
        </p>
      </div>
    </div>
  )
}
