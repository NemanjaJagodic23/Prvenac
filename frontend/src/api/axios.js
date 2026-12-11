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
  // Language of API messages (errors, validation) and of emails the user triggers
  config.headers['Accept-Language'] = getLang()
  return config
})

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const url = error.config?.url || ''
    const isAuthEndpoint = url.includes('/api/login') || url.includes('/api/register')

    // Too many attempts (throttle) — Laravel returns the message in English
    if (error.response?.status === 429) {
      const retry = parseInt(error.response.headers?.['retry-after'])
      error.response.data = {
        ...(error.response.data || {}),
        message: retry
          ? t('Too many attempts. Try again in {retry} s.', { retry })
          : t('Too many attempts. Please wait a moment and try again.'),
      }
    }

    // Redirect on 401 only if the user is not already on an auth endpoint
    // (otherwise the error message on the login form would be lost)
    if (error.response?.status === 401 && !isAuthEndpoint) {
      localStorage.removeItem('token')
      // Session check on load (/api/user): an expired token only logs the user out —
      // public pages stay where they are, protected ones redirect to /login themselves
      if (!url.endsWith('/api/user')) {
        window.location.href = '/login'
      }
    }
    return Promise.reject(error)
  }
)

export default api
