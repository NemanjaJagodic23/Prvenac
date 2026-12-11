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
      setPlans(res.data.plans || [])
      setPromo(res.data.promo)
      setFreeLaunch(res.data.free_launch)
    })
    api.get(`/api/ads/${id}`)
      .then(res => setAd(res.data.ad))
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
      setError(err.response?.data?.message || t('Greška pri plaćanju.'))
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
      setError(err.response?.data?.message || t('Greška pri aktivaciji.'))
    } finally {
      setLoading(false)
    }
  }

  const selectedPlan = plans.find(p => p.key === selected)
  const finalPrice = selectedPlan ? (sponsored ? selectedPlan.sponsored_price : selectedPlan.price) : null
  // last_day = poslednji dan akcije (YYYY-MM-DD). ends_at je isključiva granica
  // (1.1. u 00:00), pa se za prikaz ne koristi — inače bi pisalo "do 1. januara".
  const formatLastDay = (d) => {
    if (!d) return null
    const [y, m, day] = d.split('-').map(Number)
    return new Date(y, m - 1, day).toLocaleDateString(locale(), { day: 'numeric', month: 'long', year: 'numeric' })
  }
  const promoEndDate = formatLastDay(promo?.last_day)
  const freeLaunchEndDate = formatLastDay(freeLaunch?.last_day)

  // Aktivacija je moguća samo za odobren oglas (dok se oglas ne učita, dugmad su isključena)
  const isApproved = ad?.status === 'approved'
  const freeLaunchUsed = !!ad?.free_launch_used_at
  const blockedReason =
    ad?.status === 'pending' ? t('Oglas čeka odobrenje administratora')
    : ad?.status === 'rejected' ? t('Oglas je odbijen i ne može se aktivirati')
    : null
  const blockedNotice = blockedReason && (
    <div className="mb-4 p-3 bg-amber-50 border border-amber-100 rounded-xl text-amber-700 text-sm">
      {blockedReason}
    </div>
  )
  // ── BESPLATNI PERIOD — potpuno drugačiji UI ──
  if (freeLaunch?.active) {
    return (
      <Layout>
        <div className="max-w-2xl mx-auto px-6">
          <Navbar title={t('Moji oglasi')} backTo="/ads" />

          <div className="mb-6">
            <h1 className="text-2xl font-bold text-gray-900">{t('Aktiviraj oglas')}</h1>
            <p className="text-gray-400 text-sm mt-1">
              {t('Aktivacija je besplatna tokom uvodnog perioda')}{freeLaunchEndDate ? ` (${t('do {date}', { date: freeLaunchEndDate })})` : ''}.
            </p>
          </div>

          {/* Glavna kartica — besplatna aktivacija */}
          <div className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-500 via-emerald-600 to-teal-600 text-white p-8 shadow-xl mb-6">
            <div className="absolute -top-10 -right-10 w-40 h-40 bg-white/10 rounded-full" />
            <div className="absolute -bottom-12 -left-12 w-48 h-48 bg-white/10 rounded-full" />
            <div className="relative">
              <div className="inline-flex items-center gap-1.5 px-3 py-1 bg-white/20 backdrop-blur rounded-full text-xs font-bold uppercase tracking-wide mb-4">
                {t('🎁 Uvodna ponuda')}
              </div>
              <h2 className="text-4xl font-bold mb-2">
                {freeLaunch.months} {t('meseci besplatno')}
              </h2>
              <p className="text-emerald-50 text-sm leading-relaxed mb-6">
                {t('Vaš oglas će biti aktivan i vidljiv svim posetiocima narednih')}{' '}
                <strong className="text-white">{freeLaunch.months} {t('meseci')}</strong> {t('bez ikakve naknade. Bez kartica, bez plaćanja, bez obaveza.')}
              </p>

              <div className="grid grid-cols-2 gap-3 mb-6">
                <div className="bg-white/10 backdrop-blur rounded-xl p-3">
                  <p className="text-[10px] uppercase tracking-wide text-emerald-100 font-semibold mb-1">{t('Plaćate')}</p>
                  <p className="text-2xl font-bold">0 RSD</p>
                </div>
                <div className="bg-white/10 backdrop-blur rounded-xl p-3">
                  <p className="text-[10px] uppercase tracking-wide text-emerald-100 font-semibold mb-1">{t('Trajanje')}</p>
                  <p className="text-2xl font-bold">{freeLaunch.months} {t('meseci')}</p>
                </div>
              </div>

              <button
                onClick={handleFreeActivate}
                disabled={loading || !isApproved || freeLaunchUsed}
                className="w-full py-4 bg-white text-emerald-700 rounded-xl font-bold text-base hover:bg-emerald-50 disabled:opacity-50 disabled:cursor-not-allowed transition-colors shadow-md"
              >
                {loading
                  ? t('Aktivacija u toku...')
                  : blockedReason
                  ? blockedReason
                  : freeLaunchUsed
                  ? t('Besplatna aktivacija je već iskorišćena')
                  : t('✓ Aktiviraj besplatno na {months} meseci', { months: freeLaunch.months })}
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
              {t('Otkaži')}
            </button>
          </div>
        </div>
      </Layout>
    )
  }

  return (
    <Layout>
      <div className="max-w-3xl mx-auto px-6">
        <Navbar title={t('Moji oglasi')} backTo="/ads" />

        <div className="mb-6">
          <h1 className="text-2xl font-bold text-gray-900">{t('Aktiviraj oglas')}</h1>
          <p className="text-gray-400 text-sm mt-1">{t('Odaberite period prikazivanja.')}</p>
        </div>

        {/* Promo banner */}
        {promo?.active && (
          <div className="mb-6 p-4 bg-gradient-to-r from-amber-400 to-orange-500 text-white rounded-2xl shadow-md">
            <div className="flex items-start gap-3">
              <span className="text-3xl">🎁</span>
              <div>
                <p className="font-bold text-lg">{t('Novogodišnja promocija — 50% popusta!')}</p>
                <p className="text-sm text-amber-50 mt-0.5">
                  {t('Sve cene prikazane ispod su već sa popustom. Akcija traje do')} {promoEndDate}.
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
                  <p className="text-[10px] text-amber-600 mt-1 font-medium">{t('2× cena (sponzorisan)')}</p>
                )}
              </button>
            )
          })}
        </div>

        {/* Sponzorisani toggle */}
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
                <p className="text-sm font-semibold text-gray-900">{t('Sponzorisani oglas')}</p>
                <span className="text-[10px] px-1.5 py-0.5 bg-amber-500 text-white rounded-full font-bold uppercase tracking-wide">
                  {t('2× cena')}
                </span>
              </div>
              <p className="text-xs text-gray-500 leading-relaxed">
                {t('Sponzorisani oglasi se prikazuju')} <strong>{t('na vrhu pretrage')}</strong> {t('i imaju istaknut zlatni okvir tako da ih korisnici prvi vide.')}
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
            {t('Otkaži')}
          </button>
          <button
            onClick={handlePay}
            disabled={!selected || loading || !isApproved}
            className={`flex-1 py-3 rounded-xl font-semibold text-sm disabled:opacity-40 disabled:cursor-not-allowed transition-colors ${
              sponsored ? 'bg-amber-500 text-white hover:bg-amber-600' : 'bg-blue-600 text-white hover:bg-blue-700'
            }`}
          >
            {loading
              ? t('Obrada...')
              : blockedReason
              ? blockedReason
              : finalPrice !== null
              ? t('Plati {v0} RSD{v1}', { v0: finalPrice.toLocaleString(locale()), v1: sponsored ? ' ⭐' : '' })
              : t('Odaberite period')}
          </button>
        </div>

        <p className="text-center text-xs text-gray-300 -mt-6 pb-6">
          {t('Simulacija plaćanja — podaci kartice nisu potrebni.')}
        </p>
      </div>
    </Layout>
  )
}
