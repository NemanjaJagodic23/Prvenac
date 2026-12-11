import React from 'react'
import ReactDOM from 'react-dom/client'
import App from './App'
import './index.css'

// In dev mode, remove a service worker left registered by earlier versions
// (it used to be enabled in dev mode too). In production vite-plugin-pwa registers it.
if (import.meta.env.DEV && 'serviceWorker' in navigator) {
  navigator.serviceWorker.getRegistrations().then(regs => regs.forEach(r => r.unregister()))
}

ReactDOM.createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <App />
  </React.StrictMode>
)
