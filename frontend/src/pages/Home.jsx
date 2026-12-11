import { useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import Layout from '../components/Layout'
import { t } from '../i18n'

export default function Home() {
  const { user } = useAuth()
  const navigate = useNavigate()

  return (
    <Layout>
      <div className="max-w-3xl mx-auto px-6 py-10">
        <div className="mb-8">
          <h1 className="text-2xl font-bold text-gray-900">{t('Zdravo,')} {user?.name}!</h1>
          <p className="text-gray-400 text-sm mt-1">{t('Šta biste voleli da uradite?')}</p>
        </div>

        <div className="space-y-3">
          <button
            onClick={() => navigate('/ads')}
            className="group w-full bg-white rounded-2xl border border-gray-100 shadow-sm p-6 text-left hover:border-blue-300 hover:shadow-md transition-all"
          >
            <div className="flex items-center justify-between">
              <div>
                <p className="font-semibold text-gray-900">{t('Moji oglasi')}</p>
                <p className="text-gray-400 text-sm mt-1">{t('Dodajte, izmenite ili aktivirajte oglase.')}</p>
              </div>
              <span className="text-gray-200 group-hover:text-blue-400 text-lg transition-colors">→</span>
            </div>
          </button>

          <button
            onClick={() => navigate('/')}
            className="group w-full bg-white rounded-2xl border border-gray-100 shadow-sm p-6 text-left hover:border-blue-300 hover:shadow-md transition-all"
          >
            <div className="flex items-center justify-between">
              <div>
                <p className="font-semibold text-gray-900">{t('Svi aktivni oglasi')}</p>
                <p className="text-gray-400 text-sm mt-1">{t('Pregledajte sve trenutno aktivne oglase.')}</p>
              </div>
              <span className="text-gray-200 group-hover:text-blue-400 text-lg transition-colors">→</span>
            </div>
          </button>

          {user?.is_admin && (
            <button
              onClick={() => navigate('/admin')}
              className="group w-full bg-gray-900 text-white rounded-2xl shadow-sm p-6 text-left hover:bg-gray-800 transition-all"
            >
              <div className="flex items-center justify-between">
                <div>
                  <div className="flex items-center gap-2 mb-1">
                    <p className="font-semibold">{t('Admin panel')}</p>
                    <span className="text-[10px] px-1.5 py-0.5 bg-amber-500 text-white rounded font-bold tracking-wide">ADMIN</span>
                  </div>
                  <p className="text-gray-400 text-sm">{t('Statistika, plaćanja, korisnici.')}</p>
                </div>
                <span className="text-gray-500 group-hover:text-white text-lg transition-colors">→</span>
              </div>
            </button>
          )}
        </div>
      </div>
    </Layout>
  )
}
