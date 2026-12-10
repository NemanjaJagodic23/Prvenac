import { useEffect } from 'react'
import { MapContainer, TileLayer, Marker, Popup, useMap } from 'react-leaflet'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'

// Fix za Leaflet default ikone (Vite ne resolvuje slike default-no)
import iconUrl       from 'leaflet/dist/images/marker-icon.png'
import iconRetinaUrl from 'leaflet/dist/images/marker-icon-2x.png'
import shadowUrl     from 'leaflet/dist/images/marker-shadow.png'

const DefaultIcon = L.icon({
  iconUrl, iconRetinaUrl, shadowUrl,
  iconSize:    [25, 41],
  iconAnchor:  [12, 41],
  popupAnchor: [1, -34],
  shadowSize:  [41, 41],
})
L.Marker.prototype.options.icon = DefaultIcon

// Sponzorisana ikona — žuto/zlatno
const SponsoredIcon = L.divIcon({
  className: 'sponsored-marker',
  html: `<div style="background:#f59e0b;border:2px solid #fff;width:28px;height:28px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);box-shadow:0 2px 6px rgba(0,0,0,0.3);display:flex;align-items:center;justify-content:center"><span style="transform:rotate(45deg);font-size:14px">⭐</span></div>`,
  iconSize:   [28, 28],
  iconAnchor: [14, 28],
  popupAnchor:[0, -28],
})

// Auto-fit mape na sve markere
function FitBounds({ ads }) {
  const map = useMap()
  useEffect(() => {
    const valid = ads.filter(a => a.latitude && a.longitude)
    if (valid.length === 0) return
    if (valid.length === 1) {
      map.setView([valid[0].latitude, valid[0].longitude], 13)
    } else {
      const bounds = L.latLngBounds(valid.map(a => [a.latitude, a.longitude]))
      map.fitBounds(bounds, { padding: [40, 40] })
    }
  }, [ads, map])
  return null
}

export default function MapModal({ ads, onClose, onOpenAd }) {
  const valid = ads.filter(a => a.latitude && a.longitude)

  // Default centar = Beograd
  const defaultCenter = [44.7866, 20.4489]

  // Onemogući scroll iza modala
  useEffect(() => {
    const original = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => { document.body.style.overflow = original }
  }, [])

  return (
    <div className="fixed inset-0 z-[100] bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-6xl h-[90vh] flex flex-col overflow-hidden">
        {/* Header */}
        <div className="flex items-center justify-between px-5 py-3 border-b border-gray-100">
          <div>
            <h2 className="text-base font-bold text-gray-900">Sale na mapi</h2>
            <p className="text-xs text-gray-400">
              {valid.length} {valid.length === 1 ? 'lokacija' : 'lokacija'}
              {valid.length < ads.length && (
                <span className="text-gray-300"> · {ads.length - valid.length} bez koordinata</span>
              )}
            </p>
          </div>
          <button
            onClick={onClose}
            className="w-9 h-9 flex items-center justify-center rounded-lg hover:bg-gray-100 text-gray-500 transition-colors text-lg"
          >
            ✕
          </button>
        </div>

        {/* Mapa */}
        <div className="flex-1 relative">
          {valid.length === 0 ? (
            <div className="absolute inset-0 flex items-center justify-center bg-gray-50">
              <p className="text-gray-400 text-sm">Nema sala sa koordinatama za prikaz.</p>
            </div>
          ) : (
            <MapContainer
              center={defaultCenter}
              zoom={7}
              scrollWheelZoom={true}
              style={{ height: '100%', width: '100%' }}
            >
              <TileLayer
                attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
              />
              <FitBounds ads={valid} />

              {valid.map(ad => {
                const thumb = (ad.media || []).find(m => m.type === 'image')?.url
                return (
                  <Marker
                    key={ad.id}
                    position={[ad.latitude, ad.longitude]}
                    icon={ad.is_sponsored ? SponsoredIcon : DefaultIcon}
                  >
                    <Popup maxWidth={260}>
                      <div className="-m-1">
                        {thumb && (
                          <img src={thumb} alt={ad.title}
                            className="w-full h-28 object-cover rounded-md mb-2" />
                        )}
                        <div className="flex items-center gap-1.5 mb-0.5">
                          {ad.is_sponsored && (
                            <span className="text-[9px] px-1.5 py-0.5 bg-amber-500 text-white rounded-full font-bold uppercase tracking-wide">
                              ⭐ Sponzorisano
                            </span>
                          )}
                        </div>
                        <p className="font-semibold text-gray-900 text-sm leading-tight">{ad.title}</p>
                        {ad.address && (
                          <p className="text-[11px] text-gray-500 mt-0.5">{ad.address}, {ad.location}</p>
                        )}
                        <button
                          onClick={() => onOpenAd?.(ad.id)}
                          className="mt-2 w-full py-1.5 bg-blue-600 text-white rounded-md text-xs font-semibold hover:bg-blue-700 transition-colors"
                        >
                          Pogledaj detalje →
                        </button>
                      </div>
                    </Popup>
                  </Marker>
                )
              })}
            </MapContainer>
          )}
        </div>
      </div>
    </div>
  )
}
