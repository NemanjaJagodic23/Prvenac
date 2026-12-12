import { COMPANY, COMPANY_FIELD_LABELS, MISSING } from '../constants/company'
import { t } from '../i18n'

// Shows the service provider's identification details (name, address, tax ID, registration number).
// Fields not yet filled in constants/company.js are clearly marked.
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
