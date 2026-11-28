// Dashboard helpers: query string, chart scale, drill-down links and labels. The figures themselves always come from
// GET /api/dashboard, which reads the live module tables on every request.

import { FY_MONTH_ORDER, fyMonthOptions } from './bonusCalc.js'

export { FY_MONTH_ORDER }

/** Filter values kept in the URL (?fy=&month=&state=&hq=&employee=). */
export const DASHBOARD_FILTER_DEFAULTS = Object.freeze({ fy: '', month: '', state: '', hq: '', employee: '' })

/** Month filter options in April–March order (plain names; the page adds the year when a FY is selected). */
export const MONTH_OPTIONS = Object.freeze(fyMonthOptions())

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
 * The five cards of "Sales performance", in order. Every value is a live figure from GET /api/dashboard
 * (sections.sales.kpis); a figure the user may not see arrives as null and its card is left out.
 */
export const SALES_CARDS = Object.freeze([
  { key: 'activeStockists', label: 'Active Stockists', tone: 'cyan', format: 'count', to: '/sales-office/stockists' },
  { key: 'totalProducts', label: 'Total Product', tone: 'info', format: 'count', to: '/products/list' },
  { key: 'activeEmployees', label: 'Active Sales Employee', tone: 'violet', format: 'count', to: '/sales-office/employees' },
  { key: 'salesValue', label: 'Total Sales Value', tone: 'success', format: 'amount', to: null },
  { key: 'totalStates', label: 'Total State', tone: 'accent', format: 'count', to: '/sales-office/headquarter-list' },
])

/**
 * Cards to show for these kpis: formatted value and link, skipping figures that are null or missing.
 * Total Product counts products introduced up to the end of the chosen period.
 */
export function salesCards(kpis = {}, year = '') {
  return SALES_CARDS
    .filter((card) => kpis?.[card.key] != null)
    .map((card) => ({
      key: card.key,
      label: card.label,
      tone: card.tone,
      value: card.format === 'amount' ? formatAmount(kpis[card.key]) : formatCount(kpis[card.key]),
      to: card.to ?? dashboardLinks.bonusCalc(year),
    }))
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
  headquarters: () => '/sales-office/headquarter-list',
  product: (product) => `/products/list?q=${encodeURIComponent(product?.code || product?.name || '')}`,
})
