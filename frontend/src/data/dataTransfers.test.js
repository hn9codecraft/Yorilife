import test from 'node:test'
import assert from 'node:assert/strict'
import {
  buildBonusFilters,
  buildHistoryQuery,
  checkCsvUploadFile,
  dataTransfersPath,
  formatTransferRowCounts,
  normalizeTransferTab,
  parseContentDispositionFilename,
} from './dataTransfers.js'

test('normalizeTransferTab defaults unknown values to import', () => {
  assert.equal(normalizeTransferTab('import'), 'import')
  assert.equal(normalizeTransferTab('export'), 'export')
  assert.equal(normalizeTransferTab('history'), 'history')
  assert.equal(normalizeTransferTab('other'), 'import')
  assert.equal(normalizeTransferTab(null), 'import')
})

test('checkCsvUploadFile validates extension, size and presence', () => {
  assert.match(checkCsvUploadFile(null), /Choose a CSV/i)
  assert.match(checkCsvUploadFile({ name: 'data.xlsx', size: 100 }), /\.csv or \.txt/i)
  assert.match(checkCsvUploadFile({ name: 'empty.csv', size: 0 }), /empty/i)
  assert.match(checkCsvUploadFile({ name: 'big.csv', size: 6 * 1024 * 1024 }, 5 * 1024 * 1024), /larger than/i)
  assert.equal(checkCsvUploadFile({ name: 'states.csv', size: 120 }), null)
  assert.equal(checkCsvUploadFile({ name: 'states.TXT', size: 120 }), null)
})

test('dataTransfersPath builds pre-selected URLs', () => {
  assert.equal(dataTransfersPath({ tab: 'import', module: 'states' }), '/data-transfers?tab=import&module=states')
  assert.equal(
    dataTransfersPath({ tab: 'import', module: 'bonus_calc', financialYear: '2026-27', month: 4 }),
    '/data-transfers?tab=import&module=bonus_calc&financialYear=2026-27&month=4',
  )
  assert.equal(dataTransfersPath({ tab: 'invalid' }), '/data-transfers?tab=import')
})

test('buildBonusFilters omits empty keys and coerces numeric ids', () => {
  assert.deepEqual(
    buildBonusFilters({ financialYear: '2026-27', month: '4', salesEmployeeId: '12', stockistId: '' }),
    { financialYear: '2026-27', month: 4, salesEmployeeId: 12 },
  )
  assert.deepEqual(buildBonusFilters({ financialYear: '2026-27' }), { financialYear: '2026-27' })
})

test('buildHistoryQuery encodes filters and pagination', () => {
  assert.equal(
    buildHistoryQuery({ direction: 'import', module: 'products', search: 'sku ', page: 2, perPage: 25 }),
    '/api/data-transfers/history?direction=import&module=products&search=sku&page=2&per_page=25',
  )
  assert.equal(buildHistoryQuery({}), '/api/data-transfers/history?page=1&per_page=20')
})

test('formatTransferRowCounts formats import and export counts', () => {
  assert.equal(formatTransferRowCounts({ direction: 'export', totalRows: 1 }), '1 row')
  assert.equal(formatTransferRowCounts({ direction: 'export', totalRows: 18 }), '18 rows')
  assert.equal(
    formatTransferRowCounts({ direction: 'import', totalRows: 10, createdCount: 6, updatedCount: 2, failedCount: 2 }),
    '10 / 6 / 2 / 2',
  )
})

test('parseContentDispositionFilename extracts quoted, unquoted and UTF-8 names', () => {
  assert.equal(parseContentDispositionFilename('attachment; filename="states-export.csv"', 'fallback.csv'), 'states-export.csv')
  assert.equal(parseContentDispositionFilename('attachment; filename=states.csv', 'fallback.csv'), 'states.csv')
  assert.equal(parseContentDispositionFilename("attachment; filename*=UTF-8''my%20file.csv", 'fallback.csv'), 'my file.csv')
  assert.equal(parseContentDispositionFilename('', 'fallback.csv'), 'fallback.csv')
})
