import { useState, useEffect, useMemo, useRef } from 'react'
import { useCities } from '../hooks/useCities'
import { t } from '../i18n'

// Strips Serbian diacritics for comparison (š → s, č → c, etc.)
function normalize(s) {
  return s
    .toLowerCase()
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
}

export default function CityAutocomplete({
  value,
  onChange,
  placeholder = t('Search for a city...'),
  className = '',
  hasError = false,
  required = false,
}) {
  const cities = useCities()
  const [query, setQuery] = useState(value || '')
  const [open, setOpen] = useState(false)
  const [highlighted, setHighlighted] = useState(0)
  const wrapRef = useRef(null)

  // Sync from outside
  useEffect(() => {
    setQuery(value || '')
  }, [value])

  // Click outside the component — close
  useEffect(() => {
    function onClick(e) {
      if (wrapRef.current && !wrapRef.current.contains(e.target)) {
        setOpen(false)
        // If the input is not a valid city — restore the previous valid value
        if (query && !cities.includes(query)) {
          setQuery(value || '')
        }
      }
    }
    document.addEventListener('mousedown', onClick)
    return () => document.removeEventListener('mousedown', onClick)
  }, [query, value, cities])

  const filtered = useMemo(() => {
    const q = normalize(query.trim())
    if (!q) return cities.slice(0, 30)
    const matches = cities.filter(c => normalize(c).includes(q))
    // Priority: those starting with the query first, then the rest
    matches.sort((a, b) => {
      const an = normalize(a).startsWith(q) ? 0 : 1
      const bn = normalize(b).startsWith(q) ? 0 : 1
      return an - bn
    })
    return matches.slice(0, 30)
  }, [cities, query])

  const select = (city) => {
    setQuery(city)
    onChange(city)
    setOpen(false)
  }

  const clear = () => {
    setQuery('')
    onChange('')
    setOpen(false)
  }

  return (
    <div ref={wrapRef} className="relative">
      <div className="relative">
        <input
          type="text"
          value={query}
          onChange={e => {
            setQuery(e.target.value)
            setOpen(true)
            setHighlighted(0)
            // While the text is being changed, the parent's value is no longer reliable — clear it until a city is picked
            if (value && e.target.value !== value) onChange('')
          }}
          onFocus={() => { setOpen(true); setHighlighted(0) }}
          onKeyDown={e => {
            if (e.key === 'ArrowDown') {
              e.preventDefault()
              setOpen(true)
              setHighlighted(h => Math.min(filtered.length - 1, h + 1))
            } else if (e.key === 'ArrowUp') {
              e.preventDefault()
              setHighlighted(h => Math.max(0, h - 1))
            } else if (e.key === 'Enter') {
              e.preventDefault()
              if (filtered[highlighted]) select(filtered[highlighted])
            } else if (e.key === 'Escape') {
              setOpen(false)
            }
          }}
          placeholder={placeholder}
          required={required}
          className={`w-full pr-9 pl-3 py-2.5 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors ${
            hasError ? 'border-red-300 bg-red-50' : 'border-gray-200 focus:border-blue-400'
          } ${className}`}
        />
        {query && (
          <button
            type="button"
            onClick={clear}
            className="absolute right-2 top-1/2 -translate-y-1/2 w-6 h-6 flex items-center justify-center text-gray-400 hover:text-red-500 rounded-full hover:bg-gray-100 transition-colors"
          >
            ✕
          </button>
        )}
      </div>

      {open && filtered.length > 0 && (
        <ul className="absolute z-50 top-full left-0 right-0 mt-1 max-h-72 overflow-y-auto bg-white border border-gray-200 rounded-xl shadow-lg">
          {filtered.map((city, i) => (
            <li
              key={city}
              onMouseDown={(e) => { e.preventDefault(); select(city) }}
              onMouseEnter={() => setHighlighted(i)}
              className={`px-3 py-2 text-sm cursor-pointer ${
                i === highlighted ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50'
              }`}
            >
              {city}
            </li>
          ))}
        </ul>
      )}

      {open && filtered.length === 0 && query && (
        <div className="absolute z-50 top-full left-0 right-0 mt-1 p-3 bg-white border border-gray-200 rounded-xl shadow-lg text-xs text-gray-400 text-center">
          {t('No city matches')} „<strong className="text-gray-600">{query}</strong>“
        </div>
      )}
    </div>
  )
}
