// Serbian plural: forms = [singular, 2–4, other], e.g. ['lokacija', 'lokacije', 'lokacija']
//   1, 21, 31…  (except 11)      → forms[0]
//   2–4, 22–24… (except 12–14)   → forms[1]
//   everything else              → forms[2]
export function pluralSr(n, [one, few, many]) {
  const abs = Math.abs(n)
  const mod10 = abs % 10
  const mod100 = abs % 100
  if (mod10 === 1 && mod100 !== 11) return one
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return few
  return many
}
