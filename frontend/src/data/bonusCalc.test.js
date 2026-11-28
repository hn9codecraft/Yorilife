import { test } from 'node:test'
import assert from 'node:assert/strict'
import {
  BONUS_CSV,
  FY_MONTHS,
  FY_MONTH_ORDER,
  MONTH_CSV,
  addMoney,
  bonusCsvRecord,
  entryOpenText,
  financialYearMonthYear,
  financialYearOfMonthKey,
  fyMonthLabel,
  lockedMonthText,
  fyMonthOptions,
  monthCsvRecord,
  columnTotal,
  filterBonusRows,
  isFinancialYear,
  lineFigures,
  monthBonus,
  monthTotals,
  multiplyMoney,
  normalizeQuantity,
  quantityError,
  selectedStockists,
  stockistSubtitle,
  stockistTotals,
  sumMoney,
  combineProductLines,
} from './bonusCalc.js'

test('financial year labels', () => {
  assert.equal(isFinancialYear('2026-27'), true)
  assert.equal(isFinancialYear('2099-00'), true)
  assert.equal(isFinancialYear('2026-2027'), false)
  assert.equal(isFinancialYear('2026-28'), false)
})

test('financial-year months run April to March, with January after December', () => {
  assert.deepEqual(FY_MONTH_ORDER, [4, 5, 6, 7, 8, 9, 10, 11, 12, 1, 2, 3])
  assert.deepEqual(FY_MONTHS.map((month) => month.short), ['Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'])
  assert.equal(financialYearMonthYear('2026-27', 12), 2026)
  assert.equal(financialYearMonthYear('2026-27', 1), 2027)
  assert.equal(fyMonthLabel('2026-27', 1, { short: true }), 'Jan 2027')
  assert.equal(fyMonthLabel('2026-27', 4), 'April 2026')
  assert.deepEqual(fyMonthOptions('2026-27')[0], { value: '4', label: 'April 2026' })
  assert.deepEqual(fyMonthOptions('2026-27').at(-1), { value: '3', label: 'March 2027' })
  assert.deepEqual(fyMonthOptions()[0], { value: '4', label: 'April' })
})

test('quantities reject negatives, extra decimals and huge amounts', () => {
  assert.equal(normalizeQuantity('10.5'), '10.50')
  assert.equal(normalizeQuantity(''), '0.00')
  assert.equal(normalizeQuantity('-1'), null)
  assert.equal(normalizeQuantity('1.234'), null)
  assert.equal(quantityError('-2', 'OP'), 'OP cannot be negative.')
  assert.equal(quantityError('1.234', 'OP'), 'OP must be a number with at most two decimal places.')
  assert.equal(quantityError('', 'OP'), null)
  assert.equal(quantityError('10000000000.00', 'OP'), 'OP is too large.')
})

test('total product and bonus use the same rounding as the API', () => {
  assert.equal(addMoney('10.00', '5.50'), '15.50')
  assert.equal(addMoney('1.25', '2.75'), '4.00')
  assert.equal(multiplyMoney('4.00', '80.00'), '320.00')
  assert.equal(multiplyMoney('10.00', '80.50'), '805.00')
  assert.equal(multiplyMoney('1.10', '1.10'), '1.21')
  assert.equal(multiplyMoney('0.05', '0.10'), '0.01')
  assert.equal(multiplyMoney('0.04', '0.10'), '0.00')
  assert.equal(multiplyMoney('4.00', null), '0.00')
  assert.equal(sumMoney(['320.00', '21.00']), '341.00')
  assert.equal(lineFigures({ netRate: '80.00', openingQty: '10', newPurchaseQty: '5.50', productSalesQty: '4' }).totalProduct, '15.50')
  assert.equal(lineFigures({ netRate: '80.00', openingQty: '10', newPurchaseQty: '5.50', productSalesQty: '4' }).bonusAmount, '320.00')
  assert.equal(lineFigures({ netRate: '80.00', openingQty: '', newPurchaseQty: '', productSalesQty: '' }).totalProduct, null)
  assert.equal(lineFigures({ netRate: '10.50', openingQty: '1', newPurchaseQty: '1', productSalesQty: '2' }).bonusAmount, '21.00')
})

test('stockist and month totals ignore blank rows and sum the rest', () => {
  const lines = [
    { netRate: '80.00', openingQty: '10', newPurchaseQty: '5.50', productSalesQty: '4' },
    { netRate: '10.50', openingQty: '', newPurchaseQty: '', productSalesQty: '2' },
    { netRate: '5.00', openingQty: '', newPurchaseQty: '', productSalesQty: '' },
  ]
  const totals = stockistTotals(lines)
  assert.equal(totals.openingQty, '10.00')
  assert.equal(totals.newPurchaseQty, '5.50')
  assert.equal(totals.totalProduct, '15.50')
  assert.equal(totals.productSalesQty, '6.00')
  assert.equal(totals.bonusAmount, '341.00')
  assert.equal(columnTotal(['', '']), null)
  assert.equal(monthBonus([{ lines }, { lines: [] }]), '341.00')
  assert.equal(monthBonus([{ lines: [] }]), null)
})

test('month totals add every stockist and a subtitle names the headquarters', () => {
  const lines = [
    { netRate: '80.00', openingQty: '10', newPurchaseQty: '5.50', productSalesQty: '4' },
  ]
  const other = [
    { netRate: '10.50', openingQty: '1', newPurchaseQty: '', productSalesQty: '2' },
  ]
  const totals = monthTotals([{ lines }, { lines: other }])
  assert.equal(totals.openingQty, '11.00')
  assert.equal(totals.bonusAmount, '341.00')
  assert.equal(monthBonus([{ lines }, { lines: other }]), '341.00')
  assert.equal(stockistSubtitle({ headquartersName: 'Surat', headquartersCode: '12', assigned: true }, 12), 'HQ: Surat (12) · 12 products')
  assert.equal(stockistSubtitle({ headquartersName: 'Surat', assigned: true }, 1), 'HQ: Surat · 1 product')
  assert.equal(stockistSubtitle({ assigned: false }, 0), '0 products · No longer assigned to this employee')
})

test('employee search matches name and code', () => {
  const rows = [
    { employeeName: 'Asha Rao', employeeCode: 'EMP-1', employeeId: '1' },
    { employeeName: 'Bina Shah', employeeCode: 'EMP-2', employeeId: '2' },
  ]
  assert.equal(filterBonusRows(rows, 'emp-2').length, 1)
  assert.equal(filterBonusRows(rows, 'rao')[0].employeeName, 'Asha Rao')
  assert.equal(filterBonusRows(rows, '').length, 2)
})

test('combineProductLines keeps one row per product and sums quantities across stockists', () => {
  const first = {
    id: 1,
    name: 'Ambica Medical',
    lines: [
      { productId: 10, productName: 'Yori Cap', packagingUnit: '10 x 10', mrp: '120.00', ptr: '96.00', pts: '86.00', scheme: '10+1', netRate: '80.00', openingQty: '10', newPurchaseQty: '5.50', productSalesQty: '4', secQty: '2' },
      { productId: 11, productName: 'Yori Syrup', packagingUnit: '100 ml', netRate: '60.00', openingQty: '', newPurchaseQty: '', productSalesQty: '', secQty: '' },
    ],
  }
  const second = {
    id: 2,
    name: 'Shree Pharma',
    lines: [
      { productId: 10, productName: 'Yori Cap', packagingUnit: '10 x 10', mrp: '120.00', ptr: '96.00', pts: '86.00', scheme: '10+1', netRate: '90.00', openingQty: '1', newPurchaseQty: '', productSalesQty: '2', secQty: '3' },
    ],
  }
  const all = combineProductLines([first, second])
  assert.equal(all.length, 2)
  assert.equal(all[0].productName, 'Yori Cap')
  assert.equal(all[0].packagingUnit, '10 x 10')
  assert.equal(all[0].netRate, '80.00')
  assert.equal(all[0].openingQty, '11.00')
  assert.equal(all[0].newPurchaseQty, '5.50')
  assert.equal(all[0].productSalesQty, '6.00')
  assert.equal(all[0].secQty, '5.00')
  assert.equal(all[0].sources.length, 2)
  assert.equal(all[0].rateFromLabel, null)
  assert.equal(all[0].rateDiffers, false)
  assert.equal(all[1].productName, 'Yori Syrup')
  assert.equal(all[1].secQty, null)
  const onlyFirst = combineProductLines(selectedStockists([first, second], [1]))
  assert.equal(onlyFirst.length, 2)
  assert.equal(onlyFirst[0].openingQty, '10.00')
  assert.equal(onlyFirst[0].secQty, '2.00')
  assert.equal(selectedStockists([first, second], null).length, 2)
  assert.equal(selectedStockists([first, second], ['2'])[0].name, 'Shree Pharma')
})

test('CSV rows carry the rate used: Rate from per month line, Rate periods per year row', () => {
  const line = { productName: 'Yori Cap', netRate: '80.00', rateFromLabel: 'Apr 2026', openingQty: '1', newPurchaseQty: '', productSalesQty: '1' }
  assert.equal(MONTH_CSV.headers.indexOf('Rate from'), MONTH_CSV.headers.indexOf('Net rate') + 1)
  assert.equal(monthCsvRecord({ name: 'Ambica', code: 'STK-1' }, line)['Rate from'], 'Apr 2026')
  assert.equal(BONUS_CSV.headers.at(-1), 'Rate periods')
  assert.deepEqual(
    BONUS_CSV.headers,
    ['Employee', 'Employee code', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar', 'Total', 'Rate periods'],
  )
  assert.ok(BONUS_CSV.headers.indexOf('Dec') < BONUS_CSV.headers.indexOf('Jan'))
  const row = { employeeName: 'Asha', employeeCode: 'EMP-1', months: { 4: '10.00', 1: '3.00' }, total: '13.00' }
  const record = bonusCsvRecord(row, 'Apr–Oct 2026 rate; From Nov 2026 rate')
  assert.equal(record['Rate periods'], 'Apr–Oct 2026 rate; From Nov 2026 rate')
  assert.equal(record.Apr, '10.00')
  assert.equal(record.Jan, '3.00')
  assert.equal(bonusCsvRecord(row, 3)['Rate periods'], '')
  const combined = combineProductLines([{ id: 1, name: 'A', lines: [{ ...line, productId: 1, rateDiffers: true }] }])
  assert.equal(combined[0].rateDiffers, true)
  assert.equal(combined[0].rateFromLabel, 'Apr 2026')
})


test('a month key belongs to the financial year April to March', () => {
  assert.equal(financialYearOfMonthKey('2026-04'), '2026-27')
  assert.equal(financialYearOfMonthKey('2026-12'), '2026-27')
  assert.equal(financialYearOfMonthKey('2027-01'), '2026-27')
  assert.equal(financialYearOfMonthKey('2027-03'), '2026-27')
  assert.equal(financialYearOfMonthKey('2027-04'), '2027-28')
  assert.equal(financialYearOfMonthKey('1999-12'), '1999-00')
  assert.equal(financialYearOfMonthKey('2000-01'), '1999-00')
  assert.equal(financialYearOfMonthKey('2026-13'), '')
  assert.equal(financialYearOfMonthKey(''), '')
})

test('entry hints say when a month stops accepting entries', () => {
  assert.equal(entryOpenText('15 Dec 2026'), 'Entry open till 15 Dec 2026')
  assert.equal(entryOpenText(''), '')
  assert.equal(entryOpenText(undefined), '')
  assert.equal(lockedMonthText('Nov 2026', '15 Dec 2026'), 'Nov 2026 is locked: entries closed after 15 Dec 2026.')
  assert.equal(lockedMonthText('', null), 'This month is locked.')
})
