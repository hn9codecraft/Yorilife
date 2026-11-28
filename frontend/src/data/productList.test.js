import test from 'node:test'
import assert from 'node:assert/strict'
import {
  ACTION_COLUMN_MESSAGE, NONE, PRODUCT_CSV, PRODUCT_FILTER_DEFAULTS, byId, fyRangeLabel, introducedMonthOptions, introducedStats, isScheduledProduct, productFinancialYear, productFyOptions, categoryItemMatches, columnNamesProblem, reservedColumnIndex, categoryItemValue, categoryTableCsv, columnNamesError, filterProducts, formatMoney, moneyError, nameTaken, productCsvRecord, valueTaken,
} from './productList.js'

const products = [
  { id: '1', name: 'Yori Cap', sku: 'YC-10', productTypeId: '5', productGroupId: '9' },
  { id: '2', name: 'Calci Syrup', sku: null, productTypeId: '6', productGroupId: null },
  { id: '3', name: 'Plain', sku: 'PL-1', productTypeId: null, productGroupId: '9' },
]

test('product list filters by name or SKU, type and group, including "none"', () => {
  const names = (filters) => filterProducts(products, { q: '', type: '', group: '', ...filters }).map((product) => product.name)
  assert.deepEqual(names({}), ['Yori Cap', 'Calci Syrup', 'Plain'])
  assert.deepEqual(names({ q: 'yc-' }), ['Yori Cap'])
  assert.deepEqual(names({ q: ' syrup ' }), ['Calci Syrup'])
  assert.deepEqual(names({ type: '6' }), ['Calci Syrup'])
  assert.deepEqual(names({ type: NONE }), ['Plain'])
  assert.deepEqual(names({ group: '9' }), ['Yori Cap', 'Plain'])
  assert.deepEqual(names({ group: NONE }), ['Calci Syrup'])
  assert.deepEqual(names({ group: '9', q: 'plain' }), ['Plain'])
})

test('names are unique case-insensitively, ignoring the record being edited', () => {
  const types = [{ id: 1, name: 'Tablet' }, { id: 2, name: 'Syrup' }]
  assert.equal(nameTaken(types, ' tablet '), true)
  assert.equal(nameTaken(types, 'TABLET', '1'), false)
  assert.equal(nameTaken(types, 'Capsule'), false)
  assert.equal(nameTaken(types, '  '), false)
})

test('money fields are optional, non-negative, two decimals and fit DECIMAL(12,2)', () => {
  assert.equal(moneyError('', 'MRP'), null)
  assert.equal(moneyError('120.5', 'MRP'), null)
  assert.equal(moneyError('9999999999.99', 'MRP'), null)
  assert.equal(moneyError('-1', 'MRP'), 'MRP cannot be negative.')
  assert.match(moneyError('1.234', 'PTR'), /two decimal places/)
  assert.match(moneyError('abc', 'PTS'), /two decimal places/)
  assert.equal(moneyError('10000000000', 'Net rate'), 'Net rate is too large.')
})

test('money is shown in rupees with Indian grouping', () => {
  assert.equal(formatMoney('123456.5'), '₹ 1,23,456.50')
  assert.equal(formatMoney(null), null)
  assert.equal(formatMoney(''), null)
})

test('CSV rows use readable type and group names', () => {
  const types = byId([{ id: 5, name: 'Capsule' }])
  const groups = byId([{ id: 9, name: 'Focus Product' }])
  assert.deepEqual(productCsvRecord({ ...products[0], packagingUnit: '10 x 10', mrp: '120.50', ptr: null, pts: '86.75', scheme: '10+1', netRate: '80.00' }, types, groups), {
    'Product name': 'Yori Cap', SKU: 'YC-10', 'Product type': 'Capsule', 'Packaging unit': '10 x 10', 'Product group': 'Focus Product',
    'Introduced in': '', 'Financial year': '',
    MRP: '120.50', PTR: '', PTS: '86.75', Scheme: '10+1', 'Net rate': '80.00',
  })
  assert.equal(productCsvRecord(products[1], types, groups)['Product group'], '')
})

test('extra category tables: column values, search in any column, CSV headers', () => {
  const columns = [{ id: '7', name: 'Brand Name' }, { id: '8', name: 'Company' }]
  const item = { id: '1', name: 'Yori', values: { 7: 'Yori', 8: 'Yorilife Pharma' } }
  assert.equal(categoryItemValue(item, columns[0]), 'Yori')
  assert.equal(categoryItemValue(item, { id: '9' }), '')
  assert.equal(categoryItemMatches(item, columns, 'pharma'), true)
  assert.equal(categoryItemMatches(item, columns, ' YORI '), true)
  assert.equal(categoryItemMatches(item, columns, 'cipla'), false)
  assert.equal(categoryItemMatches(item, columns, ''), true)
  assert.deepEqual(categoryTableCsv({ name: 'Brand List', columns }), {
    filename: 'brand-list',
    headers: ['Brand Name', 'Company'],
  })
})

test('column names: at least one, none blank, all different', () => {
  assert.equal(columnNamesError([]), 'Add at least one column.')
  assert.match(columnNamesError(['Brand Name', ' ']), /column 2/)
  assert.match(columnNamesError(['Brand', 'brand ']), /Two columns/)
  assert.equal(columnNamesError(['Brand Name', 'Company']), null)
  assert.equal(columnNamesError(['Brand Name', ' action ']), ACTION_COLUMN_MESSAGE)
  assert.equal(columnNamesError(['ACTIONS']), ACTION_COLUMN_MESSAGE)
  assert.equal(columnNamesError(['Transaction']), null)
  assert.deepEqual(columnNamesProblem(['Sr. No.', 'Action', 'Price']), { message: ACTION_COLUMN_MESSAGE, index: 1 })
  assert.equal(reservedColumnIndex(['Sr. No.', 'Price']), -1)
})

test('valueTaken compares the chosen text, ignoring the record being edited', () => {
  const items = [{ id: 1, values: { 7: 'Yori' } }, { id: 2, values: { 7: 'Calci' } }]
  const first = (record) => record.values[7]
  assert.equal(valueTaken(items, first, ' yori '), true)
  assert.equal(valueTaken(items, first, 'Yori', 1), false)
  assert.equal(valueTaken(items, first, ''), false)
})


const intro = [
  { id: 1, name: 'Old Tab', introducedFrom: '2025-06', introducedFinancialYear: '2025-26', introducedLabel: 'Jun 2025', introducedStatus: 'live' },
  { id: 2, name: 'Mid Cap', introducedFrom: '2026-02', introducedLabel: 'Feb 2026', introducedStatus: 'live' },
  { id: 3, name: 'New Syrup', introducedFrom: '2026-11', introducedFinancialYear: '2026-27', introducedLabel: 'Nov 2026', introducedStatus: 'live' },
  { id: 4, name: 'Next Drops', introducedFrom: '2027-01', introducedFinancialYear: '2026-27', introducedLabel: 'Jan 2027', introducedStatus: 'scheduled' },
  { id: 5, name: 'Next Year', introducedFrom: '2027-04', introducedLabel: 'Apr 2027', introducedStatus: 'scheduled' },
]

test('a product counts in the financial year (April to March) of its introduction month', () => {
  assert.equal(productFinancialYear(intro[0]), '2025-26')
  // Feb 2026 is in FY 2025-26 even without the server field.
  assert.equal(productFinancialYear(intro[1]), '2025-26')
  assert.equal(productFinancialYear(intro[3]), '2026-27')
  assert.equal(productFinancialYear(intro[4]), '2027-28')
  assert.equal(productFinancialYear({}), '')
})

test('the financial-year filter keeps products introduced in that year only', () => {
  const names = (fy) => filterProducts(intro, { ...PRODUCT_FILTER_DEFAULTS, fy }).map((product) => product.name)
  assert.deepEqual(names(''), ['Old Tab', 'Mid Cap', 'New Syrup', 'Next Drops', 'Next Year'])
  assert.deepEqual(names('2025-26'), ['Old Tab', 'Mid Cap'])
  assert.deepEqual(names('2026-27'), ['New Syrup', 'Next Drops'])
  assert.deepEqual(names('2027-28'), ['Next Year'])
  assert.deepEqual(names('2031-32'), [])
  assert.deepEqual(filterProducts(intro, { ...PRODUCT_FILTER_DEFAULTS, fy: '2026-27', q: 'syrup' }).map((product) => product.name), ['New Syrup'])
})

test('financial-year options list every year in use plus the current one, oldest first', () => {
  assert.deepEqual(productFyOptions(intro, '2026-27').map((option) => option.value), ['2025-26', '2026-27', '2027-28'])
  assert.equal(productFyOptions(intro, '2026-27')[1].label, 'FY 2026-27')
  assert.deepEqual(productFyOptions([], '2026-27').map((option) => option.value), ['2026-27'])
  assert.equal(fyRangeLabel('2026-27'), 'Apr 2026 – Mar 2027')
})

test('overview figures: all products, new in the year, and starting later', () => {
  assert.deepEqual(introducedStats(intro, '2026-27'), { total: 5, inFy: 2, scheduled: 2 })
  assert.deepEqual(introducedStats(intro, '2025-26'), { total: 5, inFy: 2, scheduled: 2 })
  assert.equal(introducedStats([], '2026-27').total, 0)
  assert.equal(isScheduledProduct(intro[3]), true)
  assert.equal(isScheduledProduct(intro[0]), false)
})

test('introduced-in options start at the current month, run Apr to Mar across years, and keep a chosen month', () => {
  const options = introducedMonthOptions('2026-11', '', 6)
  assert.deepEqual(options.map((option) => option.value), ['2026-11', '2026-12', '2027-01', '2027-02', '2027-03', '2027-04', '2027-05'])
  assert.equal(options[0].label, 'Nov 2026 · FY 2026-27')
  assert.equal(options[4].label, 'Mar 2027 · FY 2026-27')
  assert.equal(options[5].label, 'Apr 2027 · FY 2027-28')
  assert.equal(introducedMonthOptions('2026-11').length, 25)
  assert.equal(introducedMonthOptions('2026-11', '2026-04')[0].value, '2026-04')
  assert.deepEqual(introducedMonthOptions('bad'), [])
})

test('CSV rows and headers carry the introduction month and financial year', () => {
  assert.ok(PRODUCT_CSV.headers.includes('Introduced in') && PRODUCT_CSV.headers.includes('Financial year'))
  const record = productCsvRecord(intro[2], new Map(), new Map())
  assert.equal(record['Introduced in'], 'Nov 2026')
  assert.equal(record['Financial year'], '2026-27')
  assert.deepEqual(PRODUCT_CSV.headers.filter((header) => !(header in record)), [])
})
