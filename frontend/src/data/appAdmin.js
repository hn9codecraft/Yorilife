import { api } from '../api/client.js'
import { formatMoney } from './productList.js'
import { closingStockValue, extraValue, secSalesValue, secTotalValue } from '../utils/bonus.js'

export const ROLLUP_STATUS_OPTIONS = [
  { value: '', label: 'All statuses' },
  { value: 'pending', label: 'Pending' },
  { value: 'submitted', label: 'Submitted' },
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

// App Requests page (App Administration): one page, two request types.
export const APP_REQUESTS_PATH = '/app-administration/requests'
export const REQUEST_TYPES = [
  { value: 'profile', label: 'Profile Requests' },
  { value: 'password', label: 'Password Resets' },
]

export function requestTypeOf(value) {
  return REQUEST_TYPES.some((option) => option.value === value) ? value : 'profile'
}

export function appRequestsHref(type = 'profile') {
  return requestTypeOf(type) === 'password' ? `${APP_REQUESTS_PATH}?type=password` : APP_REQUESTS_PATH
}

export function rollupStatusLabel(status) {
  return ({
    // Two badges only: Pending (not submitted yet) and Submitted.
    // Older approved or rejected rows still hold submitted figures, so they read as Submitted.
    pending: 'Pending',
    notStarted: 'Pending',
    draft: 'Pending',
    submitted: 'Submitted',
    approved: 'Submitted',
    rejected: 'Submitted',
    missing: 'Pending',
  })[status] ?? status ?? '—'
}

export function rollupStatusVariant(status) {
  return ({
    pending: 'secondary',
    notStarted: 'secondary',
    draft: 'secondary',
    submitted: 'primary',
    approved: 'primary',
    rejected: 'primary',
    missing: 'secondary',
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

// Super Admin only, and only for submitted products. Updates Bonus Calc and notifies the employee and manager.
export function editEntry(id, { secQty, closingStock }) {
  return api(`/api/app/admin/entries/${id}`, { method: 'PATCH', body: { secQty, closingStock } })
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

// App Approvals is one screen: this link opens that month with the employee's pop-up open
// (on that stockist's tab when stockistId is given).
export function approvalDetailPath(row) {
  return `/app-administration/approvals${toQuery({ financialYear: row.financialYear, employeeId: row.employeeId, month: row.month, stockistId: row.stockistId })}`
}
