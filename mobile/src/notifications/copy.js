import { entryFocusQuery } from '../entry/focus.js'
import { formatDate } from '../utils/format.js'

/** Where a notification opens, and which translated sentence to show. */

export const PUSH_CATEGORIES = ['entries', 'announcements', 'profile', 'account', 'deadlines']

export function notificationCopy(item) {
  const payload = item?.payload && typeof item.payload === 'object' ? item.payload : {}
  if (item?.type === 'entry_rejected' && payload.resubmitUntil) {
    return { key: 'notify.entry_rejected_until', values: { date: payload.resubmitUntil } }
  }
  if (item?.type === 'announcement_published') {
    return { key: 'notify.announcement_published', values: { title: payload.title || '' } }
  }
  if (item?.type === 'month_locked') {
    return { key: payload.locked ? 'notify.month_locked' : 'notify.month_lock_due', values: {} }
  }
  if (item?.type === 'password_reset_completed') {
    return { key: 'notify.password_reset_completed', values: {} }
  }
  if (item?.type === 'entry_comment') {
    const name = String(payload.authorName || '').trim()
    const product = String(payload.productName || '').trim()
    const snippet = String(payload.snippet || '').trim()
    if (name || product || snippet) {
      return { key: 'notify.entry_comment_detail', values: { name, product, snippet } }
    }
  }
  return { key: `notify.${item?.type || 'unknown'}`, values: {} }
}

/** Same as notificationCopy, with ISO dates shown in the active language (9 Dec 2026). */
export function presentNotification(item, language = 'en') {
  const copy = notificationCopy(item)
  if (!copy.values || !copy.values.date) return copy
  return {
    ...copy,
    values: { ...copy.values, date: formatDate(copy.values.date, language) },
  }
}

export function notificationRoute(item) {
  const payload = item?.payload && typeof item.payload === 'object' ? item.payload : {}
  switch (item?.type) {
    case 'announcement_published':
      return payload.announcementId ? `/(tabs)/announcement/${payload.announcementId}` : '/(tabs)/announcement'
    case 'profile_change_approved':
    case 'profile_change_rejected':
    case 'password_reset_completed':
      return '/(tabs)/profile'
    case 'entry_submitted':
    case 'entry_escalated':
    case 'entry_escalated_manager':
      return payload.salesEmployeeId ? `/(tabs)/team/${payload.salesEmployeeId}` : '/(tabs)/team'
    case 'entry_comment':
    case 'entry_approved':
    case 'entry_rejected':
    case 'office_edit':
      return entryFocusQuery(payload)
    default:
      return '/(tabs)/entry'
  }
}

export function badgeLabel(count) {
  const value = Number(count) || 0
  if (value < 1) return ''
  return value > 9 ? '9+' : String(value)
}
