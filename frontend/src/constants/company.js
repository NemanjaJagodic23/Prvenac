import { t } from '../i18n'
// Service provider / data controller details — used by the Terms of Service and the Privacy Policy.
//
// TODO(owner): fill in before going live. While a field is null, the pages show
// MISSING ("[not filled in yet]"). Do not enter made-up data.
export const COMPANY = {
  name:    null, // TODO: full business name (e.g. the sole trader / company name from the APR registry)
  address: null, // TODO: registered address (street and number, postcode, town)
  pib:     null, // TODO: PIB (tax identification number, 9 digits)
  mb:      null, // TODO: registration number (MB, 8 digits)

  // Contact emails already in use
  email:        'info@nadjisalu.rs',
  privacyEmail: 'privacy@nadjisalu.rs',
}

export const COMPANY_FIELD_LABELS = {
  get name() { return t('Name') },
  get address() { return t('Address') },
  get pib() { return t('Tax ID (PIB)') },
  get mb() { return t('Registration number') },
}

export const MISSING = '[not filled in yet]'
