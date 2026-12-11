import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router-dom'
import { AuthProvider, useAuth } from './context/AuthContext'
import Home from './pages/Home'
import Login from './pages/Login'
import Register from './pages/Register'
import VerifyEmail from './pages/VerifyEmail'
import ForgotPassword from './pages/ForgotPassword'
import ResetPassword from './pages/ResetPassword'
import Ads from './pages/Ads'
import AdForm from './pages/AdForm'
import AdPayment from './pages/AdPayment'
import PublicAds from './pages/PublicAds'
import AdDetail from './pages/AdDetail'
import TermsOfService from './pages/TermsOfService'
import PrivacyPolicy from './pages/PrivacyPolicy'
import AdminDashboard from './pages/AdminDashboard'
import AdminUserDetail from './pages/AdminUserDetail'
import NotFound from './pages/NotFound'
import { safeRedirect } from './utils/redirect'
import InstallPrompt from './components/InstallPrompt'
import { useLang } from './i18n'

function GuestRoute({ children }) {
  const { user, loading } = useAuth()
  const location = useLocation()
  if (loading) return null
  return user ? <Navigate to={safeRedirect(location.state?.from)} replace /> : children
}

function ProtectedRoute({ children }) {
  const { user, loading } = useAuth()
  const location = useLocation()
  if (loading) return null
  // Zapamti traženu stranu da se posle prijave vratimo na nju
  const from = location.pathname + location.search + location.hash
  return user ? children : <Navigate to="/login" replace state={{ from }} />
}

export default function App() {
  // Promena jezika ponovo iscrtava celu aplikaciju (sve ispod App-a koristi t())
  useLang()
  return (
    <BrowserRouter>
      <AuthProvider>
        <Routes>
          <Route path="/" element={<PublicAds />} />
          <Route path="/oglas/:id" element={<AdDetail />} />
          <Route path="/uslovi-koriscenja" element={<TermsOfService />} />
          <Route path="/politika-privatnosti" element={<PrivacyPolicy />} />
          <Route path="/login" element={<GuestRoute><Login /></GuestRoute>} />
          <Route path="/register" element={<GuestRoute><Register /></GuestRoute>} />
          <Route path="/forgot-password" element={<GuestRoute><ForgotPassword /></GuestRoute>} />
          <Route path="/reset-password" element={<GuestRoute><ResetPassword /></GuestRoute>} />
          <Route path="/verify-email" element={<VerifyEmail />} />
          <Route path="/dashboard" element={<ProtectedRoute><Home /></ProtectedRoute>} />
          <Route path="/ads" element={<ProtectedRoute><Ads /></ProtectedRoute>} />
          <Route path="/ads/new" element={<ProtectedRoute><AdForm /></ProtectedRoute>} />
          <Route path="/ads/:id/edit" element={<ProtectedRoute><AdForm /></ProtectedRoute>} />
          <Route path="/ads/:id/pay" element={<ProtectedRoute><AdPayment /></ProtectedRoute>} />
          <Route path="/admin" element={<ProtectedRoute><AdminDashboard /></ProtectedRoute>} />
          <Route path="/admin/users/:id" element={<ProtectedRoute><AdminUserDetail /></ProtectedRoute>} />
          <Route path="*" element={<NotFound />} />
        </Routes>
        <InstallPrompt />
      </AuthProvider>
    </BrowserRouter>
  )
}
