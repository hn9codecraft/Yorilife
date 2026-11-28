// Helpers for Products > Category (Product Type, Product Group) and
// Products > Product (the product list). Pure functions, unit tested.

/** URL filter keys for the product list. */
export const PRODUCT_FILTER_DEFAULTS = Object.freeze({ q: '', type: '', group: '' })

/** Filter value meaning "no product type / no product group set". */
export const NONE = 'none'

/** Largest amount a DECIMAL(12,2) column holds. */
export const MAX_AMOUNT = 9999999999.99

export const PRODUCT_CSV = Object.freeze({
  filename: 'products',
  headers: ['Product name', 'SKU', 'Product type', 'Packaging unit', 'Product group', 'MRP', 'PTR', 'PTS', 'Scheme', 'Net rate'],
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

/** Products that match the search (name / SKU) and the type / group filters. */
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
    MRP: product.mrp ?? '',
    PTR: product.ptr ?? '',
    PTS: product.pts ?? '',
    Scheme: product.scheme ?? '',
    'Net rate': product.netRate ?? '',
  }
}