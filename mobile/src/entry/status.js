/**
 * The app shows only two entry badges: Pending and Submitted.
 * Nothing filled, a draft, or an unknown value is Pending. Submitted, and any
 * legacy 'approved' or 'rejected' value from before the new flow, is Submitted.
 */
const SUBMITTED = new Set(['submitted', 'approved', 'rejected'])

export function badgeStatus(raw) {
  return SUBMITTED.has(String(raw || '').toLowerCase()) ? 'submitted' : 'pending'
}

export function isSubmitted(raw) {
  return badgeStatus(raw) === 'submitted'
}
