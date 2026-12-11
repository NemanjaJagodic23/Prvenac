import { t } from '../i18n'
export const VENUE_AMENITIES = {
  food:            { get label() { return t('Food') },                 icon: '🍽️' },
  drinks:          { get label() { return t('Drinks') },                  icon: '🥂' },
  music:           { get label() { return t('Music / DJ') },           icon: '🎵' },
  decoration:      { get label() { return t('Decoration') },            icon: '🌸' },
  photographer:    { get label() { return t('Photographer') },              icon: '📸' },
  cake:            { get label() { return t('Cake') },                 icon: '🎂' },
  parking:         { get label() { return t('Parking') },               icon: '🅿️' },
  valet:           { get label() { return t('Valet parking') },         icon: '🚗' },
  waiters:         { get label() { return t('Waiters') },              icon: '🧑‍🍳' },
  bar:             { get label() { return t('Open bar') },          icon: '🍸' },
  sound_system:    { get label() { return t('Sound system') },             icon: '🔊' },
  lighting:        { get label() { return t('Professional lighting') }, icon: '💡' },
  projector:       { get label() { return t('Projector and screen') },    icon: '📽️' },
  wifi:            { get label() { return t('Wi-Fi') },                  icon: '📶' },
  airconditioning: { get label() { return t('Air conditioning') },                 icon: '❄️' },
  accommodation:   { get label() { return t('Accommodation') },               icon: '🏨' },
  garden:          { get label() { return t('Garden') },                 icon: '🌳' },
  kids_animator:   { get label() { return t("Children's entertainer") },      icon: '🎈' },
  security:        { get label() { return t('Security') },           icon: '🛡️' },
}

export const BAND_AMENITIES = {
  live_vocal:          { get label() { return t('Live vocals') },           icon: '🎤' },
  dj_set:              { get label() { return t('DJ set') },                icon: '🎧' },
  mc:                  { get label() { return t('MC / Host') },         icon: '🗣️' },
  sound_system:        { get label() { return t('Sound system') },             icon: '🔊' },
  lighting:            { get label() { return t('Professional lighting') }, icon: '💡' },
  smoke_machine:       { get label() { return t('Smoke machine') },         icon: '💨' },
  custom_playlist:     { get label() { return t('Custom playlist') },    icon: '🎵' },
  serbian_repertoire:  { get label() { return t('Serbian repertoire') },      icon: '🇷🇸' },
  english_repertoire:  { get label() { return t('English repertoire') },    icon: '🇬🇧' },
  folk_traditional:    { get label() { return t('Folk / traditional') },   icon: '🪗' },
  wedding_specialists: { get label() { return t('Wedding specialists') },icon: '💍' },
  jazz_swing:          { get label() { return t('Jazz / Swing') },          icon: '🎷' },
  rock_pop:            { get label() { return t('Rock / Pop') },            icon: '🎸' },
  own_equipment:       { get label() { return t('Own equipment') },      icon: '🎛️' },
  transport_included:  { get label() { return t('Transport included') },    icon: '🚐' },
}

// Everything combined — for cards where the type is unknown
export const AMENITIES = { ...VENUE_AMENITIES, ...BAND_AMENITIES }

// Helper — return the matching set for the type
export function amenitiesForType(type) {
  return type === 'band' ? BAND_AMENITIES : VENUE_AMENITIES
}

// Helper — ad type label
export const TYPE_LABELS = {
  get venue() { return t('Venue') },
  get band() { return t('Band') },
}

export const TYPE_ICONS = {
  venue: '🏛',
  band:  '🎵',
}
