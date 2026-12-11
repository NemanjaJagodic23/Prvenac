import { useState, useEffect, useCallback } from 'react'
import api from '../api/axios'
import { t } from '../i18n'

const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const MONTHS = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
]

// Modes:
//   readOnly=false + adId exists + onToggle → the owner marks a date as booked/available (server)
//   readOnly=false + adId=null + pendingDates+setPendingDates → deferred mode (local, before the ad is created)
//   readOnly=true + onSelectDate → a visitor can click a date to see the price
//   readOnly=true without a callback → display only
export default function AvailabilityCalendar({
  adId,
  readOnly = false,
  onToggle,
  selectedDate,
  onSelectDate,
  pendingDates,        // Set or array of dates — used in deferred mode
  setPendingDates,     // setter for deferred mode
}) {
  const today = new Date()
  // If selectedDate exists, open the calendar on that month; otherwise the current one
  const initialDate = selectedDate ? new Date(selectedDate) : today
  const [year, setYear]   = useState(initialDate.getFullYear())
  const [month, setMonth] = useState(initialDate.getMonth())
  const [bookedDates, setBookedDates] = useState(new Set())
  const [loading, setLoading] = useState(false)
  const [toggling, setToggling] = useState(null)

  const monthKey = `${year}-${String(month + 1).padStart(2, '0')}`
  const isDeferred = !readOnly && !adId && !!setPendingDates

  // In deferred mode — sync with pendingDates from the parent
  useEffect(() => {
    if (isDeferred) {
      setBookedDates(new Set(Array.isArray(pendingDates) ? pendingDates : [...(pendingDates || [])]))
    }
  }, [isDeferred, pendingDates])

  const fetchCalendar = useCallback(async () => {
    if (!adId) return
    setLoading(true)
    try {
      // The owner (editing) reads their booked dates through the authenticated route — it works even while the ad
      // is not public. The public /calendar returns 404 for an ad that is not publicly visible.
      let data
      if (!readOnly) {
        data = (await api.get(`/api/ads/${adId}/bookings`, { params: { month: monthKey } })).data
      } else {
        const res = await fetch(`/api/ads/${adId}/calendar?month=${monthKey}`)
        data = res.ok ? await res.json() : {}
      }
      setBookedDates(new Set(data.booked_dates || []))
    } catch {
      setBookedDates(new Set())
    } finally {
      setLoading(false)
    }
  }, [adId, monthKey, readOnly])

  useEffect(() => {
    if (!isDeferred) fetchCalendar()
  }, [fetchCalendar, isDeferred])

  const handleDayClick = async (dateStr, isBooked) => {
    // Selection mode (public view)
    if (readOnly && onSelectDate) {
      if (isBooked) return // booked dates cannot be selected
      onSelectDate(dateStr === selectedDate ? '' : dateStr)
      return
    }

    if (readOnly || toggling) return

    // Deferred mode (creating an ad, no adId)
    if (isDeferred) {
      setPendingDates(prev => {
        const set = new Set(prev || [])
        set.has(dateStr) ? set.delete(dateStr) : set.add(dateStr)
        return [...set]
      })
      return
    }

    // Edit mode (owner, adId exists)
    setToggling(dateStr)
    try {
      if (onToggle) {
        await onToggle(dateStr, bookedDates.has(dateStr))
      }
      setBookedDates(prev => {
        const next = new Set(prev)
        next.has(dateStr) ? next.delete(dateStr) : next.add(dateStr)
        return next
      })
    } finally {
      setToggling(null)
    }
  }

  // Do not allow going before the current month
  const atCurrentMonth = year < today.getFullYear()
    || (year === today.getFullYear() && month <= today.getMonth())

  const prevMonth = () => {
    if (atCurrentMonth) return
    if (month === 0) { setMonth(11); setYear(y => y - 1) }
    else setMonth(m => m - 1)
  }

  const nextMonth = () => {
    if (month === 11) { setMonth(0); setYear(y => y + 1) }
    else setMonth(m => m + 1)
  }

  const firstDayOfMonth = new Date(year, month, 1).getDay()
  const daysInMonth = new Date(year, month + 1, 0).getDate()
  const cells = []

  for (let i = 0; i < firstDayOfMonth; i++) cells.push(null)
  for (let d = 1; d <= daysInMonth; d++) cells.push(d)

  const todayStr = today.toISOString().slice(0, 10)
  const isSelectable = readOnly && !!onSelectDate

  return (
    <div className="bg-white rounded-2xl border border-gray-100 p-5">
      {/* Header */}
      <div className="flex items-center justify-between mb-4">
        <button
          type="button"
          onClick={prevMonth}
          disabled={atCurrentMonth}
          aria-label={t('Previous month')}
          className="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 text-gray-500 transition-colors disabled:opacity-30 disabled:cursor-not-allowed disabled:hover:bg-transparent"
        >
          ‹
        </button>
        <span className="text-sm font-semibold text-gray-800">
          {t(MONTHS[month])} {year}
        </span>
        <button
          type="button"
          onClick={nextMonth}
          className="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 text-gray-500 transition-colors"
        >
          ›
        </button>
      </div>

      {/* Day names */}
      <div className="grid grid-cols-7 mb-1">
        {DAYS.map((d) => (
          <div key={d} className="text-center text-xs text-gray-400 font-medium py-1">{t(d)}</div>
        ))}
      </div>

      {/* Days grid */}
      {loading ? (
        <div className="h-32 flex items-center justify-center text-gray-300 text-sm">{t('Loading...')}</div>
      ) : (
        <div className="grid grid-cols-7 gap-0.5">
          {cells.map((day, i) => {
            if (!day) return <div key={`e-${i}`} />

            const dateStr = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`
            const isBooked = bookedDates.has(dateStr)
            const isToday = dateStr === todayStr
            const isPast = dateStr < todayStr
            const isToggling = toggling === dateStr
            const isSelected = isSelectable && dateStr === selectedDate
            const clickable = (!readOnly && !isPast) || (isSelectable && !isPast && !isBooked)

            return (
              <button
                key={dateStr}
                type="button"
                onClick={() => clickable && handleDayClick(dateStr, isBooked)}
                disabled={!clickable || isToggling}
                className={`
                  aspect-square flex items-center justify-center text-xs rounded-lg font-medium transition-all
                  ${isSelected
                    ? 'bg-blue-600 text-white shadow-md scale-105'
                    : isBooked
                    ? 'bg-red-100 text-red-600'
                    : isPast
                    ? 'text-gray-200 cursor-default'
                    : clickable
                    ? 'text-gray-700 hover:bg-blue-50 cursor-pointer'
                    : 'text-gray-700'
                  }
                  ${isToday && !isBooked && !isSelected ? 'ring-2 ring-blue-400 ring-offset-1' : ''}
                  ${isToggling ? 'opacity-50' : ''}
                `}
              >
                {day}
              </button>
            )
          })}
        </div>
      )}

      {/* Legend */}
      <div className="flex items-center gap-3 mt-4 pt-3 border-t border-gray-50 flex-wrap">
        <div className="flex items-center gap-1.5">
          <div className="w-3 h-3 rounded-sm bg-red-100" />
          <span className="text-xs text-gray-400">{t('Booked')}</span>
        </div>
        <div className="flex items-center gap-1.5">
          <div className="w-3 h-3 rounded-sm bg-white border border-gray-200" />
          <span className="text-xs text-gray-400">{t('Available')}</span>
        </div>
        {isSelectable && (
          <div className="flex items-center gap-1.5">
            <div className="w-3 h-3 rounded-sm bg-blue-600" />
            <span className="text-xs text-gray-400">{t('Selected')}</span>
          </div>
        )}
        {!readOnly && (
          <span className="text-xs text-gray-300 ml-auto">{t('Click a date to mark it')}</span>
        )}
        {isSelectable && (
          <span className="text-xs text-gray-300 ml-auto">{t('Click to see the price')}</span>
        )}
      </div>
    </div>
  )
}
