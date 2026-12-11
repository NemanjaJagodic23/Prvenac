import { useEffect, useRef } from 'react'
import { t } from '../i18n'

// Modal aplikacije za potvrdu radnje (umesto sistemskog dijaloga pregledača).
// open: da li je prikazan; onConfirm / onCancel: ishodi; danger: crveno dugme za destruktivne radnje.
export default function ConfirmDialog({
  open, title, message, confirmLabel = t('Potvrdi'), cancelLabel = t('Otkaži'),
  danger = false, busy = false, onConfirm, onCancel,
}) {
  const cancelRef = useRef(null)

  useEffect(() => {
    if (!open) return
    cancelRef.current?.focus()
    const onKey = (e) => { if (e.key === 'Escape' && !busy) onCancel() }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [open, busy, onCancel])

  if (!open) return null

  return (
    <div
      className="fixed inset-0 z-[1000] bg-black/40 flex items-end sm:items-center justify-center p-4"
      onClick={() => !busy && onCancel()}
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="confirm-dialog-title"
        className="w-full max-w-sm bg-white rounded-2xl shadow-xl p-5"
        onClick={e => e.stopPropagation()}
      >
        <h2 id="confirm-dialog-title" className="text-base font-bold text-gray-900">{title}</h2>
        {message && <p className="mt-2 text-sm text-gray-600 leading-relaxed whitespace-pre-line">{message}</p>}
        <div className="mt-5 flex gap-2 justify-end">
          <button
            ref={cancelRef}
            type="button"
            onClick={onCancel}
            disabled={busy}
            className="px-4 py-2 text-sm font-medium border border-gray-200 rounded-lg text-gray-600 hover:bg-gray-50 disabled:opacity-40"
          >
            {cancelLabel}
          </button>
          <button
            type="button"
            onClick={onConfirm}
            disabled={busy}
            className={`px-4 py-2 text-sm font-semibold rounded-lg text-white disabled:opacity-40 ${
              danger ? 'bg-red-600 hover:bg-red-700' : 'bg-blue-600 hover:bg-blue-700'
            }`}
          >
            {busy ? t('Sačekajte...') : confirmLabel}
          </button>
        </div>
      </div>
    </div>
  )
}
