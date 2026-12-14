import { createContext, useContext, useEffect, useState } from 'react'
import api from '../api/axios'
import { useLang } from '../i18n'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)
  const lang = useLang()

  useEffect(() => {
    const token = localStorage.getItem('token')
    if (token) {
      api.get('/api/user')
        .then((res) => setUser(res.data.data))
        .catch(() => localStorage.removeItem('token'))
        .finally(() => setLoading(false))
    } else {
      setLoading(false)
    }
  }, [])

  // For a logged-in user we store the selected language — their emails are sent in it (e.g. ad approval)
  useEffect(() => {
    if (!user || user.locale === lang) return
    api.put('/api/user/locale', { locale: lang })
      .then(() => setUser(u => (u ? { ...u, locale: lang } : u)))
      .catch(() => {})
  }, [user, lang])

  const login = async (email, password) => {
    const res = await api.post('/api/login', { email, password })
    localStorage.setItem('token', res.data.data.token)
    setUser(res.data.data.user)
    return res.data
  }

  const register = async (name, email, password, passwordConfirmation, terms) => {
    const res = await api.post('/api/register', {
      name,
      email,
      password,
      password_confirmation: passwordConfirmation,
      terms,
    })
    return res.data
  }

  const logout = async () => {
    await api.post('/api/logout').catch(() => {})
    localStorage.removeItem('token')
    setUser(null)
  }

  const resendVerification = async (email) => {
    const res = await api.post('/api/email/verification-notification', { email })
    return res.data
  }

  return (
    <AuthContext.Provider value={{ user, loading, login, register, logout, resendVerification }}>
      {children}
    </AuthContext.Provider>
  )
}

export const useAuth = () => useContext(AuthContext)
