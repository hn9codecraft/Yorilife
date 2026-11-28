import { test } from 'node:test'
import assert from 'node:assert/strict'
import {
  LICENCE_BUCKETS,
  SALES_CARDS,
  salesCards,
  MONTH_OPTIONS,
  dashboardLinks,
  dashboardQuery,
  formatAmount,
  formatCount,
  formatQty,
  headquartersForState,
  licenceDueText,
} from './dashboard.js'

test('month options run April to March', () => {
  assert.equal(MONTH_OPTIONS.length, 12)
  assert.deepEqual(MONTH_OPTIONS[0], { value: '4', label: 'April' })
  assert.deepEqual(MONTH_OPTIONS[11], { value: '3', label: 'March' })
})

test('each licence card has its own design-system tone', () => {
  const tones = LICENCE_BUCKETS.map((bucket) => bucket.cardTone)
  assert.deepEqual(tones, ['danger', 'warning', 'info', 'primary'])
  assert.equal(new Set(tones).size, tones.length)
})

test('numbers show 0 when empty', () => {
  assert.equal(formatQty(null), '0')
  assert.equal(formatQty(''), '0')
  assert.equal(formatQty('1234.50'), '1,234.5')
  assert.equal(formatCount(undefined), '0')
  assert.equal(formatCount(120000), '1,20,000')
  assert.equal(formatAmount(null), '₹ 0.00')
  assert.equal(formatAmount('460'), '₹ 460.00')
})

test('query string leaves blank filters out', () => {
  assert.equal(dashboardQuery({ fy: '', month: '', state: '', hq: '', employee: '' }), '')
  assert.equal(dashboardQuery({ fy: '2026-27', month: '4', state: '', hq: '12', employee: ' ' }), '?financialYear=2026-27&month=4&headquartersId=12')
  assert.equal(dashboardQuery(undefined), '')
})

test('headquarters narrow to the chosen state', () => {
  const offices = [{ id: '1', stateId: '7' }, { id: '2', stateId: '8' }]
  assert.equal(headquartersForState(offices, '').length, 2)
  assert.deepEqual(headquartersForState(offices, '8'), [{ id: '2', stateId: '8' }])
})

test('licence status labels', () => {
  assert.equal(licenceDueText(-1), 'Expired 1 day ago')
  assert.equal(licenceDueText(-3), 'Expired 3 days ago')
  assert.equal(licenceDueText(0), 'Expires today')
  assert.equal(licenceDueText(12), 'In 12 days')
})

test('drill-down links point at the source pages', () => {
  assert.equal(dashboardLinks.bonusCalc('2026-27'), '/sales/bonus-calc?year=2026-27')
  assert.equal(dashboardLinks.bonusMonth('2026-27', '5', 4), '/sales/bonus-calc/2026-27/5/4')
  assert.equal(dashboardLinks.stockist({ code: 'STK 1', name: 'Ambica' }), '/sales-office/stockists?q=STK%201')
  assert.equal(dashboardLinks.stockist({ code: null, name: 'Ambica' }), '/sales-office/stockists?q=Ambica')
  assert.equal(dashboardLinks.stockistsByLicence('expired'), '/sales-office/stockists?licence=expired')
  assert.equal(dashboardLinks.product({ name: 'Yori Cap' }), '/products/list?q=Yori%20Cap')
})

test('sales performance shows the five cards in order, each with its own tone', () => {
  assert.deepEqual(
    SALES_CARDS.map((card) => card.label),
    ['Active Stockists', 'Total Product', 'Active Sales Employee', 'Total Sales Value', 'Total State'],
  )
  assert.equal(new Set(SALES_CARDS.map((card) => card.tone)).size, 5)
})

test('sales cards format counts and the amount, and skip a figure the user cannot see', () => {
  const cards = salesCards({ activeStockists: 3, totalProducts: 120000, activeEmployees: 1, salesValue: '770225.99', totalStates: null }, '2026-27')
  assert.deepEqual(cards.map((card) => card.value), ['3', '1,20,000', '1', '₹ 7,70,225.99'])
  assert.equal(cards.length, 4)
  assert.equal(cards[3].to, '/sales/bonus-calc?year=2026-27')
  assert.equal(salesCards({ salesValue: '0.00' })[0].value, '₹ 0.00')
  assert.deepEqual(salesCards(undefined), [])
  assert.equal(salesCards({ totalProducts: 14, newProducts: 3 }, '2026-27')[0].hint, undefined)
})