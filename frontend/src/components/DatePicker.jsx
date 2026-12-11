import { useRef } from 'react'
import { t, locale } from '../i18n'

// Custom date picker — hides the native "mm/dd/yyyy" placeholder
// and shows formatted text in the site language. Clicking opens the native calendar.
export default function DatePicker({
  value,
  onChange,
  placeholder = t('Pick a date'),
  min,
  max,
  className = '',
  size = 'md',
  showClear = true,
}) {
  const inputRef = useRef(null)

  const formatted = value
    ? new Date(value + 'T00:00:00').toLocaleDateString(locale(), {
        day: 'numeric', month: 'short', year: 'numeric'
      })
    : null

  const open = () => {
    if (!inputRef.current) return
    try {
      inputRef.current.showPicker?.()
    } catch (e) {
      inputRef.current.focus?.()
    }
  }

  const sizeCls = size === 'sm'
    ? 'px-2 py-1.5 text-xs'
    : 'px-3 py-2 text-sm'

  return (
    <div className={`relative ${className}`}>
      {/* Native date input — hidden; only used to show the picker and hold the value */}
      <input
        ref={inputRef}
        type="date"
        value={value || ''}
        min={min}
        max={max}
        onChange={e => onChange(e.target.value)}
        className="absolute top-0 left-0 w-0 h-0 opacity-0 pointer-events-none"
        tabIndex={-1}
        aria-hidden="true"
      />
      {/* Visible button with a custom display */}
      <button
        type="button"
        onClick={open}
        className={`w-full ${sizeCls} border border-gray-200 rounded-xl bg-white text-left flex items-center justify-between gap-2 hover:border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors cursor-pointer`}
      >
        <span className={formatted ? 'text-gray-900' : 'text-gray-400'}>
          {formatted || placeholder}
        </span>
        <span className="flex items-center gap-1.5 shrink-0">
          {value && showClear && (
            <span
              role="button"
              onClick={(e) => { e.stopPropagation(); onChange('') }}
              className="text-gray-300 hover:text-red-500 transition-colors px-1"
              title={t('Clear date')}
            >
              ✕
            </span>
          )}
          <svg className="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
              d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
          </svg>
        </span>
      </button>
    </div>
  )
}
