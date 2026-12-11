import { useState, useEffect, useRef } from 'react'
import api from '../api/axios'
import { t } from '../i18n'

// Returns a short address from a Nominatim result: "Knez Mihailova 25" instead of the full location
function formatShortAddress(item) {
  const a = item.address || {}
  const street = a.road || a.pedestrian || a.footway || a.path
  if (street) {
    return a.house_number ? `${street} ${a.house_number}` : street
  }
  // Fallback: the place name or the first part of display_name
  return a.tourism || a.amenity || a.building || (item.display_name || '').split(',')[0]
}

// Per-session result cache — the same query is not sent again
const cache = new Map()

// Address search (OpenStreetMap Nominatim through the backend /api/geocode).
// Nominatim's policy does not allow autocomplete on every keystroke: the search runs
// on the "Pronađi" button or Enter; the backend identifies the application, limits it to
// 1 request per second and caches the results.
//
// Props:
//   value         — current address (string)
//   onChange      — callback ({address, latitude, longitude})
//   city          — optional, appended to the query (e.g. "Beograd")
//   placeholder, hasError
export default function AddressAutocomplete({ value, onChange, city, placeholder = t('e.g. Knez Mihailova 25'), hasError = false }) {
  const [query, setQuery] = useState(value || '')
  const [suggestions, setSuggestions] = useState([])
  const [open, setOpen] = useState(false)
  const [loading, setLoading] = useState(false)
  const [searched, setSearched] = useState('')
  const [searchError, setSearchError] = useState('')
  const [highlighted, setHighlighted] = useState(0)
  const wrapRef = useRef(null)

  useEffect(() => { setQuery(value || '') }, [value])

  // Click outside the component
  useEffect(() => {
    function onClickOutside(e) {
      if (wrapRef.current && !wrapRef.current.contains(e.target)) {
        setOpen(false)
      }
    }
    document.addEventListener('mousedown', onClickOutside)
    return () => document.removeEventListener('mousedown', onClickOutside)
  }, [])

  const search = async () => {
    const q = query.trim()
    if (q.length < 3 || loading) return
    const key = `${q}|${city || ''}`.toLowerCase()
    setSearchError('')
    setOpen(true)
    setSearched(q)
    setHighlighted(0)

    if (cache.has(key)) {
      setSuggestions(cache.get(key))
      return
    }

    setLoading(true)
    try {
      const res = await api.get('/api/geocode', { params: { q, city: city || undefined } })
      const results = Array.isArray(res.data.results) ? res.data.results : []
      cache.set(key, results)
      setSuggestions(results)
    } catch (err) {
      setSuggestions([])
      setSearchError(err.response?.data?.message || t('Address search failed. Please try again.'))
    } finally {
      setLoading(false)
    }
  }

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
    setOpen(false)
    // The text changed — clear the coordinates until the user picks an address from the list
    if (v !== value) {
      onChange({ address: v, latitude: null, longitude: null })
    }
  }

  return (
    <div ref={wrapRef} className="relative">
      <div className="flex gap-2">
        <input
          type="text"
          value={query}
          onChange={handleChange}
          onKeyDown={e => {
            if (e.key === 'ArrowDown') {
              e.preventDefault()
              setHighlighted(h => Math.min(suggestions.length - 1, h + 1))
            } else if (e.key === 'ArrowUp') {
              e.preventDefault()
              setHighlighted(h => Math.max(0, h - 1))
            } else if (e.key === 'Enter') {
              e.preventDefault()
              if (open && suggestions[highlighted] && searched === query.trim()) select(suggestions[highlighted])
              else search()
            } else if (e.key === 'Escape') {
              setOpen(false)
            }
          }}
          placeholder={placeholder}
          className={`flex-1 min-w-0 px-3 py-2.5 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors ${
            hasError ? 'border-red-300 bg-red-50' : 'border-gray-200 focus:border-blue-400'
          }`}
        />
        <button
          type="button"
          onClick={search}
          disabled={loading || query.trim().length < 3}
          className="shrink-0 px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
        >
          {loading ? t('Searching…') : t('Find')}
        </button>
      </div>

      {open && suggestions.length > 0 && (
        <ul className="absolute z-50 top-full left-0 right-0 mt-1 max-h-72 overflow-y-auto bg-white border border-gray-200 rounded-xl shadow-lg">
          {suggestions.map((item, i) => {
            const short = formatShortAddress(item)
            const a = item.address || {}
            const cityPart = a.city || a.town || a.village || a.municipality
            return (
              <li
                key={item.place_id ?? i}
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

      {open && !loading && (searchError || (suggestions.length === 0 && searched)) && (
        <div className="absolute z-50 top-full left-0 right-0 mt-1 p-3 bg-white border border-gray-200 rounded-xl shadow-lg text-xs text-gray-400 text-center">
          {searchError || <>{t('No results for')} „<strong className="text-gray-600">{searched}</strong>“</>}
        </div>
      )}
    </div>
  )
}
