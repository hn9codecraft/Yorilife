// Helpers for Products > Category (Product Type, Product Group) and
// Products > Product (the product list). Pure functions, unit tested.

import { MONTHS, financialYearOfMonthKey } from './bonusCalc.js'

/** URL filter keys for the product list (fy = the financial year a product was introduced in). */
export const PRODUCT_FILTER_DEFAULTS = Object.freeze({ q: '', type: '', group: '', fy: '' })

/** Filter value meaning "no product type / no product group set". */
export const NONE = 'none'

/** Largest amount a DECIMAL(12,2) column holds. */
export const MAX_AMOUNT = 9999999999.99

export const PRODUCT_CSV = Object.freeze({
  filename: 'products',
  headers: ['Product name', 'SKU', 'Product type', 'Packaging unit', 'Product group', 'Introduced in', 'Financial year', 'MRP', 'PTR', 'PTS', 'Scheme', 'Net rate'],
})

export const PRODUCT_CATEGORY_CSV = Object.freeze({
  type: { filename: 'product-types', headers: ['Product type', 'Products', 'Last updated'] },
  group: { filename: 'product-groups', headers: ['Product group', 'Products', 'Last updated'] },
})

const clean = (value) => String(value ?? '').trim()

/** CSV file name for an extra category table, e.g. "Therapy Area" -> "therapy-area". */
export function categoryTableFilename(name) {
  return clean(name).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'category-table'
}

/** An extra category table's item name for a product, or ''. */
export function customCategoryName(product, table) {
  const itemId = product?.customCategories?.[String(table.id)]
  if (itemId == null || itemId === '') return ''
  return (table.items ?? []).find((item) => String(item.id) === String(itemId))?.name ?? ''
}

/** One column's value for an item of an extra category table, or ''. */
export function categoryItemValue(item, column) {
  return clean(item?.values?.[String(column.id)])
}

/** Does the item match the search in any of the table's columns? */
export function categoryItemMatches(item, columns = [], query = '') {
  const q = clean(query).toLowerCase()
  if (!q) return true
  const texts = columns.length ? columns.map((column) => categoryItemValue(item, column)) : [item?.name]
  return texts.some((text) => clean(text).toLowerCase().includes(q))
}

/** CSV name and headers for an extra category table: only the admin's own columns. */
export function categoryTableCsv(table) {
  const columns = table?.columns?.length ? table.columns.map((column) => column.name) : [table?.name ?? 'Name']
  return { filename: categoryTableFilename(table?.name), headers: columns }
}

/** Column names refused: every row gets Edit and Delete automatically. */
export const RESERVED_COLUMN_NAMES = Object.freeze(['action', 'actions'])
export const ACTION_COLUMN_MESSAGE = 'Edit and Delete are added automatically, so no Action column is needed.'

/** Index of the first column named "Action" / "Actions", or -1. */
export function reservedColumnIndex(names = []) {
  return names.findIndex((name) => RESERVED_COLUMN_NAMES.includes(clean(name).toLowerCase()))
}

/**
 * Problem with a table's column names, or null: { message, index } where
 * index is the row to mark (-1 for the whole list). Rules: at least one
 * column, every row named, not "Action(s)", names different (not case-sensitive).
 */
export function columnNamesProblem(names = []) {
  const cleaned = names.map(clean)
  if (cleaned.length === 0) return { message: 'Add at least one column.', index: -1 }
  const blank = cleaned.findIndex((name) => !name)
  if (blank >= 0) return { message: `Enter a name for column ${blank + 1}, or remove it.`, index: blank }
  const reserved = reservedColumnIndex(cleaned)
  if (reserved >= 0) return { message: ACTION_COLUMN_MESSAGE, index: reserved }
  const seen = new Set()
  for (const [index, name] of cleaned.entries()) {
    const key = name.toLowerCase()
    if (seen.has(key)) return { message: `Two columns are named "${name}". Column names must be different.`, index }
    seen.add(key)
  }
  return null
}

/** Error message for a table's column names, or null (see columnNamesProblem). */
export function columnNamesError(names = []) {
  return columnNamesProblem(names)?.message ?? null
}

/** Is `value` already used by another record? valueOf(record) gives its text; case-insensitive, trimmed. */
export function valueTaken(records = [], valueOf, value, exceptId = null) {
  const wanted = clean(value).toLowerCase()
  if (!wanted) return false
  return records.some((record) => String(record.id) !== String(exceptId ?? '') && clean(valueOf(record)).toLowerCase() === wanted)
}

/** Map of id (string) -> record, for type / group lookups. */
export function byId(records = []) {
  return new Map(records.map((record) => [String(record.id), record]))
}

/** Is `name` already used by another record (case-insensitive, trimmed)? */
export function nameTaken(records = [], name, exceptId = null) {
  const wanted = clean(name).toLowerCase()
  if (!wanted) return false
  return records.some((record) => String(record.id) !== String(exceptId ?? '') && clean(record.name).toLowerCase() === wanted)
}

/** Validation message for an optional money field, or null when valid. */
export function moneyError(value, label) {
  const text = clean(value)
  if (!text) return null
  if (!/^\d+(\.\d{1,2})?$/.test(text)) {
    return text.startsWith('-') ? `${label} cannot be negative.` : `${label} must be a number with at most two decimal places.`
  }
  if (Number(text) > MAX_AMOUNT) return `${label} is too large.`
  return null
}

const moneyFormat = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

/** "₹ 1,234.50", or null when there is no amount. */
export function formatMoney(value) {
  if (value === null || value === undefined || value === '') return null
  const number = Number(value)
  return Number.isFinite(number) ? `₹ ${moneyFormat.format(number)}` : null
}

/** The financial year ("2026-27", April to March) a product was introduced in, or ''. */
export function productFinancialYear(product) {
  return product?.introducedFinancialYear || financialYearOfMonthKey(product?.introducedFrom)
}

/** Has the product's introduction month not started yet? */
export function isScheduledProduct(product) {
  return product?.introducedStatus === 'scheduled'
}

/** "2026-27" → "FY 2026-27". */
export const fyName = (fy) => (fy ? `FY ${fy}` : '')

/** Financial years for the list filter: every year a product was introduced in, plus the current one, oldest first. */
export function productFyOptions(products = [], currentFy = '') {
  const years = new Set(products.map(productFinancialYear).filter(Boolean))
  if (currentFy) years.add(currentFy)
  return [...years].sort().map((fy) => ({ value: fy, label: fyName(fy) }))
}

/** "Apr 2026 – Mar 2027" for a financial year. */
export function fyRangeLabel(fy) {
  const start = Number(String(fy ?? '').slice(0, 4))
  return Number.isFinite(start) && start >= 2000 ? `Apr ${start} – Mar ${start + 1}` : ''
}

const monthParts = (key) => {
  const match = /^(\d{4})-(\d{2})$/.exec(String(key ?? ''))
  const month = match ? Number(match[2]) : 0
  return month >= 1 && month <= 12 ? { year: Number(match[1]), month } : null
}
const monthText = (key) => {
  const parts = monthParts(key)
  return parts ? `${MONTHS[parts.month - 1].short} ${parts.year}` : ''
}

/**
 * Months a product can be introduced in: the current month and the next `ahead` months,
 * each labelled with its financial year. A month already chosen is always kept in the list.
 */
export function introducedMonthOptions(currentKey, selectedKey = '', ahead = 24) {
  const current = monthParts(currentKey)
  if (!current) return []
  const options = []
  let year = current.year
  let month = current.month
  for (let step = 0; step <= ahead; step += 1) {
    const key = `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}`
    options.push({ value: key, label: `${MONTHS[month - 1].short} ${year} · ${fyName(financialYearOfMonthKey(key))}` })
    month += 1
    if (month > 12) { month = 1; year += 1 }
  }
  if (selectedKey && !options.some((option) => option.value === selectedKey) && monthParts(selectedKey)) {
    options.unshift({ value: selectedKey, label: `${monthText(selectedKey)} · ${fyName(financialYearOfMonthKey(selectedKey))}` })
  }
  return options
}

/** Overview figures: all products, those introduced in the financial year, and those that start in a later month. */
export function introducedStats(products = [], fy = '') {
  return {
    total: products.length,
    inFy: fy ? products.filter((product) => productFinancialYear(product) === fy).length : 0,
    scheduled: products.filter(isScheduledProduct).length,
  }
}

/** Products that match the search (name / SKU) and the type / group / financial-year filters. */
export function filterProducts(products = [], filters = PRODUCT_FILTER_DEFAULTS) {
  const q = clean(filters.q).toLowerCase()
  const matchRef = (value, wanted) => {
    if (!wanted) return true
    if (wanted === NONE) return value == null || value === ''
    return String(value ?? '') === String(wanted)
  }
  return products.filter((product) => {
    if (!matchRef(product.productTypeId, filters.type)) return false
    if (!matchRef(product.productGroupId, filters.group)) return false
    if (filters.fy && productFinancialYear(product) !== filters.fy) return false
    if (!q) return true
    return [product.name, product.sku ?? product.code].filter(Boolean).join(' ').toLowerCase().includes(q)
  })
}

/** One CSV row for a product (keys are PRODUCT_CSV.headers). */
export function productCsvRecord(product, types, groups) {
  return {
    'Product name': product.name ?? '',
    SKU: product.sku ?? product.code ?? '',
    'Product type': types.get(String(product.productTypeId ?? ''))?.name ?? '',
    'Packaging unit': product.packagingUnit ?? '',
    'Product group': groups.get(String(product.productGroupId ?? ''))?.name ?? '',
    'Introduced in': product.introducedLabel ?? '',
    'Financial year': productFinancialYear(product),
    MRP: product.mrp ?? '',
    PTR: product.ptr ?? '',
    PTS: product.pts ?? '',
    Scheme: product.scheme ?? '',
    'Net rate': product.netRate ?? '',
  }
}