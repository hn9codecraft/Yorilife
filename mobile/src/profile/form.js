/** Pure helpers for the Profile screen (kept out of the screen so they can be unit tested). */

export const PROFILE_FIELDS = ['firstName', 'lastName', 'phone', 'email']

/** Full designation title from the API, falling back to the stored code. */
export function designationFullName(profile) {
  const full = String(profile?.designationName || '').trim()
  if (full) return full
  return String(profile?.designation || '').trim()
}

/** "Kiran Patel (ABM-YE26)" on the first line, designation on the second. */
export function profileHeading(profile, fallbackName = '') {
  const name = String(profile?.name || fallbackName || '').trim()
  const code = String(profile?.employeeCode || '').trim()
  return {
    name,
    code,
    title: code ? `${name} (${code})` : name,
    subtitle: designationFullName(profile),
  }
}

/**
 * Form values: the current ERP values, overlaid with what a still-waiting
 * request asked for, so the employee sees (and can edit again) their request.
 */
export function formFromProfile(profile, pending) {
  const asked = pending && typeof pending.fields === 'object' && pending.fields ? pending.fields : {}
  const out = {}
  for (const key of PROFILE_FIELDS) {
    const value = Object.prototype.hasOwnProperty.call(asked, key) ? asked[key] : profile?.[key]
    out[key] = value === null || value === undefined ? '' : String(value)
  }
  return out
}

/** Fields that differ from the ERP record (what a new request should send). */
export function changedFields(form, profile) {
  const fields = {}
  for (const key of PROFILE_FIELDS) {
    const current = profile?.[key] ?? ''
    const next = form?.[key] ?? ''
    if (String(next).trim() !== String(current).trim()) fields[key] = next
  }
  return fields
}

/** Optimistic push toggle: update the row, or add it if the list did not have it yet. */
export function withPreference(rows, category, pushEnabled) {
  const list = Array.isArray(rows) ? rows : []
  let found = false
  const next = list.map((row) => {
    if (row.category !== category) return row
    found = true
    return { ...row, pushEnabled }
  })
  return found ? next : [...next, { category, pushEnabled }]
}

export function isPushEnabled(rows, category) {
  const row = (Array.isArray(rows) ? rows : []).find((item) => item.category === category)
  return row ? row.pushEnabled !== false : true
}
