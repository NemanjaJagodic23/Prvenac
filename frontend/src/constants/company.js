import { t } from '../i18n'
// Podaci o pružaocu usluge / rukovaocu podacima — koriste ih Uslovi korišćenja i Politika privatnosti.
//
// TODO(vlasnik): popuniti pre puštanja u rad. Dok je polje null, na stranama se prikazuje
// "[nije još popunjeno]". Ne upisivati izmišljene podatke.
export const COMPANY = {
  name:    null, // TODO: pun poslovni naziv (npr. naziv preduzetnika / pravnog lica iz APR-a)
  address: null, // TODO: adresa sedišta (ulica i broj, poštanski broj, mesto)
  pib:     null, // TODO: PIB (poreski identifikacioni broj, 9 cifara)
  mb:      null, // TODO: matični broj (MB, 8 cifara)

  // Već korišćeni kontakt e-mailovi
  email:        'info@nadjisalu.rs',
  privacyEmail: 'privacy@nadjisalu.rs',
}

export const COMPANY_FIELD_LABELS = {
  get name() { return t('Naziv') },
  get address() { return t('Adresa') },
  get pib() { return t('PIB') },
  get mb() { return t('Matični broj') },
}

export const MISSING = '[nije još popunjeno]'
