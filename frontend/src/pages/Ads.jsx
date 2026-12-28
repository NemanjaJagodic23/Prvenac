import { useState, useEffect } from 'react'
import { useNavigate, useLocation } from 'react-router-dom'
import api from '../api/axios'
import Navbar from '../components/Navbar'
import Layout from '../components/Layout'
import ConfirmDialog from '../components/ConfirmDialog'
import AdStatsModal from '../components/AdStatsModal'
import { t, tc, locale } from '../i18n'

export default function Ads() {
  const [ads, setAds] = useState([])
  const [loading, setLoading] = useState(true)
  const [deleting, setDeleting] = useState(null)
  const [confirmDelete, setConfirmDelete] = useState(null) // ad awaiting delete confirmation
  const [deleteError, setDeleteError] = useState(null)
  const [statsAd, setStatsAd] = useState(null) // ad whose daily chart is open
  const navigate = useNavigate()
  // Message after saving an edit (e.g. "changes are awaiting administrator approval")
  const flash = useLocation().state?.flash

  useEffect(() => {
    api.get('/api/ads')
      .then((res) => setAds(res.data.data))
      .finally(() => setLoading(false))
  }, [])

  const handleDelete = async () => {
    const id = confirmDelete.id
    setDeleting(id)
    setDeleteError(null)
    try {
      await api.delete(`/api/ads/${id}`)
      setAds((prev) => prev.filter((a) => a.id !== id))
      setConfirmDelete(null)
    } catch (err) {
      setConfirmDelete(null)
      setDeleteError(err.response?.data?.message || t('Deleting the listing failed.'))
    } finally {
      setDeleting(null)
    }
  }

  return (
    <Layout>
      <div className="max-w-3xl mx-auto px-6">
        <Navbar
          title={t('Home')}
          backTo="/dashboard"
          actions={
            <button
              onClick={() => navigate('/ads/new')}
              className="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm font-semibold hover:bg-blue-700 transition-colors"
            >
              {t('+ New listing')}
            </button>
          }
        />

        <h1 className="text-xl font-bold text-gray-900 mb-5">{t('My listings')}</h1>

        {flash && (
          <div className="mb-5 p-3 bg-yellow-50 border border-yellow-100 rounded-xl text-yellow-800 text-sm">
            {flash}
          </div>
        )}
        {deleteError && (
          <div className="mb-5 p-3 bg-red-50 border border-red-100 rounded-xl text-red-600 text-sm">
            {deleteError}
          </div>
        )}

        {loading && (
          <div className="space-y-3">
            {[1, 2, 3].map((i) => (
              <div key={i} className="bg-white rounded-2xl border border-gray-100 h-24 animate-pulse" />
            ))}
          </div>
        )}

        {!loading && ads.length === 0 && (
          <div className="bg-white rounded-2xl border border-gray-100 p-12 text-center">
            <p className="text-gray-500 text-sm mb-1">{t('You have no listings yet.')}</p>
            <p className="text-gray-400 text-xs mb-6">{t('Create a listing and attract clients.')}</p>
            <button
              onClick={() => navigate('/ads/new')}
              className="px-5 py-2.5 bg-blue-600 text-white rounded-lg text-sm font-semibold hover:bg-blue-700 transition-colors"
            >
              {t('Post your first listing')}
            </button>
          </div>
        )}

        <div className="space-y-3 pb-10">
          {ads.map((ad) => (
            <div
              key={ad.id}
              className={`bg-white rounded-2xl border shadow-sm p-5 ${
                ad.status === 'rejected' ? 'border-red-200 ring-1 ring-red-100'
                  : ad.status === 'pending' ? 'border-yellow-200 ring-1 ring-yellow-100'
                  : ad.is_sponsored ? 'border-amber-300 ring-1 ring-amber-200'
                  : ad.is_active ? 'border-gray-100' : 'border-orange-100'
              }`}
            >
              <div className="flex items-start justify-between gap-4">
                <div className="flex-1 min-w-0">
                  <div className="flex items-center gap-2 mb-2 flex-wrap">
                    {ad.status === 'pending' && (
                      <span className="shrink-0 text-xs px-2 py-0.5 rounded-full font-semibold bg-yellow-100 text-yellow-800">
                        {t('⏳ Awaiting approval')}
                      </span>
                    )}
                    {ad.status === 'rejected' && (
                      <span className="shrink-0 text-xs px-2 py-0.5 rounded-full font-semibold bg-red-100 text-red-700">
                        {t('✕ Rejected')}
                      </span>
                    )}
                    {ad.status === 'approved' && (
                      <span className={`shrink-0 text-xs px-2 py-0.5 rounded-full font-medium ${
                        ad.is_active
                          ? 'bg-emerald-50 text-emerald-700'
                          : 'bg-orange-50 text-orange-600'
                      }`}>
                        {ad.is_active ? t('Active') : t('Inactive')}
                      </span>
                    )}
                    {ad.is_sponsored && (
                      <span className="shrink-0 text-xs px-2 py-0.5 rounded-full font-bold bg-amber-500 text-white uppercase tracking-wide">
                        {tc('status', '⭐ Sponsored')}
                      </span>
                    )}
                    {ad.paid_until && ad.status === 'approved' && (
                      <span className="text-xs text-gray-400">
                        {ad.is_active ? t('until') : t('expired')}{' '}
                        {new Date(ad.paid_until).toLocaleDateString(locale())}
                      </span>
                    )}
                  </div>
                  <h2 className="font-semibold text-gray-900 truncate">{ad.title}</h2>
                  <p className="text-gray-500 text-sm mt-1 line-clamp-2">{ad.content}</p>
                  {ad.status === 'rejected' && ad.rejection_reason && (
                    <div className="mt-3 p-3 bg-red-50 border border-red-100 rounded-lg">
                      <p className="text-xs font-semibold text-red-700 mb-1">{t('Rejection reason:')}</p>
                      <p className="text-xs text-red-600">{ad.rejection_reason}</p>
                      <p className="text-xs text-red-500 mt-2">{t('Edit the listing and it will be sent for review again.')}</p>
                    </div>
                  )}
                  {ad.status === 'pending' && (
                    <p className="text-xs text-yellow-700 mt-2">
                      {t('The listing will not be publicly visible until an administrator approves it.')}
                    </p>
                  )}

                  {/* Statistics: every approved listing, active or expired, and also a listing that went back
                      to review or was rejected after an edit if it already had visits. Hidden only for
                      listings that were never public, because they have nothing to show. */}
                  {(ad.status === 'approved' || (ad.views_total || 0) + (ad.phone_total || 0) + (ad.email_total || 0) > 0) && (
                    <div className="mt-3 flex items-center gap-3 flex-wrap">
                      <div className="inline-flex items-center gap-1.5 px-2.5 py-1 bg-blue-50 border border-blue-100 rounded-lg">
                        <span className="text-blue-500">👁</span>
                        <span className="text-xs font-bold text-blue-700">{ad.views_30d ?? 0}</span>
                        <span className="text-[10px] text-blue-500">{t('views')}</span>
                      </div>
                      <div className="inline-flex items-center gap-1.5 px-2.5 py-1 bg-emerald-50 border border-emerald-100 rounded-lg">
                        <span className="text-emerald-500">📞</span>
                        <span className="text-xs font-bold text-emerald-700">{ad.phone_30d ?? 0}</span>
                        <span className="text-[10px] text-emerald-500">{t('calls')}</span>
                      </div>
                      <div className="inline-flex items-center gap-1.5 px-2.5 py-1 bg-purple-50 border border-purple-100 rounded-lg">
                        <span className="text-purple-500">✉️</span>
                        <span className="text-xs font-bold text-purple-700">{ad.email_30d ?? 0}</span>
                        <span className="text-[10px] text-purple-500">{t('emails')}</span>
                      </div>
                      <span className="text-[10px] text-gray-400">{t('last 30 days')}</span>
                      <button
                        type="button"
                        onClick={() => setStatsAd(ad)}
                        className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-blue-600 border border-blue-200 rounded-lg hover:bg-blue-50 transition-colors"
                      >
                        📈 {t('Statistics')}
                      </button>
                    </div>
                  )}
                </div>

                <div className="flex flex-col gap-1.5 shrink-0">
                  <button
                    onClick={() => navigate(`/ads/${ad.id}/pay`)}
                    disabled={ad.status !== 'approved'}
                    title={ad.status !== 'approved' ? t('Payment is possible only after approval') : ''}
                    className={`px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors disabled:opacity-40 disabled:cursor-not-allowed ${
                      ad.is_active
                        ? 'border border-blue-200 text-blue-600 hover:bg-blue-50'
                        : 'bg-blue-600 text-white hover:bg-blue-700'
                    }`}
                  >
                    {ad.is_active ? t('Extend') : t('Activate')}
                  </button>
                  <button
                    onClick={() => navigate(`/ads/${ad.id}/edit`)}
                    className="px-3 py-1.5 text-xs font-medium border border-gray-200 rounded-lg text-gray-600 hover:bg-gray-50 transition-colors"
                  >
                    {t('Edit')}
                  </button>
                  <button
                    onClick={() => setConfirmDelete(ad)}
                    disabled={deleting === ad.id}
                    className="px-3 py-1.5 text-xs font-medium border border-red-100 rounded-lg text-red-500 hover:bg-red-50 disabled:opacity-50 transition-colors"
                  >
                    {deleting === ad.id ? '...' : t('Delete')}
                  </button>
                </div>
              </div>
            </div>
          ))}
        </div>
      </div>
      <ConfirmDialog
        open={!!confirmDelete}
        title={t('Delete the listing?')}
        message={confirmDelete ? t('The listing "{title}" will be permanently deleted, together with its photos and video.', { title: confirmDelete.title }) : ''}
        confirmLabel={t('Delete')}
        danger
        busy={deleting !== null}
        onConfirm={handleDelete}
        onCancel={() => setConfirmDelete(null)}
      />
      <AdStatsModal ad={statsAd} url={statsAd ? `/api/ads/${statsAd.id}/stats` : null} onClose={() => setStatsAd(null)} />
    </Layout>
  )
}
