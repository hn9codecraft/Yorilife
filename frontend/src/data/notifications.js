/**
 * ERP header bell. The API returns a type code; these sentences are English,
 * which is the ERP language. Links open the office screen for that event.
 */

export function notificationText(notification) {
  const payload = notification?.payload && typeof notification.payload === 'object' ? notification.payload : {}
  switch (notification?.type) {
    case 'entry_submitted':
      return 'An employee submitted new figures.'
    case 'entry_edited_by_admin':
      return [
        'Super Admin changed submitted figures',
        [payload.employeeName, payload.productName].filter(Boolean).join(' · '),
      ].filter(Boolean).join(': ') + '.'
    case 'profile_change_requested':
      return 'A profile change is waiting for approval.'
    case 'password_reset_requested':
      return 'A password reset was requested.'
    default:
      return 'You have a new notification.'
  }
}

export function notificationHref(notification) {
  const payload = notification?.payload && typeof notification.payload === 'object' ? notification.payload : {}
  const detail = payload.financialYear && payload.salesEmployeeId && payload.month
    ? `/app-administration/approvals?financialYear=${encodeURIComponent(payload.financialYear)}&employeeId=${encodeURIComponent(payload.salesEmployeeId)}&month=${encodeURIComponent(payload.month)}${payload.stockistId ? `&stockistId=${encodeURIComponent(payload.stockistId)}` : ''}`
    : null
  switch (notification?.type) {
    case 'entry_submitted':
    case 'entry_edited_by_admin':
      return detail || '/app-administration/approvals'
    case 'profile_change_requested':
      return '/app-administration/requests'
    case 'password_reset_requested':
      return '/app-administration/requests?type=password'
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
