import { createContext, useContext, useEffect, useState } from 'react'
import api from '../api/axios'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    const token = localStorage.getItem('token')
    if (token) {
      api.get('/api/user')
        .then((res) => setUser(res.data.user))
        .catch(() => localStorage.removeItem('token'))
        .finally(() => setLoading(false))
    } else {
      setLoading(false)
    }
  }, [])

  const login = async (email, password) => {
    const res = await api.post('/api/login', { email, password })
    localStorage.setItem('token', res.data.token)
    setUser(res.data.user)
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
