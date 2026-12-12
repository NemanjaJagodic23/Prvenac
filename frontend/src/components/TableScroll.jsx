import { t } from '../i18n'
// Wrapper for wide tables: on a narrow screen the table scrolls sideways inside
// itself (the page does not), with a visible hint that there are more columns.
export default function TableScroll({ children }) {
  return (
    <>
      <p className="sm:hidden px-4 pt-2 text-[11px] text-gray-400">{t('↔ Swipe the table sideways to see more columns')}</p>
      <div className="overflow-x-auto">
        {children}
      </div>
    </>
  )
}
