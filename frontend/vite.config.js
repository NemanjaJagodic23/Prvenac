import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig({
  plugins: [
    react(),
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['favicon.svg', 'apple-touch-icon.png', 'logo.svg', 'logo-mark.svg'],
      manifest: {
        name: 'Nađi salu — sale i bendovi za proslave',
        short_name: 'Nađi salu',
        description: 'Pronađi salu i bend za svadbu, rođendan, krštenje i privatne proslave.',
        theme_color: '#2563EB',
        background_color: '#ffffff',
        display: 'standalone',
        orientation: 'portrait-primary',
        scope: '/',
        start_url: '/',
        lang: 'sr',
        categories: ['lifestyle', 'business', 'travel'],
        icons: [
          {
            src: 'pwa-192x192.png',
            sizes: '192x192',
            type: 'image/png',
            purpose: 'any',
          },
          {
            src: 'pwa-512x512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'any',
          },
          {
            src: 'pwa-maskable-512x512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'maskable',
          },
        ],
        shortcuts: [
          {
            name: 'Pretraži sale',
            short_name: 'Sale',
            url: '/?type=venue',
            icons: [{ src: 'pwa-192x192.png', sizes: '192x192' }],
          },
          {
            name: 'Pretraži bendove',
            short_name: 'Bendovi',
            url: '/?type=band',
            icons: [{ src: 'pwa-192x192.png', sizes: '192x192' }],
          },
          {
            name: 'Moji oglasi',
            short_name: 'Oglasi',
            url: '/ads',
            icons: [{ src: 'pwa-192x192.png', sizes: '192x192' }],
          },
        ],
      },
      workbox: {
        globPatterns: ['**/*.{js,css,html,svg,png,ico,woff2}'],
        navigateFallbackDenylist: [/^\/api/, /^\/storage/],
        runtimeCaching: [
          // API zahtevi — uvek pokušaj mrežu, fallback na keš (kratkog roka)
          {
            urlPattern: /^https?:\/\/[^/]+\/api\/.*/,
            handler: 'NetworkFirst',
            options: {
              cacheName: 'api-cache',
              networkTimeoutSeconds: 5,
              expiration: {
                maxEntries: 100,
                maxAgeSeconds: 60 * 5, // 5 minuta
              },
              cacheableResponse: {
                statuses: [0, 200],
              },
            },
          },
          // Slike oglasa iz Laravel storage-a — keširaj agresivno
          {
            urlPattern: /^https?:\/\/[^/]+\/storage\/.*\.(?:png|jpg|jpeg|webp|gif|svg)$/,
            handler: 'CacheFirst',
            options: {
              cacheName: 'ad-images',
              expiration: {
                maxEntries: 200,
                maxAgeSeconds: 60 * 60 * 24 * 30, // 30 dana
              },
              cacheableResponse: {
                statuses: [0, 200],
              },
            },
          },
          // Spoljašnje fontove i CDN
          {
            urlPattern: /^https:\/\/fonts\.(googleapis|gstatic)\.com\/.*/,
            handler: 'CacheFirst',
            options: {
              cacheName: 'google-fonts',
              expiration: {
                maxEntries: 30,
                maxAgeSeconds: 60 * 60 * 24 * 365,
              },
              cacheableResponse: {
                statuses: [0, 200],
              },
            },
          },
        ],
      },
      devOptions: {
        // SW samo u produkcijskom buildu. U dev modu pada (nema precache fajlova) i
        // kešira API odgovore, pa izmene ne bi bile vidljive. Za testiranje PWA:
        // npm run build && npm run preview
        enabled: false,
      },
    }),
  ],
  server: {
    host: '0.0.0.0',
    port: 3000,
    // Dozvoli sve host header-e (Vite 5.4+ default je strogi allowlist)
    // Potrebno jer nginx proxy-uje na 'frontend:3000' iz Docker mreže
    allowedHosts: true,
    watch: {
      usePolling: true,
      interval: 1000,
    },
  },
})
