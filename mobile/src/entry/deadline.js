import { dayWords } from './ordinal.js'

/**
 * The one place for the future 1st–3rd submit deadline.
 * GET /month sends `deadline: { enabled, day }`. The backend keeps it off during
 * development, and while it is off the app shows no deadline at all.
 * Returns the copy values for the Home row, or null when nothing should be shown.
 */
export function submitDeadline(month) {
  const deadline = month?.deadline
  if (!deadline || deadline.enabled !== true) return null
  const day = Number(deadline.day)
  if (!Number.isInteger(day) || day < 1 || day > 28) return null
  return dayWords(day)
}
