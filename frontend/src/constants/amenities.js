export const VENUE_AMENITIES = {
  food:            { label: 'Hrana',                 icon: '🍽️' },
  drinks:          { label: 'Piće',                  icon: '🥂' },
  music:           { label: 'Muzika / DJ',           icon: '🎵' },
  decoration:      { label: 'Dekoracija',            icon: '🌸' },
  photographer:    { label: 'Fotograf',              icon: '📸' },
  cake:            { label: 'Torta',                 icon: '🎂' },
  parking:         { label: 'Parking',               icon: '🅿️' },
  valet:           { label: 'Valet parking',         icon: '🚗' },
  waiters:         { label: 'Konobari',              icon: '🧑‍🍳' },
  bar:             { label: 'Otvoreni bar',          icon: '🍸' },
  sound_system:    { label: 'Ozvučenje',             icon: '🔊' },
  lighting:        { label: 'Profesionalna rasveta', icon: '💡' },
  projector:       { label: 'Projektor i platno',    icon: '📽️' },
  wifi:            { label: 'WiFi',                  icon: '📶' },
  airconditioning: { label: 'Klima',                 icon: '❄️' },
  accommodation:   { label: 'Smeštaj',               icon: '🏨' },
  garden:          { label: 'Bašta',                 icon: '🌳' },
  kids_animator:   { label: 'Animator za decu',      icon: '🎈' },
  security:        { label: 'Obezbeđenje',           icon: '🛡️' },
}

export const BAND_AMENITIES = {
  live_vocal:          { label: 'Vokal uživo',           icon: '🎤' },
  dj_set:              { label: 'DJ set',                icon: '🎧' },
  mc:                  { label: 'MC / Voditelj',         icon: '🗣️' },
  sound_system:        { label: 'Ozvučenje',             icon: '🔊' },
  lighting:            { label: 'Profesionalna rasveta', icon: '💡' },
  smoke_machine:       { label: 'Mašina za dim',         icon: '💨' },
  custom_playlist:     { label: 'Playlista po želji',    icon: '🎵' },
  serbian_repertoire:  { label: 'Srpski repertoar',      icon: '🇷🇸' },
  english_repertoire:  { label: 'Engleski repertoar',    icon: '🇬🇧' },
  folk_traditional:    { label: 'Narodna / tradicija',   icon: '🪗' },
  wedding_specialists: { label: 'Specijalisti za svadbe',icon: '💍' },
  jazz_swing:          { label: 'Jazz / Swing',          icon: '🎷' },
  rock_pop:            { label: 'Rock / Pop',            icon: '🎸' },
  own_equipment:       { label: 'Sopstvena oprema',      icon: '🎛️' },
  transport_included:  { label: 'Transport uključen',    icon: '🚐' },
}

// Sve kombinovano — za prikaz na karticama gde ne znamo tip
export const AMENITIES = { ...VENUE_AMENITIES, ...BAND_AMENITIES }

// Helper — vrati odgovarajući set po tipu
export function amenitiesForType(type) {
  return type === 'band' ? BAND_AMENITIES : VENUE_AMENITIES
}

// Helper — labela tipa oglasa
export const TYPE_LABELS = {
  venue: 'Sala',
  band:  'Bend',
}

export const TYPE_ICONS = {
  venue: '🏛',
  band:  '🎵',
}
