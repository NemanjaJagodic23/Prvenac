import axios from 'axios'
import { t, getLang } from '../i18n'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://localhost:8000',
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
})

api.interceptors.request.use((config) => {
  const token = localStorage.getItem('token')
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  // Jezik poruka API-ja (greške, validacija) i mejlova koje korisnik pokrene
  config.headers['Accept-Language'] = getLang()
  return config
})

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const url = error.config?.url || ''
    const isAuthEndpoint = url.includes('/api/login') || url.includes('/api/register')

    // Previše pokušaja (throttle) — Laravel vraća poruku na engleskom
    if (error.response?.status === 429) {
      const retry = parseInt(error.response.headers?.['retry-after'])
      error.response.data = {
        ...(error.response.data || {}),
        message: retry
          ? t('Previše pokušaja. Pokušajte ponovo za {retry} s.', { retry })
          : t('Previše pokušaja. Sačekajte malo pa pokušajte ponovo.'),
      }
    }

    // 401 redirect samo ako korisnik nije već na auth endpointu
    // (inače bi se gubila poruka greške na login formi)
    if (error.response?.status === 401 && !isAuthEndpoint) {
      localStorage.removeItem('token')
      // Provera sesije pri učitavanju (/api/user): istekao token samo odjavljuje —
      // javne strane ostaju gde jesu, zaštićene same šalju na /login
      if (!url.endsWith('/api/user')) {
        window.location.href = '/login'
      }
    }
    return Promise.reject(error)
  }
)

export default api
