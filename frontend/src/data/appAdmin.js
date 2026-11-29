import { api } from '../api/client.js'
import { formatMoney } from './productList.js'
import { closingStockValue, extraValue, secSalesValue, secTotalValue } from '../utils/bonus.js'

export const ROLLUP_STATUS_OPTIONS = [
  { value: '', label: 'All statuses' },
  { value: 'notStarted', label: 'Not started' },
  { value: 'draft', label: 'Draft' },
  { value: 'submitted', label: 'Submitted' },
  { value: 'approved', label: 'Approved' },
  { value: 'rejected', label: 'Rejected' },
  { value: 'mixed', label: 'Mixed' },
  { value: 'late', label: 'Late' },
  { value: 'escalated', label: 'Escalated' },
]

export const LOGIN_STATUS_OPTIONS = [
  { value: '', label: 'All login statuses' },
  { value: 'active', label: 'Active' },
  { value: 'mustChangePassword', label: 'Must change password' },
  { value: 'disabled', label: 'Disabled / left' },
  { value: 'noLogin', label: 'No login' },
  { value: 'noEmail', label: 'No email' },
]

export const REQUEST_STATUS_OPTIONS = [
  { value: 'pending', label: 'Pending' },
  { value: 'approved', label: 'Approved' },
  { value: 'rejected', label: 'Rejected' },
  { value: 'all', label: 'All' },
]

export function rollupStatusLabel(status) {
  return ({
    notStarted: 'Not started',
    draft: 'Draft',
    submitted: 'Submitted',
    approved: 'Approved',
    rejected: 'Rejected',
    mixed: 'Mixed',
    missing: 'Not entered',
    late: 'Late',
    escalated: 'Escalated',
  })[status] ?? status ?? '—'
}

export function rollupStatusVariant(status) {
  return ({
    notStarted: 'secondary',
    draft: 'info',
    submitted: 'primary',
    approved: 'success',
    rejected: 'danger',
    mixed: 'warning',
    missing: 'secondary',
    late: 'warning',
    escalated: 'danger',
  })[status] ?? 'secondary'
}

export function loginStatusLabel(status) {
  return ({
    active: 'Active',
    mustChangePassword: 'Must change password',
    disabled: 'Disabled / left',
    noLogin: 'No login',
    noEmail: 'No email',
  })[status] ?? status ?? '—'
}

export function loginStatusVariant(status) {
  return ({
    active: 'success',
    mustChangePassword: 'warning',
    disabled: 'secondary',
    noLogin: 'info',
    noEmail: 'danger',
  })[status] ?? 'secondary'
}

export function productValues(item) {
  const rates = item?.product?.rates ?? {}
  const entry = item?.entry ?? {}
  const input = {
    secQty: entry.secQty ?? entry.sec_qty ?? null,
    closingStock: entry.closingStock ?? entry.closing_stock ?? null,
    extraQty: item?.extraQty ?? entry.extraQty ?? null,
    scheme: rates.scheme,
    pts: rates.pts,
  }
  // secTotalValue already returns a decimal string (e.g. "80.00"). formatCents() is for cents only
  // and would turn that into "80..00". Display with the same ₹ / Indian grouping as Bonus Calc.
  const money = (value) => formatMoney(value) ?? '—'
  return {
    secTotal: secTotalValue(input),
    extra: extraValue(input),
    closing: closingStockValue(input),
    secSales: secSalesValue(input),
    secTotalLabel: money(secTotalValue(input)),
    extraLabel: money(extraValue(input)),
    closingLabel: money(closingStockValue(input)),
    secSalesLabel: money(secSalesValue(input)),
  }
}

export function toQuery(params) {
  const search = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value === null || value === undefined || value === '') return
    search.set(key, String(value))
  })
  const qs = search.toString()
  return qs ? `?${qs}` : ''
}

export function fetchOverview(params = {}) {
  return api(`/api/app/admin/overview${toQuery(params)}`)
}

export function fetchApprovalDetail(financialYear, employeeId, month) {
  return api(`/api/app/admin/employees/${employeeId}/months/${financialYear}/${month}`)
}

export function approveEntry(id) {
  return api(`/api/app/admin/entries/${id}/approve`, { method: 'POST', body: {} })
}

export function rejectEntry(id, comment) {
  return api(`/api/app/admin/entries/${id}/reject`, { method: 'POST', body: { comment } })
}

export function bulkApproveEntries(ids) {
  return api('/api/app/admin/entries/bulk-approve', { method: 'POST', body: { ids } })
}

export function bulkRejectEntries(ids, comment) {
  return api('/api/app/admin/entries/bulk-reject', { method: 'POST', body: { ids, comment } })
}

export function addEntryComment(id, body) {
  return api(`/api/app/admin/entries/${id}/comments`, { method: 'POST', body: { body } })
}

export function fetchProfileRequests(status = 'pending') {
  return api(`/api/app/admin/profile-requests${toQuery({ status })}`)
}

export function approveProfileRequest(id) {
  return api(`/api/app/admin/profile-requests/${id}/approve`, { method: 'POST', body: {} })
}

export function rejectProfileRequest(id, comment) {
  return api(`/api/app/admin/profile-requests/${id}/reject`, { method: 'POST', body: { comment } })
}

export function fetchResetRequests(status = 'pending') {
  return api(`/api/app/admin/reset-requests${toQuery({ status })}`)
}

export function completeResetRequest(id) {
  return api(`/api/app/admin/reset-requests/${id}/complete`, { method: 'POST', body: {} })
}

export function fetchAppUsers(params = {}) {
  return api(`/api/app/admin/users${toQuery(params)}`)
}

export function provisionAppLogin(employeeId) {
  return api(`/api/sales-employees/${employeeId}/app-login`, { method: 'POST', body: {} })
}

export function revealOneTimePassword(employeeId) {
  return api(`/api/app/admin/users/${employeeId}/reveal-otp`, { method: 'POST', body: {} })
}

export function maskSecret(value) {
  if (!value) return '••••••••'
  return '•'.repeat(Math.max(8, String(value).length))
}

export function approvalDetailPath(row) {
  return `/app-administration/approvals/${row.financialYear}/${row.employeeId}/${row.month}`
}
