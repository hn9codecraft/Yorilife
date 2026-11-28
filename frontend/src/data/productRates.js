// Product Rate History helpers (Products > Product > Rate History).
// A rate starts on the 1st of a month and applies to that month and every
// later month until the next rate. Only the current or a later month can get
// a new rate; earlier months are complete and locked. The server enforces the
// same rules (ProductRateService); these helpers drive the form and labels.

import { MONTHS } from './bonusCalc.js'
import { formatMoney } from './productList.js'

/** The five rate values, in table order: [field, label, kind]. */
export const RATE_FIELDS = Object.freeze([
  ['mrp', 'MRP', 'money'],
  ['ptr', 'PTR', 'money'],
  ['pts', 'PTS', 'money'],
  ['scheme', 'Scheme', 'text'],
  ['netRate', 'Net Rate', 'money'],
])

/** Status of a Rate History row: label and StatusTag tone. */
export const RATE_STATUS = Object.freeze({
  current: { label: 'Current', tone: 'success' },
  upcoming: { label: 'Upcoming', tone: 'warning' },
  past: { label: 'Past', tone: 'neutral' },
  replaced: { label: 'Replaced', tone: 'danger' },
})

export const NOT_SET = 'Not set'

/** 2026, 11 → "2026-11". */
export function monthKey(year, month) {
  return `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}`
}

/** "2026-11" → { year: 2026, month: 11 }, or null. */
export function parseMonthKey(key) {
  const match = /^(\d{4})-(\d{2})$/.exec(String(key ?? ''))
  if (!match) return null
  const month = Number(match[2])
  if (month < 1 || month > 12) return null
  return { year: Number(match[1]), month }
}

/** "2026-11" → "Nov 2026". */
export function monthKeyLabel(key) {
  const parsed = parseMonthKey(key)
  if (!parsed) return ''
  return `${MONTHS[parsed.month - 1].short} ${parsed.year}`
}

/** A month before the current month is complete and locked. */
export function isPastMonth(key, currentKey) {
  return Boolean(parseMonthKey(key) && parseMonthKey(currentKey)) && key < currentKey
}

/** Years a new rate can start in: the current year and the next `ahead` years. */
export function rateYearOptions(currentKey, ahead = 2) {
  const current = parseMonthKey(currentKey)
  if (!current) return []
  return Array.from({ length: ahead + 1 }, (_, index) => {
    const year = String(current.year + index)
    return { value: year, label: year }
  })
}

/** Months a new rate can start in for a year: from the current month on in the current year. */
export function rateMonthOptions(year, currentKey) {
  const current = parseMonthKey(currentKey)
  const chosen = Number(year)
  if (!current || !Number.isInteger(chosen) || chosen < current.year) return []
  return MONTHS
    .filter((month) => chosen > current.year || month.value >= current.month)
    .map((month) => ({ value: String(month.value), label: month.label }))
}

/** A typed value as the server stores it: money "12.50" or null; scheme trimmed text or null. */
export function normalizeRateValue(kind, value) {
  const text = String(value ?? '').trim()
  if (text === '') return null
  if (kind === 'text') return text.replace(/\s+/g, ' ')
  const number = Number(text)
  return /^\d+(\.\d{1,2})?$/.test(text) && Number.isFinite(number) ? number.toFixed(2) : text
}

/**
 * Values that differ from the rate in force: [{ field, label, from, to }].
 * `values` are the typed form values; `inForce` is a rate from the API (or null).
 */
export function rateChanges(inForce, values) {
  return RATE_FIELDS
    .map(([field, label, kind]) => ({
      field,
      label,
      from: inForce ? normalizeRateValue(kind, inForce[field]) : null,
      to: normalizeRateValue(kind, values[field]),
    }))
    .filter((change) => change.from !== change.to)
}

/** Display text for a rate value: "₹ 12.50", the scheme, or "Not set". */
export function formatRateValue(field, value) {
  if (value === null || value === undefined || value === '') return NOT_SET
  if (field === 'scheme') return String(value)
  return formatMoney(value) ?? NOT_SET
}

/** "Apr–Aug 2026 rate; From Sep 2026 rate". */
export function ratePeriodsText(periods = []) {
  return periods.map((period) => period.label).join('; ')
}

/** Position of a month in the April–March financial year (April = 0). */
export function financialMonthIndex(month) {
  return (Number(month) + 8) % 12
}

/** The rate period (from the Bonus list / Dashboard API) a financial-year month falls in. */
export function ratePeriodForMonth(periods = [], month) {
  const index = financialMonthIndex(month)
  return periods.find((period) => (
    financialMonthIndex(period.fromMonth) <= index && index <= financialMonthIndex(period.toMonth)
  )) ?? null
}

/** "Net Rate, MRP" style list of the products whose rate changes in a month. */
export function rateChangeSummary(change) {
  return (change?.products ?? [])
    .map((product) => `${product.productName} (${product.fields.join(', ')})`)
    .join('; ')
}

/** Field labels the API uses in `changedFields` → form field. */
const SERVER_LABELS = Object.freeze({ MRP: 'mrp', PTR: 'ptr', PTS: 'pts', Scheme: 'scheme', 'Net rate': 'netRate' })

/** Did this rate change the field compared with the rate before it? */
export function rateFieldChanged(rate, field) {
  return (rate?.changedFields ?? []).some((label) => SERVER_LABELS[label] === field)
}

/** "Net Rate ₹ 98.00, MRP ₹ 130.00": the values a rate changed. */
export function changedValuesText(rate) {
  return RATE_FIELDS
    .filter(([field]) => rateFieldChanged(rate, field))
    .map(([field, label]) => `${label} ${formatRateValue(field, rate[field])}`)
    .join(', ')
}

/** One Rate Changes CSV row: only the fields that changed are listed. */
export function rateChangeCsvRecord(row) {
  const changes = (row.fields ?? [])
    .filter((field) => field.changed)
    .map((field) => `${field.label}: ${formatRateValue(field.field, field.from)} → ${formatRateValue(field.field, field.to)}`)
    .join('; ')
  return {
    Product: row.productName,
    'Effective from': row.effectiveLabel,
    Status: row.statusLabel ?? row.status,
    Changes: changes,
    'Changed by': row.changedBy ?? '',
    'Changed at': row.changedAtLabel ?? row.changedAt ?? '',
    Reason: row.reason ?? '',
  }
}

/**
 * The rate shown on the Current rate cards: the rate in force this month,
 * or the next upcoming rate when the product has not started yet.
 */
export function currentRateView(history) {
  if (history?.current) return history.current
  return history?.upcoming?.[0] ?? null
}

export const RATE_CHANGES_CSV_HEADERS = Object.freeze([
  'Product', 'Effective from', 'Status', 'Changes', 'Changed by', 'Changed at', 'Reason',
])
