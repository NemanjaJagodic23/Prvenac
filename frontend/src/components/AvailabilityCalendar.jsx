import { useState, useEffect, useCallback } from 'react'
import api from '../api/axios'
import { t } from '../i18n'

const DAYS = ['Ned', 'Pon', 'Uto', 'Sre', 'Čet', 'Pet', 'Sub']
const MONTHS = [
  'Januar','Februar','Mart','April','Maj','Jun',
  'Jul','Avgust','Septembar','Oktobar','Novembar','Decembar'
]

// Modovi:
//   readOnly=false + adId postoji + onToggle → vlasnik označava datum kao zauzet/slobodan (server)
//   readOnly=false + adId=null + pendingDates+setPendingDates → deferred mod (lokalno, pre kreiranja)
//   readOnly=true + onSelectDate → posetilac može da klikne datum za pregled cene
//   readOnly=true bez callback-a → samo prikaz
export default function AvailabilityCalendar({
  adId,
  readOnly = false,
  onToggle,
  selectedDate,
  onSelectDate,
  pendingDates,        // Set ili niz datuma — koristi se u deferred modu
  setPendingDates,     // setter za deferred mod
}) {
  const today = new Date()
  // Ako postoji selectedDate, otvori kalendar na taj mesec; inače trenutni
  const initialDate = selectedDate ? new Date(selectedDate) : today
  const [year, setYear]   = useState(initialDate.getFullYear())
  const [month, setMonth] = useState(initialDate.getMonth())
  const [bookedDates, setBookedDates] = useState(new Set())
  const [loading, setLoading] = useState(false)
  const [toggling, setToggling] = useState(null)

  const monthKey = `${year}-${String(month + 1).padStart(2, '0')}`
  const isDeferred = !readOnly && !adId && !!setPendingDates

  // U deferred modu — sinhronizuj sa pendingDates iz parenta
  useEffect(() => {
    if (isDeferred) {
      setBookedDates(new Set(Array.isArray(pendingDates) ? pendingDates : [...(pendingDates || [])]))
    }
  }, [isDeferred, pendingDates])

  const fetchCalendar = useCallback(async () => {
    if (!adId) return
    setLoading(true)
    try {
      // Vlasnik (izmena) čita svoje zauzete datume preko prijavljene rute — radi i dok oglas
      // nije javan. Javni /calendar vraća 404 za oglas koji nije javno vidljiv.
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
    // Selection mode (javni prikaz)
    if (readOnly && onSelectDate) {
      if (isBooked) return // ne može da bira zauzete datume
      onSelectDate(dateStr === selectedDate ? '' : dateStr)
      return
    }

    if (readOnly || toggling) return

    // Deferred mod (kreiranje oglasa, nema adId)
    if (isDeferred) {
      setPendingDates(prev => {
        const set = new Set(prev || [])
        set.has(dateStr) ? set.delete(dateStr) : set.add(dateStr)
        return [...set]
      })
      return
    }

    // Edit mode (vlasnik, postoji adId)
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

  // Ne dozvoli odlazak pre tekućeg meseca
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
          aria-label={t('Prethodni mesec')}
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
        <div className="h-32 flex items-center justify-center text-gray-300 text-sm">{t('Učitavanje...')}</div>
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
          <span className="text-xs text-gray-400">{t('Zauzeto')}</span>
        </div>
        <div className="flex items-center gap-1.5">
          <div className="w-3 h-3 rounded-sm bg-white border border-gray-200" />
          <span className="text-xs text-gray-400">{t('Slobodno')}</span>
        </div>
        {isSelectable && (
          <div className="flex items-center gap-1.5">
            <div className="w-3 h-3 rounded-sm bg-blue-600" />
            <span className="text-xs text-gray-400">{t('Odabran')}</span>
          </div>
        )}
        {!readOnly && (
          <span className="text-xs text-gray-300 ml-auto">{t('Kliknite na datum da ga označite')}</span>
        )}
        {isSelectable && (
          <span className="text-xs text-gray-300 ml-auto">{t('Kliknite da pogledate cenu')}</span>
        )}
      </div>
    </div>
  )
}
