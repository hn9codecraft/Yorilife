// Run with: npm run test:unit
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { closingStockValue, extraValue, parseScheme, rowSheetValue, secSalesValue, secTotalValue, sheetValueTotals } from './bonus.js'

test('parses a paid+free scheme, with or without spaces', () => {
  assert.deepEqual(parseScheme('20+10'), { paid: 20n, free: 10n })
  assert.deepEqual(parseScheme(' 20 + 10 '), { paid: 20n, free: 10n })
  assert.equal(parseScheme('20'), null)
  assert.equal(parseScheme(''), null)
  assert.equal(parseScheme(null), null)
  assert.equal(parseScheme('0+0'), null)
  assert.equal(parseScheme('20+x'), null)
})

test('Sec. Total Value follows (qty / (paid + free)) x paid x PTS', () => {
  assert.equal(secTotalValue({ secQty: '60', scheme: '20+10', pts: '32.91' }), '1316.40')
  assert.equal(secTotalValue({ secQty: '45', scheme: '20+10', pts: '32.91' }), '987.30')
  assert.equal(secTotalValue({ secQty: '60', scheme: '20 + 10', pts: '32.91' }), '1316.40')
  assert.equal(secTotalValue({ secQty: '0', scheme: '20+10', pts: '32.91' }), '0.00')
  assert.equal(secTotalValue({ secQty: '10.50', scheme: '10+1', pts: '86.00' }), '820.91')
})

test('Sec. Total Value is blank when an input is missing or invalid', () => {
  assert.equal(secTotalValue({ secQty: '', scheme: '20+10', pts: '32.91' }), null)
  assert.equal(secTotalValue({ secQty: '60', scheme: '', pts: '32.91' }), null)
  assert.equal(secTotalValue({ secQty: '60', scheme: '20', pts: '32.91' }), null)
  assert.equal(secTotalValue({ secQty: '60', scheme: '20+10', pts: '' }), null)
  assert.equal(secTotalValue({ secQty: '60', scheme: '20+10' }), null)
  assert.equal(secTotalValue({ secQty: 'abc', scheme: '20+10', pts: '32.91' }), null)
  assert.equal(secTotalValue({ secQty: '-5', scheme: '20+10', pts: '32.91' }), null)
})

test('Extra Value is Extra Qty x PTS, blank when an input is missing or invalid', () => {
  assert.equal(extraValue({ extraQty: '10', pts: '32.91' }), '329.10')
  assert.equal(extraValue({ extraQty: '2.50', pts: '32.91' }), '82.28')
  assert.equal(extraValue({ extraQty: '0', pts: '32.91' }), '0.00')
  assert.equal(extraValue({ extraQty: '', pts: '32.91' }), null)
  assert.equal(extraValue({ extraQty: '10', pts: '' }), null)
  assert.equal(extraValue({ extraQty: '10' }), null)
  assert.equal(extraValue({ extraQty: 'abc', pts: '32.91' }), null)
  assert.equal(extraValue({ extraQty: '-1', pts: '32.91' }), null)
})

test('Closing Stock Value is Closing Stock x PTS, blank when an input is missing or invalid', () => {
  assert.equal(closingStockValue({ closingStock: '5', pts: '32.91' }), '164.55')
  assert.equal(closingStockValue({ closingStock: '35', pts: '86.00' }), '3010.00')
  assert.equal(closingStockValue({ closingStock: '0', pts: '32.91' }), '0.00')
  assert.equal(closingStockValue({ closingStock: '', pts: '32.91' }), null)
  assert.equal(closingStockValue({ closingStock: '5', pts: '' }), null)
  assert.equal(closingStockValue({ closingStock: '5' }), null)
  assert.equal(closingStockValue({ closingStock: 'x', pts: '32.91' }), null)
})

test('Sec. Sales Value is Sec. Total Value minus Extra Value', () => {
  const base = { scheme: '20+10', pts: '32.91' }
  assert.equal(secSalesValue({ ...base, secQty: '60', extraQty: '10' }), '987.30')
  assert.equal(secSalesValue({ ...base, secQty: '60', extraQty: '' }), '1316.40')
  assert.equal(secSalesValue({ ...base, secQty: '60' }), '1316.40')
  assert.equal(secSalesValue({ ...base, secQty: '60', extraQty: 'abc' }), '1316.40')
  assert.equal(secSalesValue({ ...base, secQty: '0', extraQty: '0' }), '0.00')
})

test('Sec. Sales Value is blank when Sec. Total Value is blank and keeps a negative result', () => {
  assert.equal(secSalesValue({ scheme: '20+10', pts: '32.91', secQty: '', extraQty: '10' }), null)
  assert.equal(secSalesValue({ scheme: '20', pts: '32.91', secQty: '60', extraQty: '10' }), null)
  assert.equal(secSalesValue({ scheme: '20+10', pts: '', secQty: '60', extraQty: '10' }), null)
  assert.equal(secSalesValue({ scheme: '20+10', pts: '50.00', secQty: '30', extraQty: '30.25' }), '-512.50')
})

test('grand totals add up each computed column over the rows', () => {
  const rows = [
    { secQty: '60', scheme: '20+10', pts: '32.91', extraQty: '10', closingStock: '5' },
    { secQty: '30', scheme: '20+10', pts: '50.00', extraQty: '', closingStock: '2' },
    { secQty: '', scheme: '10+1', pts: '86.00', extraQty: '', closingStock: '' },
    { secQty: '60', scheme: '', pts: '10.00', extraQty: '3', closingStock: '' },
  ]
  assert.deepEqual(sheetValueTotals(rows), {
    secTotalValue: '2316.40',
    extraValue: '359.10',
    secSalesValue: '1987.30',
    closingStockValue: '264.55',
  })
})

test('All stockists money is the sum of each stockist line, not the combined quantity', () => {
  const combined = {
    secQty: '2.00',
    extraQty: '0',
    closingStock: '1.00',
    scheme: '1+0',
    pts: '10.00',
    sources: [
      { secQty: '1', extraQty: '0', closingStock: '0.50', scheme: '1+0', pts: '10.00' },
      { secQty: '1', extraQty: '0', closingStock: '0.50', scheme: '1+0', pts: '30.00' },
    ],
  }
  assert.equal(rowSheetValue(combined, 'secTotalValue'), '40.00')
  assert.equal(rowSheetValue(combined, 'closingStockValue'), '20.00')
  assert.equal(secTotalValue(combined), '20.00')
})

test('grand totals are zero for no rows and keep a negative Sec. Sales Value', () => {
  assert.deepEqual(sheetValueTotals([]), { secTotalValue: '0.00', extraValue: '0.00', secSalesValue: '0.00', closingStockValue: '0.00' })
  const negative = sheetValueTotals([{ secQty: '30', scheme: '20+10', pts: '50.00', extraQty: '30.25', closingStock: '' }])
  assert.equal(negative.secSalesValue, '-512.50')
  assert.equal(negative.secTotalValue, '1000.00')
})