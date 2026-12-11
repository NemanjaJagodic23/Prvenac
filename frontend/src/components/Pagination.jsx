import { t } from '../i18n'
// Generička paginacija — koristi se u admin tabelama
export default function Pagination({ meta, onPageChange }) {
  if (!meta || meta.last_page <= 1) return null

  const { current_page: page, last_page: last, total } = meta

  // Brojevi strana za prikaz (do 5 oko trenutne)
  const pages = []
  const start = Math.max(1, page - 2)
  const end   = Math.min(last, page + 2)
  for (let i = start; i <= end; i++) pages.push(i)

  return (
    <div className="flex items-center justify-between px-4 py-3 border-t border-gray-100 bg-gray-50">
      <p className="text-xs text-gray-500">
        {t('Strana')} <strong>{page}</strong> {t('od')} {last} · {total} {t('ukupno')}
      </p>
      <div className="flex items-center gap-1">
        <button
          disabled={page === 1}
          onClick={() => onPageChange(1)}
          className="px-2 py-1 text-xs rounded border border-gray-200 text-gray-500 hover:bg-white disabled:opacity-30 disabled:cursor-not-allowed transition-colors"
        >
          «
        </button>
        <button
          disabled={page === 1}
          onClick={() => onPageChange(page - 1)}
          className="px-3 py-1 text-xs rounded border border-gray-200 text-gray-500 hover:bg-white disabled:opacity-30 disabled:cursor-not-allowed transition-colors"
        >
          {t('‹ Prethodna')}
        </button>

        {start > 1 && <span className="px-1 text-xs text-gray-300">...</span>}

        {pages.map(p => (
          <button
            key={p}
            onClick={() => onPageChange(p)}
            className={`min-w-[28px] px-2 py-1 text-xs rounded border transition-colors ${
              p === page
                ? 'bg-blue-600 text-white border-blue-600 font-semibold'
                : 'border-gray-200 text-gray-600 hover:bg-white'
            }`}
          >
            {p}
          </button>
        ))}

        {end < last && <span className="px-1 text-xs text-gray-300">...</span>}

        <button
          disabled={page === last}
          onClick={() => onPageChange(page + 1)}
          className="px-3 py-1 text-xs rounded border border-gray-200 text-gray-500 hover:bg-white disabled:opacity-30 disabled:cursor-not-allowed transition-colors"
        >
          {t('Sledeća ›')}
        </button>
        <button
          disabled={page === last}
          onClick={() => onPageChange(last)}
          className="px-2 py-1 text-xs rounded border border-gray-200 text-gray-500 hover:bg-white disabled:opacity-30 disabled:cursor-not-allowed transition-colors"
        >
          »
        </button>
      </div>
    </div>
  )
}
