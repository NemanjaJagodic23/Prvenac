// Srpska množina: forms = [jednina, 2–4, ostalo], npr. ['lokacija', 'lokacije', 'lokacija']
//   1, 21, 31…  (osim 11)        → forms[0]
//   2–4, 22–24… (osim 12–14)     → forms[1]
//   sve ostalo                   → forms[2]
export function pluralSr(n, [one, few, many]) {
  const abs = Math.abs(n)
  const mod10 = abs % 10
  const mod100 = abs % 100
  if (mod10 === 1 && mod100 !== 11) return one
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return few
  return many
}

// "1 oglas", "2 oglasa", "5 oglasa", "21 oglas"
export function countAds(n) {
  return `${n} ${pluralSr(n, ['oglas', 'oglasa', 'oglasa'])}`
}
