/** Stable API codes the app translates. Unknown codes keep the server message. */
export const ERROR_KEYS = {
  network: 'common.network',
  timeout: 'common.timeout',
  already_submitted: 'entry.alreadySubmitted',
  submit_closed: 'entry.submitClosed',
  month_locked: 'entry.monthLocked',
  not_team: 'bonus.notTeam',
  unauthenticated: 'session.expired',
  invalid_token: 'session.expired',
}

export function errorKey(error) {
  if (!error) return 'common.network'
  if (error.code && ERROR_KEYS[error.code]) return ERROR_KEYS[error.code]
  if (error.status === 401) return 'session.expired'
  return null
}

/**
 * Text for an error banner, in the app's language. Known codes use translations (so a network
 * failure is Gujarati or Hindi, not the English message the client builds); anything else keeps
 * the server message. Pass { session: false } on sign-in screens, where a 401 means a wrong
 * password, not an ended session.
 */
export function errorText(error, t, { session = true } = {}) {
  if (!error) return t('common.network')
  const key = error.code && ERROR_KEYS[error.code]
  const sessionKey = key === 'session.expired' || (error.status === 401 && !key)
  if (key && (session || !sessionKey)) return t(key)
  if (session && error.status === 401) return t('session.expired')
  // No structured error body: the client's own English "Request failed (500)." is not shown.
  if (error.code === 'http_error' || error.code === 'unknown') return t('common.serverError')
  return error.message || t('common.network')
}

/** Same as errorText for the Entry Submit: a 422 validation_failed means the two figures are not valid numbers. */
export function entryErrorText(error, t) {
  if (error?.code === 'validation_failed') return t('entry.invalidValues')
  return errorText(error, t)
}

export function isAuthFailure(error) {
  return Boolean(error) && (error.status === 401 || error.code === 'unauthenticated' || error.code === 'invalid_token')
}

/** Both quantities are required before a product can be submitted. */
export function submitBlockReason(secQty, closingStock) {
  if (String(secQty ?? '').trim() === '' || String(closingStock ?? '').trim() === '') {
    return 'both_required'
  }
  return null
}
