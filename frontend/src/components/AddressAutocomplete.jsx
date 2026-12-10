import { useState, useEffect, useRef } from 'react'

// Vraća skraćenu adresu iz Nominatim rezultata: "Knez Mihailova 25" umesto pune lokacije
function formatShortAddress(item) {
  const a = item.address || {}
  const street = a.road || a.pedestrian || a.footway || a.path
  if (street) {
    return a.house_number ? `${street} ${a.house_number}` : street
  }
  // Fallback: naziv objekta ili prvi deo display_name
  return a.tourism || a.amenity || a.building || (item.display_name || '').split(',')[0]
}

// Koristi OpenStreetMap Nominatim za autocomplete adresa.
// Nominatim API: besplatan, bez API key-a, ograničen na 1 req/sec — koristimo debounce.
//
// Props:
//   value         — trenutna adresa (string)
//   onChange      — callback ({address, latitude, longitude})
//   city          — opciono, koristi se kao bias za pretragu (npr. "Beograd")
//   placeholder, hasError
export default function AddressAutocomplete({ value, onChange, city, placeholder = 'npr. Knez Mihailova 25', hasError = false }) {
  const [query, setQuery] = useState(value || '')
  const [suggestions, setSuggestions] = useState([])
  const [open, setOpen] = useState(false)
  const [loading, setLoading] = useState(false)
  const [highlighted, setHighlighted] = useState(0)
  const wrapRef = useRef(null)
  const debounceRef = useRef(null)

  useEffect(() => { setQuery(value || '') }, [value])

  // Klik van komponente
  useEffect(() => {
    function onClickOutside(e) {
      if (wrapRef.current && !wrapRef.current.contains(e.target)) {
        setOpen(false)
      }
    }
    document.addEventListener('mousedown', onClickOutside)
    return () => document.removeEventListener('mousedown', onClickOutside)
  }, [])

  // Debounced pretraga
  useEffect(() => {
    if (debounceRef.current) clearTimeout(debounceRef.current)
    if (!query || query.trim().length < 3) {
      setSuggestions([])
      return
    }

    debounceRef.current = setTimeout(async () => {
      setLoading(true)
      try {
        const searchQuery = city ? `${query}, ${city}` : query
        const url = `https://nominatim.openstreetmap.org/search?q=${encodeURIComponent(searchQuery)}&format=json&countrycodes=rs&limit=8&addressdetails=1`
        const res = await fetch(url, { headers: { 'Accept-Language': 'sr' } })
        const data = await res.json()
        setSuggestions(Array.isArray(data) ? data : [])
        setHighlighted(0)
      } catch {
        setSuggestions([])
      } finally {
        setLoading(false)
      }
    }, 600)

    return () => { if (debounceRef.current) clearTimeout(debounceRef.current) }
  }, [query, city])

  const select = (item) => {
    const formatted = formatShortAddress(item)
    setQuery(formatted)
    onChange({
      address:   formatted,
      latitude:  parseFloat(item.lat) || null,
      longitude: parseFloat(item.lon) || null,
    })
    setOpen(false)
  }

  const handleChange = (e) => {
    const v = e.target.value
    setQuery(v)
    setOpen(true)
    // Tekst se promenio — očisti koordinate dok korisnik ne odabere
    if (v !== value) {
      onChange({ address: v, latitude: null, longitude: null })
    }
  }

  return (
    <div ref={wrapRef} className="relative">
      <input
        type="text"
        value={query}
        onChange={handleChange}
        onFocus={() => query.trim().length >= 3 && setOpen(true)}
        onKeyDown={e => {
          if (e.key === 'ArrowDown') {
            e.preventDefault()
            setOpen(true)
            setHighlighted(h => Math.min(suggestions.length - 1, h + 1))
          } else if (e.key === 'ArrowUp') {
            e.preventDefault()
            setHighlighted(h => Math.max(0, h - 1))
          } else if (e.key === 'Enter') {
            if (open && suggestions[highlighted]) {
              e.preventDefault()
              select(suggestions[highlighted])
            }
          } else if (e.key === 'Escape') {
            setOpen(false)
          }
        }}
        placeholder={placeholder}
        className={`w-full pr-9 pl-3 py-2.5 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors ${
          hasError ? 'border-red-300 bg-red-50' : 'border-gray-200 focus:border-blue-400'
        }`}
      />
      {loading && (
        <div className="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 border-2 border-gray-300 border-t-blue-500 rounded-full animate-spin" />
      )}

      {open && suggestions.length > 0 && (
        <ul className="absolute z-50 top-full left-0 right-0 mt-1 max-h-72 overflow-y-auto bg-white border border-gray-200 rounded-xl shadow-lg">
          {suggestions.map((item, i) => {
            const short = formatShortAddress(item)
            const a = item.address || {}
            const cityPart = a.city || a.town || a.village || a.municipality
            return (
              <li
                key={item.place_id}
                onMouseDown={(e) => { e.preventDefault(); select(item) }}
                onMouseEnter={() => setHighlighted(i)}
                className={`px-3 py-2 cursor-pointer ${
                  i === highlighted ? 'bg-blue-50' : 'hover:bg-gray-50'
                }`}
              >
                <p className="text-sm text-gray-800">{short}</p>
                <p className="text-[11px] text-gray-400 truncate">
                  {[cityPart, a.country].filter(Boolean).join(', ')}
                </p>
              </li>
            )
          })}
        </ul>
      )}

      {open && !loading && suggestions.length === 0 && query.trim().length >= 3 && (
        <div className="absolute z-50 top-full left-0 right-0 mt-1 p-3 bg-white border border-gray-200 rounded-xl shadow-lg text-xs text-gray-400 text-center">
          Nema rezultata za "<strong className="text-gray-600">{query}</strong>"
        </div>
      )}
    </div>
  )
}
