/** Stable API codes the app translates. Unknown codes keep the server message. */
export const ERROR_KEYS = {
  network: 'common.network',
  timeout: 'common.timeout',
  already_submitted: 'entry.alreadySubmitted',
  already_approved: 'entry.alreadyApproved',
  submit_closed: 'entry.submitClosed',
  resubmit_closed: 'entry.resubmitClosed',
  month_locked: 'entry.monthLocked',
  approve_window_closed: 'team.reasonWindow',
  not_approver: 'team.reasonNotApprover',
  not_submittable: 'team.notSubmittable',
  unauthenticated: 'session.expired',
  invalid_token: 'session.expired',
}

export function errorKey(error) {
  if (!error) return 'common.network'
  if (error.code && ERROR_KEYS[error.code]) return ERROR_KEYS[error.code]
  if (error.status === 401) return 'session.expired'
  return null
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
