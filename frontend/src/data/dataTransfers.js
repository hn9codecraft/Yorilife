import { formatBytes } from '../utils/imports.js'

export const TRANSFER_TABS = Object.freeze([
  { value: 'import', label: 'Import CSV' },
  { value: 'export', label: 'Export CSV' },
  { value: 'history', label: 'Import & Export History' },
])

export const TRANSFER_MODULE_KEYS = Object.freeze([
  'states',
  'headquarters',
  'employees',
  'stockists',
  'product_categories',
  'products',
  'bonus_calc',
  'announcement_employees',
  'erp_users',
])

export const TRANSFER_DIRECTION = Object.freeze({
  import: { label: 'Import', variant: 'primary' },
  export: { label: 'Export', variant: 'info' },
})

export const TRANSFER_STATUS = Object.freeze({
  completed: { label: 'Completed', variant: 'success' },
  completed_with_errors: { label: 'Completed with errors', variant: 'warning' },
  failed: { label: 'Failed', variant: 'danger' },
})

export const PREVIEW_ACTION = Object.freeze({
  create: { label: 'New', variant: 'success' },
  update: { label: 'Update', variant: 'info' },
  unchanged: { label: 'No change', variant: 'secondary' },
  error: { label: 'Error', variant: 'danger' },
})

export const DEFAULT_MAX_BYTES = 5 * 1024 * 1024

export function normalizeTransferTab(tab) {
  return TRANSFER_TABS.some((item) => item.value === tab) ? tab : 'import'
}

export function checkCsvUploadFile(file, maxBytes = DEFAULT_MAX_BYTES) {
  if (!file) return 'Choose a CSV (.csv or .txt) file.'
  if (!/\.(csv|txt)$/i.test(file.name)) return 'Only .csv or .txt files can be imported.'
  if (file.size === 0) return 'The file is empty.'
  if (file.size > maxBytes) return `The file is larger than ${formatBytes(maxBytes)}.`
  return null
}

export function dataTransfersPath({ tab = 'import', module = '', financialYear = '', month = '' } = {}) {
  const params = new URLSearchParams()
  const safeTab = normalizeTransferTab(tab)
  if (safeTab) params.set('tab', safeTab)
  if (module) params.set('module', module)
  if (financialYear) params.set('financialYear', financialYear)
  if (month) params.set('month', String(month))
  const query = params.toString()
  return query ? `/data-transfers?${query}` : '/data-transfers'
}

export function buildBonusFilters({ financialYear = '', month = '', salesEmployeeId = '', stockistId = '' } = {}) {
  const out = {}
  const fy = String(financialYear ?? '').trim()
  const mo = String(month ?? '').trim()
  const emp = String(salesEmployeeId ?? '').trim()
  const st = String(stockistId ?? '').trim()
  if (fy) out.financialYear = fy
  if (mo) out.month = Number(mo) || mo
  if (emp) out.salesEmployeeId = Number(emp) || emp
  if (st) out.stockistId = Number(st) || st
  return out
}

export function buildHistoryQuery({ direction = '', module = '', search = '', page = 1, perPage = 20 } = {}) {
  const params = new URLSearchParams()
  if (direction) params.set('direction', direction)
  if (module) params.set('module', module)
  if (search && search.trim()) params.set('search', search.trim())
  params.set('page', String(Math.max(1, Number(page) || 1)))
  params.set('per_page', String(Math.min(100, Math.max(1, Number(perPage) || 20))))
  return `/api/data-transfers/history?${params.toString()}`
}

export function formatTransferRowCounts(item) {
  const total = Number(item?.totalRows ?? 0)
  if (item?.direction === 'export') {
    return `${total} ${total === 1 ? 'row' : 'rows'}`
  }
  const created = Number(item?.createdCount ?? 0)
  const updated = Number(item?.updatedCount ?? 0)
  const failed = Number(item?.failedCount ?? 0)
  return `${total} / ${created} / ${updated} / ${failed}`
}

export function parseContentDispositionFilename(header, fallback) {
  const text = String(header ?? '')
  const utf8Match = /filename\*=UTF-8''([^;\s]+)/i.exec(text)
  if (utf8Match?.[1]) {
    try {
      return decodeURIComponent(utf8Match[1])
    } catch {
      // fall through
    }
  }
  const quotedMatch = /filename="([^"]+)"/i.exec(text)
  if (quotedMatch?.[1]) return quotedMatch[1]
  const plainMatch = /filename=([^;\s]+)/i.exec(text)
  if (plainMatch?.[1]) return plainMatch[1]
  return fallback
}
