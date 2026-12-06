/** English ordinal for a day of the month: 1st, 2nd, 3rd, 4th … 11th, 12th, 13th, 21st. */
export function ordinal(day) {
  const n = Number(day)
  if (!Number.isFinite(n)) return String(day ?? '')
  const mod100 = n % 100
  if (mod100 >= 11 && mod100 <= 13) return `${n}th`
  const suffix = { 1: 'st', 2: 'nd', 3: 'rd' }[n % 10] || 'th'
  return `${n}${suffix}`
}

/** Values for the deadline copy: English uses {{ordinal}}, Gujarati and Hindi use {{day}}. */
export function dayWords(day) {
  return { day, ordinal: ordinal(day) }
}
