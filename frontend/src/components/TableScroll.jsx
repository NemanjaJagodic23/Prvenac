import { t } from '../i18n'
// Omotač za široke tabele: na uskom ekranu tabela se skroluje bočno unutar
// sebe (strana ne), uz vidljiv nagoveštaj da ima još kolona.
export default function TableScroll({ children }) {
  return (
    <>
      <p className="sm:hidden px-4 pt-2 text-[11px] text-gray-400">{t('↔ Prevucite tabelu bočno za ostale kolone')}</p>
      <div className="overflow-x-auto">
        {children}
      </div>
    </>
  )
}
