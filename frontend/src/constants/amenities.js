import { t } from '../i18n'
export const VENUE_AMENITIES = {
  food:            { get label() { return t('Hrana') },                 icon: '🍽️' },
  drinks:          { get label() { return t('Piće') },                  icon: '🥂' },
  music:           { get label() { return t('Muzika / DJ') },           icon: '🎵' },
  decoration:      { get label() { return t('Dekoracija') },            icon: '🌸' },
  photographer:    { get label() { return t('Fotograf') },              icon: '📸' },
  cake:            { get label() { return t('Torta') },                 icon: '🎂' },
  parking:         { get label() { return t('Parking') },               icon: '🅿️' },
  valet:           { get label() { return t('Valet parking') },         icon: '🚗' },
  waiters:         { get label() { return t('Konobari') },              icon: '🧑‍🍳' },
  bar:             { get label() { return t('Otvoreni bar') },          icon: '🍸' },
  sound_system:    { get label() { return t('Ozvučenje') },             icon: '🔊' },
  lighting:        { get label() { return t('Profesionalna rasveta') }, icon: '💡' },
  projector:       { get label() { return t('Projektor i platno') },    icon: '📽️' },
  wifi:            { get label() { return t('WiFi') },                  icon: '📶' },
  airconditioning: { get label() { return t('Klima') },                 icon: '❄️' },
  accommodation:   { get label() { return t('Smeštaj') },               icon: '🏨' },
  garden:          { get label() { return t('Bašta') },                 icon: '🌳' },
  kids_animator:   { get label() { return t('Animator za decu') },      icon: '🎈' },
  security:        { get label() { return t('Obezbeđenje') },           icon: '🛡️' },
}

export const BAND_AMENITIES = {
  live_vocal:          { get label() { return t('Vokal uživo') },           icon: '🎤' },
  dj_set:              { get label() { return t('DJ set') },                icon: '🎧' },
  mc:                  { get label() { return t('MC / Voditelj') },         icon: '🗣️' },
  sound_system:        { get label() { return t('Ozvučenje') },             icon: '🔊' },
  lighting:            { get label() { return t('Profesionalna rasveta') }, icon: '💡' },
  smoke_machine:       { get label() { return t('Mašina za dim') },         icon: '💨' },
  custom_playlist:     { get label() { return t('Playlista po želji') },    icon: '🎵' },
  serbian_repertoire:  { get label() { return t('Srpski repertoar') },      icon: '🇷🇸' },
  english_repertoire:  { get label() { return t('Engleski repertoar') },    icon: '🇬🇧' },
  folk_traditional:    { get label() { return t('Narodna / tradicija') },   icon: '🪗' },
  wedding_specialists: { get label() { return t('Specijalisti za svadbe') },icon: '💍' },
  jazz_swing:          { get label() { return t('Jazz / Swing') },          icon: '🎷' },
  rock_pop:            { get label() { return t('Rock / Pop') },            icon: '🎸' },
  own_equipment:       { get label() { return t('Sopstvena oprema') },      icon: '🎛️' },
  transport_included:  { get label() { return t('Transport uključen') },    icon: '🚐' },
}

// Sve kombinovano — za prikaz na karticama gde ne znamo tip
export const AMENITIES = { ...VENUE_AMENITIES, ...BAND_AMENITIES }

// Helper — vrati odgovarajući set po tipu
export function amenitiesForType(type) {
  return type === 'band' ? BAND_AMENITIES : VENUE_AMENITIES
}

// Helper — labela tipa oglasa
export const TYPE_LABELS = {
  get venue() { return t('Sala') },
  get band() { return t('Bend') },
}

export const TYPE_ICONS = {
  venue: '🏛',
  band:  '🎵',
}
