import { COMPANY, COMPANY_FIELD_LABELS, MISSING } from '../constants/company'
import { t } from '../i18n'

// Prikaz identifikacionih podataka pružaoca usluge (naziv, adresa, PIB, MB).
// Polja koja još nisu popunjena u constants/company.js jasno su označena.
export default function CompanyDetails() {
  return (
    <>
      {Object.entries(COMPANY_FIELD_LABELS).map(([key, label], i) => (
        <span key={key}>
          {i > 0 && <br />}
          {label}: {COMPANY[key]
            ? <strong>{COMPANY[key]}</strong>
            : <em className="text-amber-700">{t(MISSING)}</em>}
        </span>
      ))}
    </>
  )
}
