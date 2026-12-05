/** The announcement id from an Expo route param, which may be a string or a one-item list. */
export function announcementId(value) {
  const raw = Array.isArray(value) ? value[0] : value
  const text = String(raw ?? '').trim()
  return /^\d+$/.test(text) ? text : ''
}
