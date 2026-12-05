import { request } from './client.js'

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

export function fetchProducts(token, stockistId) {
  return request(`/api/mobile/v1/stockists/${stockistId}/products`, { token })
}

export function saveDraft(token, body) {
  return request('/api/mobile/v1/entries', { method: 'PUT', token, body }).then((data) => data.entry ?? data)
}

export function submitEntry(token, body) {
  return request('/api/mobile/v1/entries/submit', { method: 'POST', token, body }).then((data) => data.entry ?? data)
}

export function fetchComments(token, entryId) {
  return request(`/api/mobile/v1/entries/${entryId}/comments`, { token }).then((data) => data.comments ?? [])
}

export function addComment(token, entryId, body) {
  return request(`/api/mobile/v1/entries/${entryId}/comments`, {
    method: 'POST',
    token,
    body: { body },
  }).then((data) => data.comments ?? data)
}

/** Manager approval (days 6–10, immediate manager only; the API enforces the rules). */
export function approveEntry(token, entryId) {
  return request(`/api/mobile/v1/entries/${entryId}/approve`, { method: 'POST', token, body: {} }).then((data) => data.entry ?? data)
}

/** Reject with a reason (required). Reopens only that product for 2 days. */
export function rejectEntry(token, entryId, comment) {
  return request(`/api/mobile/v1/entries/${entryId}/reject`, { method: 'POST', token, body: { comment } }).then((data) => data.entry ?? data)
}

/** Approve several entries at once → { approved, failed }. */
export function bulkApproveEntries(token, ids) {
  return request('/api/mobile/v1/entries/bulk-approve', { method: 'POST', token, body: { ids } }).then((data) => ({
    approved: data.approved ?? [],
    failed: data.failed ?? [],
  }))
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
