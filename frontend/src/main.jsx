import React from 'react'
import ReactDOM from 'react-dom/client'
import App from './App'
import './index.css'

// U dev modu ukloni service worker koji je ostao registrovan iz ranijih verzija
// (ranije je bio uključen i u dev modu). U produkciji ga registruje vite-plugin-pwa.
if (import.meta.env.DEV && 'serviceWorker' in navigator) {
  navigator.serviceWorker.getRegistrations().then(regs => regs.forEach(r => r.unregister()))
}

ReactDOM.createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <App />
  </React.StrictMode>
)
