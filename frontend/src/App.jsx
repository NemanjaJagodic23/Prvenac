import { BrowserRouter, Navigate, Route, Routes, useLocation, useParams } from 'react-router-dom'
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

function LegacyListingRedirect() {
  const { id } = useParams()
  const { search } = useLocation()
  return <Navigate to={`/listing/${id}${search}`} replace />
}

function ProtectedRoute({ children }) {
  const { user, loading } = useAuth()
  const location = useLocation()
  if (loading) return null
  // Remember the requested page so we can return to it after login
  const from = location.pathname + location.search + location.hash
  return user ? children : <Navigate to="/login" replace state={{ from }} />
}

export default function App() {
  // Changing the language re-renders the whole app (everything below App uses t())
  useLang()
  return (
    <BrowserRouter>
      <AuthProvider>
        <Routes>
          <Route path="/" element={<PublicAds />} />
          <Route path="/listing/:id" element={<AdDetail />} />
          <Route path="/terms" element={<TermsOfService />} />
          <Route path="/privacy" element={<PrivacyPolicy />} />
          {/* Old Serbian URLs (links in emails already sent, bookmarks) */}
          <Route path="/oglas/:id" element={<LegacyListingRedirect />} />
          <Route path="/uslovi-koriscenja" element={<Navigate to="/terms" replace />} />
          <Route path="/politika-privatnosti" element={<Navigate to="/privacy" replace />} />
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
