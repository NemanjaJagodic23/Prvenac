import { useState, useEffect } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import api from '../api/axios'
import Layout from '../components/Layout'
import Navbar from '../components/Navbar'
import { t, locale } from '../i18n'

export default function AdPayment() {
  const { id } = useParams()
  const [plans, setPlans] = useState([])
  const [promo, setPromo] = useState(null)
  const [freeLaunch, setFreeLaunch] = useState(null)
  const [ad, setAd] = useState(null)
  const [selected, setSelected] = useState(null)
  const [sponsored, setSponsored] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState(null)
  const navigate = useNavigate()

  useEffect(() => {
    api.get('/api/plans').then(res => {
      setPlans(res.data.data.plans || [])
      setPromo(res.data.data.promo)
      setFreeLaunch(res.data.data.free_launch)
    })
    api.get(`/api/ads/${id}`)
      .then(res => setAd(res.data.data))
      .catch(() => setAd(null))
  }, [id])

  const handlePay = async () => {
    if (!selected) return
    setLoading(true)
    setError(null)
    try {
      await api.post(`/api/ads/${id}/pay`, { plan: selected, sponsored })
      navigate('/ads')
    } catch (err) {
      setError(err.response?.data?.message || t('Payment failed.'))
    } finally {
      setLoading(false)
    }
  }

  const handleFreeActivate = async () => {
    setLoading(true)
    setError(null)
    try {
      await api.post(`/api/ads/${id}/activate-free`)
      navigate('/ads')
    } catch (err) {
      setError(err.response?.data?.message || t('Activation failed.'))
    } finally {
      setLoading(false)
    }
  }

  const selectedPlan = plans.find(p => p.key === selected)
  const finalPrice = selectedPlan ? (sponsored ? selectedPlan.sponsored_price : selectedPlan.price) : null
  // last_day = last day of the offer (YYYY-MM-DD). ends_at is an exclusive boundary
  // (1.1. at 00:00), so it is not used for display — otherwise it would say "until 1 January".
  const formatLastDay = (d) => {
    if (!d) return null
    const [y, m, day] = d.split('-').map(Number)
    return new Date(y, m - 1, day).toLocaleDateString(locale(), { day: 'numeric', month: 'long', year: 'numeric' })
  }
  const promoEndDate = formatLastDay(promo?.last_day)
  const freeLaunchEndDate = formatLastDay(freeLaunch?.last_day)

  // Activation is possible only for an approved ad (buttons are disabled until the ad loads)
  const isApproved = ad?.status === 'approved'
  const freeLaunchUsed = !!ad?.free_launch_used_at
  const blockedReason =
    ad?.status === 'pending' ? t('The listing is awaiting administrator approval')
    : ad?.status === 'rejected' ? t('The listing was rejected and cannot be activated')
    : null
  const blockedNotice = blockedReason && (
    <div className="mb-4 p-3 bg-amber-50 border border-amber-100 rounded-xl text-amber-700 text-sm">
      {blockedReason}
    </div>
  )
  // ── FREE PERIOD — a completely different UI ──
  if (freeLaunch?.active) {
    return (
      <Layout>
        <div className="max-w-2xl mx-auto px-6">
          <Navbar title={t('My listings')} backTo="/ads" />

          <div className="mb-6">
            <h1 className="text-2xl font-bold text-gray-900">{t('Activate listing')}</h1>
            <p className="text-gray-400 text-sm mt-1">
              {t('Activation is free during the introductory period')}{freeLaunchEndDate ? ` (${t('until {date}', { date: freeLaunchEndDate })})` : ''}.
            </p>
          </div>

          {/* Main card — free activation */}
          <div className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-500 via-emerald-600 to-teal-600 text-white p-8 shadow-xl mb-6">
            <div className="absolute -top-10 -right-10 w-40 h-40 bg-white/10 rounded-full" />
            <div className="absolute -bottom-12 -left-12 w-48 h-48 bg-white/10 rounded-full" />
            <div className="relative">
              <div className="inline-flex items-center gap-1.5 px-3 py-1 bg-white/20 backdrop-blur rounded-full text-xs font-bold uppercase tracking-wide mb-4">
                {t('🎁 Introductory offer')}
              </div>
              <h2 className="text-4xl font-bold mb-2">
                {freeLaunch.months} {t('months free')}
              </h2>
              <p className="text-emerald-50 text-sm leading-relaxed mb-6">
                {t('Your listing will be active and visible to all visitors for the next')}{' '}
                <strong className="text-white">{freeLaunch.months} {t('months')}</strong> {t('free of charge. No cards, no payments, no obligations.')}
              </p>

              <div className="grid grid-cols-2 gap-3 mb-6">
                <div className="bg-white/10 backdrop-blur rounded-xl p-3">
                  <p className="text-[10px] uppercase tracking-wide text-emerald-100 font-semibold mb-1">{t('You pay')}</p>
                  <p className="text-2xl font-bold">0 RSD</p>
                </div>
                <div className="bg-white/10 backdrop-blur rounded-xl p-3">
                  <p className="text-[10px] uppercase tracking-wide text-emerald-100 font-semibold mb-1">{t('Duration')}</p>
                  <p className="text-2xl font-bold">{freeLaunch.months} {t('months')}</p>
                </div>
              </div>

              <button
                onClick={handleFreeActivate}
                disabled={loading || !isApproved || freeLaunchUsed}
                className="w-full py-4 bg-white text-emerald-700 rounded-xl font-bold text-base hover:bg-emerald-50 disabled:opacity-50 disabled:cursor-not-allowed transition-colors shadow-md"
              >
                {loading
                  ? t('Activating...')
                  : blockedReason
                  ? blockedReason
                  : freeLaunchUsed
                  ? t('The free activation has already been used')
                  : t('✓ Activate for free for {months} months', { months: freeLaunch.months })}
              </button>
            </div>
          </div>

          {error && (
            <div className="mb-4 p-3 bg-red-50 border border-red-100 rounded-xl text-red-600 text-sm">
              {error}
            </div>
          )}

          <div className="flex justify-center pb-10">
            <button
              onClick={() => navigate('/ads')}
              className="px-5 py-2 text-sm text-gray-500 hover:text-gray-700 transition-colors"
            >
              {t('Cancel')}
            </button>
          </div>
        </div>
      </Layout>
    )
  }

  return (
    <Layout>
      <div className="max-w-3xl mx-auto px-6">
        <Navbar title={t('My listings')} backTo="/ads" />

        <div className="mb-6">
          <h1 className="text-2xl font-bold text-gray-900">{t('Activate listing')}</h1>
          <p className="text-gray-400 text-sm mt-1">{t('Choose how long the listing will be shown.')}</p>
        </div>

        {/* Promo banner */}
        {promo?.active && (
          <div className="mb-6 p-4 bg-gradient-to-r from-amber-400 to-orange-500 text-white rounded-2xl shadow-md">
            <div className="flex items-start gap-3">
              <span className="text-3xl">🎁</span>
              <div>
                <p className="font-bold text-lg">{t('New Year promotion — 50% off!')}</p>
                <p className="text-sm text-amber-50 mt-0.5">
                  {t('All prices below already include the discount. The offer lasts until')} {promoEndDate}.
                </p>
              </div>
            </div>
          </div>
        )}

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-6">
          {plans.map(plan => {
            const displayPrice = sponsored ? plan.sponsored_price : plan.price
            const displayBase  = sponsored ? plan.base_price * 2 : plan.base_price
            const hasDiscount  = promo?.active
            return (
              <button
                key={plan.key}
                onClick={() => setSelected(plan.key)}
                className={`relative text-left p-5 rounded-2xl border-2 transition-all ${
                  selected === plan.key
                    ? 'border-blue-500 bg-blue-50'
                    : 'border-gray-100 bg-white hover:border-gray-200'
                }`}
              >
                {hasDiscount && (
                  <span className="absolute top-3 right-3 text-[10px] bg-amber-500 text-white px-2 py-0.5 rounded-full font-bold uppercase tracking-wide">
                    −50%
                  </span>
                )}
                <p className="text-sm font-semibold text-gray-600">{plan.label}</p>
                <div className="flex items-baseline gap-2 mt-1">
                  <p className="text-2xl font-bold text-gray-900">
                    {displayPrice.toLocaleString(locale())}
                    <span className="text-sm font-normal text-gray-400 ml-1">RSD</span>
                  </p>
                  {hasDiscount && (
                    <p className="text-sm text-gray-300 line-through">
                      {displayBase.toLocaleString(locale())}
                    </p>
                  )}
                </div>
                {sponsored && (
                  <p className="text-[10px] text-amber-600 mt-1 font-medium">{t('2× price (sponsored)')}</p>
                )}
              </button>
            )
          })}
        </div>

        {/* Sponsored toggle */}
        <button
          type="button"
          onClick={() => setSponsored(s => !s)}
          className={`w-full text-left p-5 rounded-2xl border-2 mb-6 transition-all ${
            sponsored ? 'border-amber-400 bg-amber-50' : 'border-gray-100 bg-white hover:border-amber-200'
          }`}
        >
          <div className="flex items-start gap-3">
            <div className={`w-5 h-5 rounded border-2 mt-0.5 flex items-center justify-center shrink-0 ${
              sponsored ? 'bg-amber-500 border-amber-500' : 'border-gray-300'
            }`}>
              {sponsored && <span className="text-white text-xs">✓</span>}
            </div>
            <div className="flex-1">
              <div className="flex items-center gap-2 mb-1">
                <span className="text-base">⭐</span>
                <p className="text-sm font-semibold text-gray-900">{t('Sponsored listing')}</p>
                <span className="text-[10px] px-1.5 py-0.5 bg-amber-500 text-white rounded-full font-bold uppercase tracking-wide">
                  {t('2× price')}
                </span>
              </div>
              <p className="text-xs text-gray-500 leading-relaxed">
                {t('Sponsored listings appear')} <strong>{t('at the top of search results')}</strong> {t('and have a highlighted gold border so users see them first.')}
              </p>
            </div>
          </div>
        </button>

        {blockedNotice}

        {error && (
          <div className="mb-4 p-3 bg-red-50 border border-red-100 rounded-xl text-red-600 text-sm">
            {error}
          </div>
        )}

        <div className="flex gap-3 pb-10">
          <button
            onClick={() => navigate('/ads')}
            className="px-5 py-3 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50 transition-colors"
          >
            {t('Cancel')}
          </button>
          <button
            onClick={handlePay}
            disabled={!selected || loading || !isApproved}
            className={`flex-1 py-3 rounded-xl font-semibold text-sm disabled:opacity-40 disabled:cursor-not-allowed transition-colors ${
              sponsored ? 'bg-amber-500 text-white hover:bg-amber-600' : 'bg-blue-600 text-white hover:bg-blue-700'
            }`}
          >
            {loading
              ? t('Processing...')
              : blockedReason
              ? blockedReason
              : finalPrice !== null
              ? t('Pay {v0} RSD{v1}', { v0: finalPrice.toLocaleString(locale()), v1: sponsored ? ' ⭐' : '' })
              : t('Choose a period')}
          </button>
        </div>

        <p className="text-center text-xs text-gray-300 -mt-6 pb-6">
          {t('Payment simulation — no card details needed.')}
        </p>
      </div>
    </Layout>
  )
}
