/**
 * Manager approval on the Team member screen. The API decides who may act
 * (canApprove / canReject / disabledCode on each product); the app only shows it.
 */

/** disabledCode from GET /team/{id} → translation key. */
export const DISABLED_REASON_KEYS = {
  not_approver: 'team.reasonNotApprover',
  approve_window_closed: 'team.reasonWindow',
  month_locked: 'team.reasonLocked',
  escalated: 'team.reasonEscalated',
}

/**
 * What the product card shows for approval:
 *   'actions' when Approve / Reject can be pressed,
 *   'reason' when the product is submitted but the manager cannot act (with reasonKey),
 *   null otherwise (not submitted, already approved or rejected).
 */
export function approvalView(product) {
  const status = product?.entry?.status
  if (status !== 'submitted') return { mode: null, reasonKey: null }
  if (product.canApprove || product.canReject) return { mode: 'actions', reasonKey: null }
  const reasonKey = DISABLED_REASON_KEYS[product.disabledCode] || null
  return { mode: reasonKey ? 'reason' : null, reasonKey }
}

/** Entry ids the manager can approve now, across every stockist. */
export function approvableEntryIds(stockists) {
  const ids = []
  for (const stockist of stockists ?? []) {
    for (const product of stockist?.products ?? []) {
      const id = product?.entry?.id
      if (product?.canApprove && product?.entry?.status === 'submitted' && id) ids.push(id)
    }
  }
  return ids
}

/** A reject reason the API accepts (1 to 1000 characters after trimming). */
export function rejectReasonValid(reason) {
  const value = String(reason ?? '').trim()
  return value.length > 0 && value.length <= 1000
}
