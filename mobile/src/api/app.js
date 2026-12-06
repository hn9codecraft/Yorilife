import { request } from './client.js'
import { normalizeBonusSummary, normalizeEmployeeMonths } from '../bonus/figures.js'

export function fetchMonth(token) {
  return request('/api/mobile/v1/month', { token }).then((data) => data.month ?? data)
}

export function fetchHome(token) {
  return request('/api/mobile/v1/month', { token }).then((data) => ({
    month: data.month ?? null,
    summary: data.summary ?? null,
  }))
}

export function fetchStockists(token) {
  return request('/api/mobile/v1/stockists', { token }).then((data) => data.stockists ?? [])
}

export function fetchTeam(token) {
  return request('/api/mobile/v1/team', { token })
}

export function fetchTeamMember(token, employeeId) {
  return request(`/api/mobile/v1/team/${employeeId}`, { token })
}

/** Bonus Calc figures: the signed-in user's completed months of this financial year (April-March),
 *  plus the team block for a manager. Quantities are normalised to numbers. */
export function fetchBonusSummary(token) {
  return request('/api/mobile/v1/summary/bonus', { token }).then(normalizeBonusSummary)
}

/** One employee's completed months. A manager may open their own team and themselves; others get 403 not_team. */
export function fetchBonusMonths(token, employeeId) {
  return request(`/api/mobile/v1/team/${encodeURIComponent(employeeId)}/bonus-months`, { token }).then(normalizeEmployeeMonths)
}

export function fetchProducts(token, stockistId) {
  return request(`/api/mobile/v1/stockists/${stockistId}/products`, { token })
}

/** Submit or resubmit one product: { stockistId, productId, secQty, closingStock }, both values required.
 *  The same call corrects a submitted product; the backend writes it straight to Bonus Calc. */
export function submitEntry(token, body) {
  return request('/api/mobile/v1/entries/submit', { method: 'POST', token, body }).then((data) => data.entry ?? data)
}

export function fetchNotifications(token, { unread = false, limit = 50 } = {}) {
  const query = new URLSearchParams()
  if (unread) query.set('unread', '1')
  if (limit) query.set('limit', String(limit))
  const suffix = query.toString() ? `?${query}` : ''
  return request(`/api/mobile/v1/notifications${suffix}`, { token }).then((data) => ({
    notifications: data.notifications ?? [],
    unreadCount: Number(data.unreadCount) || 0,
  }))
}

export function markNotificationRead(token, id) {
  return request(`/api/mobile/v1/notifications/${id}/read`, { method: 'POST', token, body: {} })
}

export function markAllNotificationsRead(token) {
  return request('/api/mobile/v1/notifications/read-all', { method: 'POST', token, body: {} })
}

export function fetchNotificationPreferences(token) {
  return request('/api/mobile/v1/notification-preferences', { token }).then((data) => data.preferences ?? [])
}

export function saveNotificationPreference(token, category, pushEnabled) {
  return request('/api/mobile/v1/notification-preferences', {
    method: 'PUT',
    token,
    body: { category, pushEnabled },
  })
}

export function registerPushToken(token, body) {
  return request('/api/mobile/v1/push-tokens', { method: 'POST', token, body })
}

export function forgetPushToken(token, pushToken) {
  return request('/api/mobile/v1/push-tokens', { method: 'DELETE', token, body: { token: pushToken } })
}

export function fetchAnnouncements(token) {
  return request('/api/mobile/v1/announcements', { token }).then((data) => data.announcements ?? [])
}

export function fetchAnnouncement(token, id) {
  return request(`/api/mobile/v1/announcements/${id}`, { token }).then((data) => data.announcement ?? data)
}

export function fetchProfile(token) {
  return request('/api/mobile/v1/profile', { token })
}

export function requestProfileChange(token, fields) {
  return request('/api/mobile/v1/profile/change-requests', {
    method: 'POST',
    token,
    body: fields,
  }).then((data) => data.request ?? data)
}

/** Saved profile photo as a data URL (null when there is none). */
export function fetchProfilePhoto(token) {
  return request('/api/mobile/v1/profile/photo', { token }).then((data) => data?.dataUrl || null)
}

export function uploadPhoto(token, file) {
  const form = new FormData()
  if (PlatformFile(file)) {
    form.append('photo', file)
  }
  return request('/api/mobile/v1/profile/photo', { method: 'POST', token, formData: form })
}

function PlatformFile(file) {
  if (!file) return null
  if (typeof File !== 'undefined' && file instanceof File) return file
  return {
    uri: file.uri,
    name: file.name || 'photo.jpg',
    type: file.mimeType || file.type || 'image/jpeg',
  }
}
