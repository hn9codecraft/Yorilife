import { test } from 'node:test'
import assert from 'node:assert/strict'
import {
  NOT_SET,
  RATE_STATUS,
  financialMonthIndex,
  formatRateValue,
  isPastMonth,
  monthKey,
  monthKeyLabel,
  normalizeRateValue,
  parseMonthKey,
  rateChangeSummary,
  rateChanges,
  rateMonthOptions,
  ratePeriodForMonth,
  ratePeriodsText,
  rateYearOptions,
  currentRateView,
  rateChangeCsvRecord,
} from './productRates.js'

test('month keys and labels', () => {
  assert.equal(monthKey(2026, 4), '2026-04')
  assert.deepEqual(parseMonthKey('2026-11'), { year: 2026, month: 11 })
  assert.equal(parseMonthKey('2026-13'), null)
  assert.equal(parseMonthKey('11-2026'), null)
  assert.equal(monthKeyLabel('2026-04'), 'Apr 2026')
  assert.equal(monthKeyLabel(''), '')
})

test('only the current month or later can get a new rate', () => {
  assert.equal(isPastMonth('2026-10', '2026-11'), true)
  assert.equal(isPastMonth('2026-11', '2026-11'), false)
  assert.equal(isPastMonth('2027-01', '2026-11'), false)
  assert.deepEqual(rateYearOptions('2026-11').map((option) => option.value), ['2026', '2027', '2028'])
  assert.deepEqual(rateYearOptions('2031-03').map((option) => option.value), ['2031', '2032', '2033'])
  assert.deepEqual(rateMonthOptions('2026', '2026-11').map((option) => option.label), ['November', 'December'])
  assert.equal(rateMonthOptions('2027', '2026-11').length, 12)
  assert.deepEqual(rateMonthOptions('2025', '2026-11'), [])
})

test('rate changes compare normalised values, keep the scheme text and treat blank as not set', () => {
  assert.equal(normalizeRateValue('money', '5'), '5.00')
  assert.equal(normalizeRateValue('money', ' 12.5 '), '12.50')
  assert.equal(normalizeRateValue('money', ''), null)
  assert.equal(normalizeRateValue('text', ' 10+2 '), '10+2')
  const inForce = { mrp: '48.00', ptr: '38.40', pts: '32.91', scheme: '20+10', netRate: '6.00' }
  assert.deepEqual(rateChanges(inForce, { mrp: '48', ptr: '38.40', pts: '32.91', scheme: '20+10', netRate: '5' }), [
    { field: 'netRate', label: 'Net Rate', from: '6.00', to: '5.00' },
  ])
  assert.deepEqual(rateChanges(inForce, { ...inForce, scheme: '' }).map((change) => [change.field, change.to]), [['scheme', null]])
  assert.equal(rateChanges(inForce, inForce).length, 0)
  assert.equal(rateChanges(null, { mrp: '10' }).length, 1)
})

test('rate values show money, scheme text or Not set', () => {
  assert.equal(formatRateValue('netRate', '5.00'), '₹ 5.00')
  assert.equal(formatRateValue('scheme', '10+2'), '10+2')
  assert.equal(formatRateValue('mrp', null), NOT_SET)
  assert.equal(RATE_STATUS.replaced.label, 'Replaced')
})

test('rate periods follow the April–March year', () => {
  const periods = [
    { label: 'Apr–Oct 2026 rate', fromMonth: 4, toMonth: 10 },
    { label: 'From Nov 2026 rate', fromMonth: 11, toMonth: 3 },
  ]
  assert.equal(financialMonthIndex(4), 0)
  assert.equal(financialMonthIndex(3), 11)
  assert.equal(ratePeriodForMonth(periods, 6).label, 'Apr–Oct 2026 rate')
  assert.equal(ratePeriodForMonth(periods, 11).label, 'From Nov 2026 rate')
  assert.equal(ratePeriodForMonth(periods, 2).label, 'From Nov 2026 rate')
  assert.equal(ratePeriodsText(periods), 'Apr–Oct 2026 rate; From Nov 2026 rate')
  assert.equal(rateChangeSummary({ products: [{ productName: 'ACVIO P', fields: ['Net rate'] }] }), 'ACVIO P (Net rate)')
})

test('changed fields from the API map to the form fields', async () => {
  const { changedValuesText, rateFieldChanged } = await import('./productRates.js')
  const rate = { changedFields: ['Net rate', 'MRP'], mrp: '130.00', netRate: '98.00' }
  assert.equal(rateFieldChanged(rate, 'netRate'), true)
  assert.equal(rateFieldChanged(rate, 'pts'), false)
  assert.equal(changedValuesText(rate), 'MRP ₹ 130.00, Net Rate ₹ 98.00')
  assert.equal(changedValuesText(null), '')
})

test('current rate cards use the in-force rate, or the next upcoming rate when the product has not started', () => {
  const current = { id: 1, netRate: '6.00', effectiveLabel: 'Apr 2026' }
  const opening = { id: 2, netRate: '6.00', effectiveLabel: 'Jan 2027', isOpening: true }
  const later = { id: 3, netRate: '5.00', effectiveLabel: 'Apr 2027' }
  assert.equal(currentRateView({ current, upcoming: [opening] }), current)
  assert.equal(currentRateView({ current: null, upcoming: [opening, later] }), opening)
  assert.equal(currentRateView({ upcoming: [opening] }), opening)
  assert.equal(currentRateView({ current: null, upcoming: [] }), null)
  assert.equal(currentRateView(undefined), null)
})

test('a Rate Changes CSV row lists only the fields that changed', () => {
  const row = rateChangeCsvRecord({
    productName: 'ACVIO P TABLET',
    effectiveLabel: 'Dec 2026',
    statusLabel: 'Upcoming',
    changedBy: 'Arpit',
    changedAtLabel: '28 Nov 2026, 5:00 pm',
    reason: 'Price list revision',
    fields: [
      { field: 'mrp', label: 'MRP', from: '48.00', to: '52.00', changed: true },
      { field: 'ptr', label: 'PTR', from: '38.40', to: '38.40', changed: false },
      { field: 'netRate', label: 'Net rate', from: '5.00', to: '6.50', changed: true },
    ],
  })
  assert.equal(row.Product, 'ACVIO P TABLET')
  assert.equal(row.Changes, 'MRP: ₹ 48.00 → ₹ 52.00; Net rate: ₹ 5.00 → ₹ 6.50')
  assert.equal(row.Status, 'Upcoming')
})
