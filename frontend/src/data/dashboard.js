// Dashboard helpers: query string, change vs the previous period, chart scale,
// drill-down links and labels. The figures themselves always come from
// GET /api/dashboard, which reads the live module tables on every request.

import { MONTHS } from './bonusCalc.js'

/** Filter values kept in the URL (?fy=&month=&state=&hq=&employee=). */
export const DASHBOARD_FILTER_DEFAULTS = Object.freeze({ fy: '', month: '', state: '', hq: '', employee: '' })

/** Financial-year month order (April to March) for the Month filter. */
export const FY_MONTH_ORDER = Object.freeze([4, 5, 6, 7, 8, 9, 10, 11, 12, 1, 2, 3])

export const MONTH_OPTIONS = Object.freeze(
  FY_MONTH_ORDER.map((value) => ({ value: String(value), label: MONTHS.find((month) => month.value === value).label })),
)

/** tone: the status tag in the Licence Expiry table; cardTone: the StatCard tint (one colour per bucket). */
export const LICENCE_BUCKETS = Object.freeze([
  { key: 'expired', label: 'Expired', tone: 'danger', cardTone: 'danger' },
  { key: 'within30', label: 'Within 30 days', tone: 'warning', cardTone: 'warning' },
  { key: 'within60', label: '31 to 60 days', tone: 'neutral', cardTone: 'info' },
  { key: 'within90', label: '61 to 90 days', tone: 'neutral', cardTone: 'primary' },
])

const qtyFormat = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 })
const countFormat = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 })
const moneyFormat = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

function toNumber(value) {
  const number = Number(value)
  return Number.isFinite(number) ? number : 0
}

/** Quantity such as "1,234.5"; blank or missing shows "0". */
export function formatQty(value) {
  return qtyFormat.format(toNumber(value))
}

/** Whole count such as "1,204"; blank or missing shows "0". */
export function formatCount(value) {
  return countFormat.format(toNumber(value))
}

/** Amount such as "₹ 1,234.50"; blank or missing shows "₹ 0.00". */
export function formatAmount(value) {
  return `₹ ${moneyFormat.format(toNumber(value))}`
}

/**
 * Change from the previous period.
 *   { direction: 'up' | 'down' | 'flat' | 'new' | 'none', percent: number | null, text }
 * 'new' when the previous period was zero and this one is not; 'none' when both are zero.
 */
export function percentChange(current, previous) {
  const now = toNumber(current)
  const before = toNumber(previous)
  if (before === 0) {
    if (now === 0) return { direction: 'none', percent: null, text: 'No change' }
    return { direction: 'new', percent: null, text: 'New' }
  }
  const percent = ((now - before) / Math.abs(before)) * 100
  const rounded = Math.round(percent * 10) / 10
  if (rounded === 0) return { direction: 'flat', percent: 0, text: '0%' }
  const sign = rounded > 0 ? '+' : '−'
  return { direction: rounded > 0 ? 'up' : 'down', percent: rounded, text: `${sign}${Math.abs(rounded).toLocaleString('en-IN')}%` }
}

/** Query string for GET /api/dashboard from the URL filters (blank values are left out). */
export function dashboardQuery(filters = DASHBOARD_FILTER_DEFAULTS) {
  const params = new URLSearchParams()
  const map = { fy: 'financialYear', month: 'month', state: 'stateId', hq: 'headquartersId', employee: 'employeeId' }
  Object.entries(map).forEach(([key, name]) => {
    const value = String(filters?.[key] ?? '').trim()
    if (value) params.set(name, value)
  })
  const text = params.toString()
  return text ? `?${text}` : ''
}

/** Headquarters for the HQ filter: all of them, or only those in the chosen state. */
export function headquartersForState(headquarters = [], stateId = '') {
  if (!stateId) return headquarters
  return headquarters.filter((office) => String(office.stateId) === String(stateId))
}

/** Licence date status text, e.g. "Expired 3 days ago", "Expires today", "In 12 days". */
export function licenceDueText(days) {
  const value = Math.trunc(toNumber(days))
  if (value < 0) return `Expired ${Math.abs(value)} ${Math.abs(value) === 1 ? 'day' : 'days'} ago`
  if (value === 0) return 'Expires today'
  return `In ${value} ${value === 1 ? 'day' : 'days'}`
}

/** Links from Dashboard figures to the page the figure comes from. */
export const dashboardLinks = Object.freeze({
  bonusCalc: (year) => `/sales/bonus-calc${year ? `?year=${encodeURIComponent(year)}` : ''}`,
  bonusMonth: (year, employeeId, month) => `/sales/bonus-calc/${encodeURIComponent(year)}/${encodeURIComponent(employeeId)}/${encodeURIComponent(month)}`,
  stockist: (stockist) => `/sales-office/stockists?q=${encodeURIComponent(stockist?.code || stockist?.name || '')}`,
  stockistsByLicence: (status) => `/sales-office/stockists?licence=${encodeURIComponent(status)}`,
  product: (product) => `/products/list?q=${encodeURIComponent(product?.code || product?.name || '')}`,
})
