import { useState, useEffect } from 'react'
import { useParams, useNavigate, Link } from 'react-router-dom'
import api from '../api/axios'
import { useAuth } from '../context/AuthContext'
import Logo from '../components/Logo'
import ConfirmDialog from '../components/ConfirmDialog'

const PLAN_LABELS = {
  monthly:     '1 mesec',
  quarterly:   '3 meseca',
  semi_annual: '6 meseci',
  annual:      '1 godina',
}

function StatCard({ label, value, sub }) {
  return (
    <div className="bg-white rounded-2xl border border-gray-100 p-5">
      <p className="text-xs font-semibold text-gray-500 uppercase tracking-wide">{label}</p>
      <p className="text-2xl font-bold text-gray-900 mt-1">{value}</p>
      {sub && <p className="text-xs text-gray-400 mt-1">{sub}</p>}
    </div>
  )
}

// Status oglasa: moderacija ima prednost, a za odobren oglas odlučuje paid_until
function adStatus(ad) {
  if (ad.status === 'rejected') return { label: 'Odbijen',    cls: 'bg-red-50 text-red-700' }
  if (ad.status === 'pending')  return { label: 'Na čekanju', cls: 'bg-yellow-50 text-yellow-800' }
  if (ad.is_active)             return { label: 'Aktivan',    cls: 'bg-emerald-50 text-emerald-700' }
  if (!ad.paid_until)           return { label: 'Nije aktiviran', cls: 'bg-gray-100 text-gray-500' }
  return { label: 'Istekao', cls: 'bg-orange-50 text-orange-600' }
}

export default function AdminUserDetail() {
  const { id } = useParams()
  const { user: currentUser, logout } = useAuth()
  const navigate = useNavigate()
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  useEffect(() => {
    if (!currentUser?.is_admin) {
      navigate('/')
      return
    }
    api.get(`/api/admin/users/${id}`)
      .then(res => setData(res.data.user))
      .catch(err => setError(err.response?.data?.message || 'Greška'))
      .finally(() => setLoading(false))
  }, [id, currentUser, navigate])

  const [blockBusy, setBlockBusy] = useState(false)
  const [blockError, setBlockError] = useState(null)
  const [confirmBlock, setConfirmBlock] = useState(false) // modal za potvrdu (umesto window.confirm)

  const handleToggleBlock = async () => {
    const blocking = !data.blocked_at
    setBlockBusy(true)
    setBlockError(null)
    try {
      const res = await api.post(`/api/admin/users/${data.id}/${blocking ? 'block' : 'unblock'}`)
      setData(d => ({ ...d, blocked_at: res.data.blocked_at }))
    } catch (err) {
      setBlockError(err.response?.data?.message || 'Greška pri izmeni statusa korisnika.')
    } finally {
      setBlockBusy(false)
      setConfirmBlock(false)
    }
  }

  const handleLogout = async () => {
    await logout()
    navigate('/')
  }

  if (!currentUser?.is_admin) return null

  return (
    <div className="min-h-screen bg-slate-50">
      {/* Header */}
      <header className="bg-gray-900 text-white">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-3">
          <div className="flex items-center gap-3 min-w-0">
            <Link to="/admin" className="hover:opacity-80">
              {/* Na telefonu samo znak, bez teksta — da zaglavlje ne bude šire od ekrana */}
              <Logo size="md" tone="light" textClassName="hidden sm:inline-flex" />
            </Link>
            <span className="px-2 py-0.5 bg-amber-500 text-xs font-bold rounded">ADMIN</span>
          </div>
          <div className="flex items-center gap-3 sm:gap-4 shrink-0">
            <button onClick={() => navigate('/admin')} className="text-xs text-gray-300 hover:text-white">
              ← Admin panel
            </button>
            <button onClick={handleLogout} className="px-3 py-1.5 text-xs font-semibold border border-gray-600 rounded-lg hover:bg-gray-800">
              Odjavi se
            </button>
          </div>
        </div>
      </header>

      <div className="max-w-7xl mx-auto px-4 sm:px-6 py-6 sm:py-8">
        {loading && <p className="text-center py-20 text-gray-300 text-sm">Učitavanje...</p>}
        {error && <p className="text-center py-20 text-red-500 text-sm">{error}</p>}

        {data && (
          <>
            {/* User info hero */}
            <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-6 mb-6">
              <div className="flex items-start gap-4 flex-wrap sm:flex-nowrap">
                <div className="w-16 h-16 rounded-full bg-blue-100 flex items-center justify-center text-blue-600 font-bold text-2xl shrink-0">
                  {data.name?.[0]?.toUpperCase() || '?'}
                </div>
                <div className="flex-1 min-w-0">
                  <div className="flex items-center gap-2 flex-wrap mb-1">
                    <h1 className="text-xl sm:text-2xl font-bold text-gray-900 break-words">{data.name}</h1>
                    {data.is_admin && (
                      <span className="text-[10px] px-1.5 py-0.5 bg-amber-500 text-white rounded font-bold tracking-wide">ADMIN</span>
                    )}
                    {data.blocked_at && (
                      <span className="text-[10px] px-1.5 py-0.5 bg-red-600 text-white rounded font-bold tracking-wide">BLOKIRAN</span>
                    )}
                  </div>
                  <p className="text-sm text-gray-500 break-all">{data.email}</p>
                  <p className="text-xs text-gray-400 mt-1">
                    Registrovan: {new Date(data.created_at).toLocaleDateString('sr-Latn-RS', { day: 'numeric', month: 'long', year: 'numeric' })}
                  </p>
                  {data.blocked_at && (
                    <p className="text-xs text-red-500 mt-1">
                      Blokiran: {new Date(data.blocked_at).toLocaleDateString('sr-Latn-RS', { day: 'numeric', month: 'long', year: 'numeric' })}
                    </p>
                  )}
                </div>
                {!data.is_admin && data.id !== currentUser.id && (
                  <button
                    onClick={() => setConfirmBlock(true)}
                    disabled={blockBusy}
                    className={`w-full sm:w-auto px-4 py-2 text-sm font-semibold rounded-lg shrink-0 disabled:opacity-40 transition-colors ${
                      data.blocked_at
                        ? 'border border-gray-200 text-gray-700 hover:bg-gray-50'
                        : 'border border-red-200 text-red-600 hover:bg-red-50'
                    }`}
                  >
                    {blockBusy ? 'Čuvanje...' : data.blocked_at ? 'Odblokiraj' : 'Blokiraj'}
                  </button>
                )}
              </div>
              {blockError && (
                <p className="mt-3 text-sm text-red-600">{blockError}</p>
              )}
            </div>

            {/* Stats */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
              <StatCard label="Oglasa" value={data.ads.length} sub={`${data.ads.filter(a => a.is_active).length} aktivnih`} />
              <StatCard label="Plaćanja" value={data.payments_count} sub="ukupno" />
              <StatCard label="Potrošeno" value={`${Math.round(data.total_spent).toLocaleString('sr-Latn-RS')} RSD`} sub="na sajt" />
            </div>

            {/* Oglasi */}
            <div className="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-6">
              <div className="px-6 py-4 border-b border-gray-100">
                <h2 className="text-base font-bold text-gray-900">Oglasi korisnika ({data.ads.length})</h2>
              </div>
              {data.ads.length === 0 ? (
                <p className="px-6 py-8 text-center text-sm text-gray-400">Korisnik nema oglase.</p>
              ) : (
                <>
                {/* Telefon — kartice umesto tabele */}
                <ul className="sm:hidden divide-y divide-gray-50">
                  {data.ads.map(ad => {
                    const s = adStatus(ad)
                    return (
                      <li key={ad.id}>
                        <button
                          type="button"
                          onClick={() => navigate(`/oglas/${ad.id}`)}
                          className="w-full text-left px-4 py-3 hover:bg-gray-50"
                        >
                          <div className="flex items-start justify-between gap-2">
                            <p className="text-sm font-medium text-gray-800 break-words min-w-0">
                              {ad.title}
                              {ad.is_sponsored && <span className="ml-2 text-[9px] px-1.5 py-0.5 bg-amber-500 text-white rounded font-bold">⭐</span>}
                            </p>
                            <span className={`shrink-0 text-[10px] px-2 py-0.5 rounded-full font-semibold ${s.cls}`}>{s.label}</span>
                          </div>
                          <p className="text-xs text-gray-500 mt-1">
                            {ad.location || '—'}
                            {ad.paid_until && <> · plaćen do {new Date(ad.paid_until).toLocaleDateString('sr-Latn-RS')}</>}
                          </p>
                          <p className="text-xs text-gray-500 mt-0.5">
                            Plaćanja: {ad.payments_count} · Prihod:{' '}
                            <span className="font-semibold text-blue-600">{Math.round(ad.revenue).toLocaleString('sr-Latn-RS')} RSD</span>
                          </p>
                        </button>
                      </li>
                    )
                  })}
                </ul>
                <div className="hidden sm:block overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="bg-gray-50 border-b border-gray-100">
                    <tr className="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                      <th className="px-6 py-3">Oglas</th>
                      <th className="px-6 py-3">Grad</th>
                      <th className="px-6 py-3">Status</th>
                      <th className="px-6 py-3">Aktivan do</th>
                      <th className="px-6 py-3 text-right">Plaćanja</th>
                      <th className="px-6 py-3 text-right">Prihod (RSD)</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.ads.map(ad => (
                      <tr
                        key={ad.id}
                        onClick={() => navigate(`/oglas/${ad.id}`)}
                        className="border-b border-gray-50 last:border-0 hover:bg-gray-50 cursor-pointer transition-colors"
                      >
                        <td className="px-6 py-3 text-gray-800 font-medium">
                          {ad.title}
                          {ad.is_sponsored && <span className="ml-2 text-[9px] px-1.5 py-0.5 bg-amber-500 text-white rounded font-bold">⭐</span>}
                        </td>
                        <td className="px-6 py-3 text-gray-500 text-xs">{ad.location}</td>
                        <td className="px-6 py-3">
                          {(() => {
                            const s = adStatus(ad)
                            return (
                              <span className={`text-[10px] px-2 py-0.5 rounded-full font-semibold ${s.cls}`}>
                                {s.label}
                              </span>
                            )
                          })()}
                        </td>
                        <td className="px-6 py-3 text-gray-500 text-xs">
                          {ad.paid_until ? new Date(ad.paid_until).toLocaleDateString('sr-Latn-RS') : '—'}
                        </td>
                        <td className="px-6 py-3 text-right">{ad.payments_count}</td>
                        <td className="px-6 py-3 text-right font-semibold text-blue-600">
                          {Math.round(ad.revenue).toLocaleString('sr-Latn-RS')}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
                </div>
                </>
              )}
            </div>

            {/* Plaćanja */}
            <div className="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
              <div className="px-6 py-4 border-b border-gray-100">
                <h2 className="text-base font-bold text-gray-900">Istorija plaćanja ({data.payments.length})</h2>
              </div>
              {data.payments.length === 0 ? (
                <p className="px-6 py-8 text-center text-sm text-gray-400">Nema plaćanja.</p>
              ) : (
                <>
                {/* Telefon — kartice umesto tabele */}
                <ul className="sm:hidden divide-y divide-gray-50">
                  {data.payments.map(p => (
                    <li key={p.id} className="px-4 py-3">
                      <div className="flex items-start justify-between gap-2">
                        <p className="text-sm text-gray-800 break-words min-w-0">{p.ad?.title || '—'}</p>
                        <span className="shrink-0 text-sm font-semibold text-blue-600">
                          {Math.round(p.amount).toLocaleString('sr-Latn-RS')} RSD
                        </span>
                      </div>
                      <p className="text-xs text-gray-500 mt-1">
                        {PLAN_LABELS[p.plan] || p.plan}
                        {p.sponsored && <span className="ml-1 text-[9px] px-1 py-0.5 bg-amber-500 text-white rounded font-bold">⭐</span>}
                        {' · '}
                        {new Date(p.paid_at).toLocaleDateString('sr-Latn-RS', { day: 'numeric', month: 'long', year: 'numeric' })}
                        {' u '}
                        {new Date(p.paid_at).toLocaleTimeString('sr-Latn-RS', { hour: '2-digit', minute: '2-digit' })}
                      </p>
                    </li>
                  ))}
                </ul>
                <div className="hidden sm:block overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="bg-gray-50 border-b border-gray-100">
                    <tr className="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                      <th className="px-6 py-3">Datum</th>
                      <th className="px-6 py-3">Oglas</th>
                      <th className="px-6 py-3">Paket</th>
                      <th className="px-6 py-3 text-right">Iznos</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.payments.map(p => (
                      <tr key={p.id} className="border-b border-gray-50 last:border-0 hover:bg-gray-50">
                        <td className="px-6 py-3 text-gray-700 text-xs">
                          {new Date(p.paid_at).toLocaleDateString('sr-Latn-RS', { day: 'numeric', month: 'long', year: 'numeric' })}
                          <span className="block text-[10px] text-gray-400">
                            {new Date(p.paid_at).toLocaleTimeString('sr-Latn-RS', { hour: '2-digit', minute: '2-digit' })}
                          </span>
                        </td>
                        <td className="px-6 py-3 text-gray-600 text-xs">{p.ad?.title || '—'}</td>
                        <td className="px-6 py-3 text-xs">
                          {PLAN_LABELS[p.plan] || p.plan}
                          {p.sponsored && <span className="ml-1 text-[9px] px-1 py-0.5 bg-amber-500 text-white rounded font-bold">⭐</span>}
                        </td>
                        <td className="px-6 py-3 text-right font-semibold text-blue-600">
                          {Math.round(p.amount).toLocaleString('sr-Latn-RS')} RSD
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
                </div>
                </>
              )}
            </div>
          </>
        )}
      </div>

      {data && (
        <ConfirmDialog
          open={confirmBlock}
          title={data.blocked_at ? `Odblokirati korisnika ${data.name}?` : `Blokirati korisnika ${data.name}?`}
          message={data.blocked_at
            ? 'Ponovo će moći da se prijavi, a njegovi odobreni i plaćeni oglasi biće javno vidljivi.'
            : 'Neće moći da se prijavi, biće odmah odjavljen, a njegovi oglasi neće biti javno vidljivi.'}
          confirmLabel={data.blocked_at ? 'Odblokiraj' : 'Blokiraj'}
          danger={!data.blocked_at}
          busy={blockBusy}
          onConfirm={handleToggleBlock}
          onCancel={() => setConfirmBlock(false)}
        />
      )}
    </div>
  )
}
