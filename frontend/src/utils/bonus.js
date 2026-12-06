// Bonus Calc month sheet formulas (Sec. Total Value, Extra Value, Sec. Sales Value, Closing Stock Value) shared by the page; one place, no inline copies.
import { formatCents, toCents } from '../data/bonusCalc.js'

// Cents as text; a negative amount keeps its minus sign, e.g. "-12.50".
function formatSigned(cents) {
  return cents < 0n ? `-${formatCents(-cents)}` : formatCents(cents)
}

function signedCents(value) {
  const text = String(value ?? '').trim()
  const negative = text.startsWith('-')
  const cents = toCents(negative ? text.slice(1) : text)
  if (cents === null) return 0n
  return negative ? -cents : cents
}

const SCHEME_PATTERN = /^(\d+)\s*\+\s*(\d+)$/

/** { paid, free } from a scheme such as "20+10" or "20 + 10", or null when it is not in that form. */
export function parseScheme(scheme) {
  const match = SCHEME_PATTERN.exec(String(scheme ?? '').trim())
  if (!match) return null
  const paid = BigInt(match[1])
  const free = BigInt(match[2])
  return paid + free > 0n ? { paid, free } : null
}

/**
 * Sec. Total Value = (Sec. Qty / (paid + free)) x paid x PTS, rounded half up to 2 decimals.
 * Example: scheme 20+10, Sec. Qty 60, PTS 32.91 -> 60 / 30 = 2 -> 2 x 20 = 40 -> 40 x 32.91 = "1316.40".
 * Null when Sec. Qty is blank or invalid, PTS is missing or invalid, or the scheme has no "paid+free" form.
 */
export function secTotalValue({ secQty, scheme, pts }) {
  const parsed = parseScheme(scheme)
  if (!parsed) return null
  if (String(secQty ?? '').trim() === '' || String(pts ?? '').trim() === '') return null
  const qty = toCents(secQty)
  const rate = toCents(pts)
  if (qty === null || rate === null) return null
  const divisor = (parsed.paid + parsed.free) * 100n
  const cents = (qty * parsed.paid * rate * 2n + divisor) / (divisor * 2n)
  return formatCents(cents)
}

// Quantity x PTS, rounded half up to 2 decimals. Null when either is blank or invalid.
function quantityTimesPts(quantity, pts) {
  if (String(quantity ?? '').trim() === '' || String(pts ?? '').trim() === '') return null
  const qty = toCents(quantity)
  const rate = toCents(pts)
  if (qty === null || rate === null) return null
  return formatCents((qty * rate + 50n) / 100n)
}

/** Extra Value = Extra Qty x PTS. Example: Extra Qty 10, PTS 32.91 -> "329.10". */
export function extraValue({ extraQty, pts }) {
  return quantityTimesPts(extraQty, pts)
}

/** Closing Stock Value = Closing Stock x PTS. Example: Closing Stock 5, PTS 32.91 -> "164.55". */
export function closingStockValue({ closingStock, pts }) {
  return quantityTimesPts(closingStock, pts)
}

/**
 * Sec. Sales Value = Sec. Total Value - Extra Value (a blank Extra Value counts as 0).
 * Null when Sec. Total Value is null. A negative result is kept, e.g. "-12.50".
 * Example: Sec. Qty 60, scheme 20+10, PTS 32.91, Extra Qty 10 -> 1316.40 - 329.10 = "987.30".
 */
export function secSalesValue({ secQty, scheme, pts, extraQty }) {
  const total = secTotalValue({ secQty, scheme, pts })
  if (total === null) return null
  const extra = extraValue({ extraQty, pts }) ?? '0.00'
  const cents = toCents(total) - toCents(extra)
  return formatSigned(cents)
}

/**
 * Grand total of the computed columns over the given product rows (each row has
 * secQty, scheme, pts, extraQty and closingStock). A row without a value adds nothing,
 * so an empty sheet totals "0.00". Sec. Sales Value can be negative per row.
 */
export function sheetValueTotals(rows = []) {
  const sums = { secTotalValue: 0n, extraValue: 0n, secSalesValue: 0n, closingStockValue: 0n }
  for (const row of rows) {
    sums.secTotalValue += signedCents(secTotalValue(row))
    sums.extraValue += signedCents(extraValue(row))
    sums.secSalesValue += signedCents(secSalesValue(row))
    sums.closingStockValue += signedCents(closingStockValue(row))
  }
  return Object.fromEntries(Object.entries(sums).map(([key, cents]) => [key, formatSigned(cents)]))
}

const VALUE_FNS = {
  secTotalValue,
  extraValue,
  secSalesValue,
  closingStockValue,
}

/**
 * Money for one sheet row. "All stockists" rows carry `sources` (one line per
 * stockist). Sum each source's own formula so a different PTS, or half-up
 * rounding, is not lost by pricing the combined quantity at the first rate.
 * Null when every source has no value.
 */
export function rowSheetValue(row, key) {
  const compute = VALUE_FNS[key]
  const lines = Array.isArray(row?.sources) && row.sources.length > 0 ? row.sources : [row]
  let total = 0n
  let any = false
  for (const line of lines) {
    const value = compute(line)
    if (value === null) continue
    any = true
    total += signedCents(value)
  }
  return any ? formatSigned(total) : null
}