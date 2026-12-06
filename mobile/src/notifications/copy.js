import { entryFocusQuery, teamFocusQuery } from '../entry/focus.js'
import { formatQty } from '../bonus/figures.js'
import { formatDate } from '../utils/format.js'

/** Where a notification opens, and which translated sentence to show. */

export const PUSH_CATEGORIES = ['entries', 'announcements', 'profile', 'account']

/** Notification types that have their own sentence. Anything else, including the old
 *  approval, rejection, comment, escalation, reminder, entry_submitted and month_locked
 *  notices (the backend no longer creates them), shows notify.generic. */
export const KNOWN_TYPES = new Set([
  'entry_edited_by_admin',
  'announcement_published',
  'password_reset_requested',
  'password_reset_completed',
  'login_closed',
  'profile_change_requested',
  'profile_change_approved',
  'profile_change_rejected',
])

function text(value) {
  return String(value ?? '').trim()
}

function qty(value) {
  if (value === undefined || value === null || String(value).trim() === '') return '—'
  return Number.isFinite(Number(value)) ? formatQty(value) : String(value)
}

/** Super Admin corrected figures in the ERP. Payload: employeeName, stockistName, productName,
 *  monthLabel, old { secQty, closingStock }, new { secQty, closingStock }. */
function adminEditCopy(payload) {
  const before = payload.old && typeof payload.old === 'object' ? payload.old : {}
  const after = payload.new && typeof payload.new === 'object' ? payload.new : {}
  const product = text(payload.productName)
  const hasFigures = [before.secQty, before.closingStock, after.secQty, after.closingStock].some((value) => text(value) !== '')
  if (!product && !hasFigures) return { key: 'notify.entry_edited_by_admin', values: {} }
  return {
    key: 'notify.entry_edited_by_admin_detail',
    values: {
      employee: text(payload.employeeName) || '—',
      product: product || '—',
      stockist: text(payload.stockistName) || '—',
      month: text(payload.monthLabel) || '—',
      oldSecQty: qty(before.secQty),
      newSecQty: qty(after.secQty),
      oldClosingStock: qty(before.closingStock),
      newClosingStock: qty(after.closingStock),
    },
  }
}

export function notificationCopy(item) {
  const payload = item?.payload && typeof item.payload === 'object' ? item.payload : {}
  const type = item?.type
  if (type === 'entry_edited_by_admin') return adminEditCopy(payload)
  if (type === 'announcement_published') {
    return { key: 'notify.announcement_published', values: { title: payload.title || '' } }
  }
  if (KNOWN_TYPES.has(type)) return { key: `notify.${type}`, values: {} }
  return { key: 'notify.generic', values: {} }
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

/** The signed-in person's own employee id, if /auth/me sends one. */
export function viewerEmployeeId(user) {
  const id = user?.employee?.id ?? user?.employee?.employeeId ?? user?.employeeId
  return id === undefined || id === null || String(id).trim() === '' ? null : String(id)
}

/**
 * Where a notification opens. `viewer` is { employeeId, managesTeam }.
 * A Super Admin edit goes to the Entry tab on that stockist/product for the employee who owns it,
 * and to that employee's read-only team page for their manager (salesEmployeeId is someone else).
 * Missing ids fall back to plain Entry.
 */
export function notificationRoute(item, viewer = {}) {
  const payload = item?.payload && typeof item.payload === 'object' ? item.payload : {}
  switch (item?.type) {
    case 'announcement_published':
      return payload.announcementId ? `/(tabs)/announcement/${payload.announcementId}` : '/(tabs)/announcement'
    case 'profile_change_approved':
    case 'profile_change_rejected':
    case 'password_reset_completed':
      return '/(tabs)/profile'
    case 'entry_edited_by_admin': {
      const owner = text(payload.salesEmployeeId)
      const self = viewer?.employeeId === undefined || viewer?.employeeId === null ? '' : String(viewer.employeeId).trim()
      const forManager = owner !== '' && Boolean(viewer?.managesTeam) && owner !== self
      return forManager ? teamFocusQuery(owner, payload) : entryFocusQuery(payload)
    }
    default:
      return '/(tabs)/entry'
  }
}

export function badgeLabel(count) {
  const value = Number(count) || 0
  if (value < 1) return ''
  return value > 9 ? '9+' : String(value)
}
