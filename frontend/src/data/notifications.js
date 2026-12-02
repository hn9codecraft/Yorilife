/**
 * ERP header bell. The API returns a type code; these sentences are English,
 * which is the ERP language. Links open the office screen for that event.
 */

export function notificationText(notification) {
  const payload = notification?.payload && typeof notification.payload === 'object' ? notification.payload : {}
  switch (notification?.type) {
    case 'entry_submitted':
      return 'A new submission is waiting for approval.'
    case 'entry_escalated':
      return 'An unapproved entry was escalated to Super Admin.'
    case 'entry_escalated_manager':
      return 'An entry on your team was escalated to Super Admin.'
    case 'missed_submit':
      return 'An employee missed the submit deadline.'
    case 'profile_change_requested':
      return 'A profile change is waiting for approval.'
    case 'password_reset_requested':
      return 'A password reset was requested.'
    case 'month_locked':
      return payload.locked
        ? 'The month is now locked.'
        : 'Today is the last day before the month locks.'
    default:
      return 'You have a new notification.'
  }
}

export function notificationHref(notification) {
  const payload = notification?.payload && typeof notification.payload === 'object' ? notification.payload : {}
  const detail = payload.financialYear && payload.salesEmployeeId && payload.month
    ? `/app-administration/approvals/${payload.financialYear}/${payload.salesEmployeeId}/${payload.month}`
    : null
  switch (notification?.type) {
    case 'entry_submitted':
    case 'entry_escalated':
    case 'entry_escalated_manager':
    case 'missed_submit':
      return detail || '/app-administration/approvals'
    case 'profile_change_requested':
      return '/app-administration/profile-requests'
    case 'password_reset_requested':
      return '/app-administration/password-resets'
    case 'month_locked':
      return '/app-administration/approvals'
    default:
      return '/app-administration/approvals'
  }
}

export function unreadBadge(count) {
  const value = Number(count) || 0
  if (value < 1) return ''
  if (value > 9) return '9+'
  return String(value)
}
