import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useSearchParams } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import Tabs from '../../components/Tabs.jsx'
import TableCard from '../../components/TableCard.jsx'
import DataTable from '../../components/DataTable.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import ListPager from '../../components/ListPager.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import { StatCard, StatCardGroup } from '../../components/StatCard.jsx'
import { CellStack } from '../../components/TableCells.jsx'
import useErpData from '../../data/useErpData.js'
import { api, apiDownload, apiPostDownload, apiUpload } from '../../api/client.js'
import {
  DEFAULT_FINANCIAL_YEAR,
  financialYearOptions,
  fyMonthOptions,
  isFinancialYear,
} from '../../data/bonusCalc.js'
import {
  DEFAULT_MAX_BYTES,
  PREVIEW_ACTION,
  TRANSFER_DIRECTION,
  TRANSFER_STATUS,
  TRANSFER_TABS,
  buildBonusFilters,
  buildHistoryQuery,
  checkCsvUploadFile,
  formatTransferRowCounts,
  normalizeTransferTab,
} from '../../data/dataTransfers.js'
import { formatBytes, formatDateTime } from '../../utils/imports.js'

const CSV_ACCEPT = '.csv,.txt,text/csv,text/plain'
const HISTORY_PER_PAGE = 20

function buildImportFormData(file, moduleKey, bonusFy, bonusMonth) {
  const formData = new FormData()
  formData.append('file', file)
  if (moduleKey === 'bonus_calc') {
    if (bonusFy) formData.append('financialYear', bonusFy)
    if (bonusMonth) formData.append('month', String(bonusMonth))
  }
  return formData
}

function summarizeRowData(data, columns) {
  if (!data || typeof data !== 'object') return '—'
  const keys = Array.isArray(columns) && columns.length ? columns : Object.keys(data)
  const parts = []
  for (const key of keys) {
    const val = data[key]
    if (val !== undefined && val !== null && String(val).trim() !== '') {
      parts.push(`${key}: ${val}`)
    }
    if (parts.length >= 4) break
  }
  return parts.length ? parts.join(' · ') : '—'
}

export default function DataTransfersPage() {
  const [searchParams, setSearchParams] = useSearchParams()
  const { state: erpState, refresh: refreshErp } = useErpData()

  const activeTab = normalizeTransferTab(searchParams.get('tab'))
  const urlModule = searchParams.get('module') || ''
  const urlFy = searchParams.get('financialYear') || ''
  const urlMonth = searchParams.get('month') || ''

  const [modulesState, setModulesState] = useState({
    status: 'loading',
    modules: [],
    maxBytes: DEFAULT_MAX_BYTES,
    maxRows: 5000,
    error: null,
  })

  // Import tab state
  const [importModule, setImportModule] = useState(urlModule || 'states')
  const [importFy, setImportFy] = useState(isFinancialYear(urlFy) ? urlFy : DEFAULT_FINANCIAL_YEAR)
  const [importMonth, setImportMonth] = useState(urlMonth)
  const [file, setFile] = useState(null)
  const [fileError, setFileError] = useState(null)
  const [dragging, setDragging] = useState(false)
  const [previewBusy, setPreviewBusy] = useState(false)
  const [previewError, setPreviewError] = useState(null)
  const [preview, setPreview] = useState(null)
  const [previewActionFilter, setPreviewActionFilter] = useState('')
  const [previewQuery, setPreviewQuery] = useState('')
  const [commitBusy, setCommitBusy] = useState(false)
  const [commitError, setCommitError] = useState(null)
  const [commitResult, setCommitResult] = useState(null)
  const [sampleBusy, setSampleBusy] = useState(false)
  const [sampleError, setSampleError] = useState(null)
  const fileInputRef = useRef(null)

  // Export tab state
  const [exportModule, setExportModule] = useState(urlModule || 'states')
  const [exportFy, setExportFy] = useState(isFinancialYear(urlFy) ? urlFy : DEFAULT_FINANCIAL_YEAR)
  const [exportMonth, setExportMonth] = useState(urlMonth)
  const [exportEmployeeId, setExportEmployeeId] = useState('')
  const [exportStockistId, setExportStockistId] = useState('')
  const [bonusEmployees, setBonusEmployees] = useState([])
  const [exportBusy, setExportBusy] = useState(false)
  const [exportError, setExportError] = useState(null)
  const [exportNotice, setExportNotice] = useState(null)

  // History tab state
  const [historyDirection, setHistoryDirection] = useState('')
  const [historyModule, setHistoryModule] = useState('')
  const [historySearch, setHistorySearch] = useState('')
  const [historyPage, setHistoryPage] = useState(1)
  const [historyTick, setHistoryTick] = useState(0)
  const [historyDownloadError, setHistoryDownloadError] = useState(null)
  const [historyState, setHistoryState] = useState({
    status: 'loading',
    items: [],
    total: 0,
    page: 1,
    perPage: HISTORY_PER_PAGE,
    totalPages: 1,
    error: null,
  })

  // Load modules metadata once
  useEffect(() => {
    const controller = new AbortController()
    api('/api/data-transfers/modules', { signal: controller.signal })
      .then((data) => {
        const list = Array.isArray(data?.modules) ? data.modules : []
        setModulesState({
          status: 'ready',
          modules: list,
          maxBytes: Number(data?.maxBytes) || DEFAULT_MAX_BYTES,
          maxRows: Number(data?.maxRows) || 5000,
          error: null,
        })
        if (list.length > 0) {
          setImportModule((cur) => (list.some((m) => m.key === cur) ? cur : list[0].key))
          setExportModule((cur) => (list.some((m) => m.key === cur) ? cur : list[0].key))
        }
      })
      .catch((err) => {
        if (err.name === 'AbortError') return
        setModulesState((cur) => ({ ...cur, status: 'error', error: err.message || 'Could not load modules.' }))
      })
    return () => controller.abort()
  }, [])

  // Load Bonus Calc employees for the selected export FY when bonus_calc is selected
  useEffect(() => {
    if (exportModule !== 'bonus_calc' || !exportFy) return undefined
    const controller = new AbortController()
    api(`/api/bonus-calc?financialYear=${encodeURIComponent(exportFy)}`, { signal: controller.signal })
      .then((data) => {
        const rows = Array.isArray(data?.rows) ? data.rows : []
        setBonusEmployees(rows)
      })
      .catch((err) => {
        if (err.name === 'AbortError') return
        setBonusEmployees([])
      })
    return () => controller.abort()
  }, [exportModule, exportFy])

  // Load history whenever filters, page, or tick change
  useEffect(() => {
    const controller = new AbortController()
    const path = buildHistoryQuery({
      direction: historyDirection,
      module: historyModule,
      search: historySearch,
      page: historyPage,
      perPage: HISTORY_PER_PAGE,
    })
    api(path, { signal: controller.signal })
      .then((data) => {
        setHistoryState({
          status: 'ready',
          items: Array.isArray(data?.items) ? data.items : [],
          total: Number(data?.total) || 0,
          page: Number(data?.page) || 1,
          perPage: Number(data?.perPage) || HISTORY_PER_PAGE,
          totalPages: Number(data?.totalPages) || 1,
          error: null,
        })
      })
      .catch((err) => {
        if (err.name === 'AbortError') return
        setHistoryState((cur) => ({ ...cur, status: 'error', error: err.message || 'Could not load history.' }))
      })
    return () => controller.abort()
  }, [historyDirection, historyModule, historySearch, historyPage, historyTick])

  const setTab = useCallback((nextTab) => {
    const next = new URLSearchParams(searchParams)
    next.set('tab', normalizeTransferTab(nextTab))
    setSearchParams(next, { replace: true })
  }, [searchParams, setSearchParams])

  const selectedImportMeta = useMemo(
    () => modulesState.modules.find((m) => m.key === importModule) ?? null,
    [modulesState.modules, importModule],
  )
  const selectedExportMeta = useMemo(
    () => modulesState.modules.find((m) => m.key === exportModule) ?? null,
    [modulesState.modules, exportModule],
  )
  const fyChoices = useMemo(() => financialYearOptions([importFy, exportFy]), [importFy, exportFy])
  const importMonthChoices = useMemo(() => fyMonthOptions(importFy), [importFy])
  const exportMonthChoices = useMemo(() => fyMonthOptions(exportFy), [exportFy])
  const stockists = erpState?.stockists ?? []

  function resetImportFlow() {
    setFile(null)
    setFileError(null)
    setPreview(null)
    setPreviewError(null)
    setPreviewActionFilter('')
    setPreviewQuery('')
    setCommitError(null)
    setCommitResult(null)
    if (fileInputRef.current) fileInputRef.current.value = ''
  }

  function handleImportModuleChange(nextModule) {
    setImportModule(nextModule)
    setSampleError(null)
    resetImportFlow()
    const next = new URLSearchParams(searchParams)
    next.set('module', nextModule)
    setSearchParams(next, { replace: true })
  }

  function handleExportModuleChange(nextModule) {
    setExportModule(nextModule)
    setExportError(null)
    setExportNotice(null)
    setExportEmployeeId('')
    setExportStockistId('')
  }

  function chooseFile(picked) {
    setPreview(null)
    setPreviewError(null)
    setCommitError(null)
    setCommitResult(null)
    if (!picked) {
      setFile(null)
      setFileError(null)
      return
    }
    const err = checkCsvUploadFile(picked, modulesState.maxBytes)
    setFile(picked)
    setFileError(err)
  }

  async function handleDownloadSample() {
    if (sampleBusy || !importModule) return
    setSampleBusy(true)
    setSampleError(null)
    try {
      await apiDownload(
        `/api/data-transfers/sample/${encodeURIComponent(importModule)}`,
        `sample-${importModule}.csv`,
      )
    } catch (err) {
      setSampleError(err.message || 'Could not download sample CSV.')
    } finally {
      setSampleBusy(false)
    }
  }

  async function handlePreview(event) {
    event.preventDefault()
    if (previewBusy) return
    const check = checkCsvUploadFile(file, modulesState.maxBytes)
    if (check) {
      setFileError(check)
      return
    }
    setPreviewBusy(true)
    setPreviewError(null)
    setCommitError(null)
    setCommitResult(null)
    try {
      const formData = buildImportFormData(file, importModule, importFy, importMonth)
      const data = await apiUpload(`/api/data-transfers/import/${encodeURIComponent(importModule)}/preview`, formData)
      setPreview(data?.preview ?? null)
      setPreviewActionFilter('')
      setPreviewQuery('')
    } catch (err) {
      const fieldMsg = err.fields?.file || err.fields?.financialYear || err.fields?.month
      setPreviewError(fieldMsg || err.message || 'Could not validate the CSV file.')
    } finally {
      setPreviewBusy(false)
    }
  }

  async function handleCommit() {
    if (commitBusy || !file) return
    setCommitBusy(true)
    setCommitError(null)
    try {
      const formData = buildImportFormData(file, importModule, importFy, importMonth)
      const data = await apiUpload(`/api/data-transfers/import/${encodeURIComponent(importModule)}/commit`, formData)
      setCommitResult(data?.import ?? null)
      setHistoryPage(1)
      setHistoryTick((n) => n + 1)
      refreshErp?.().catch(() => {})
    } catch (err) {
      const fieldMsg = err.fields?.file || err.fields?.financialYear || err.fields?.month
      setCommitError(fieldMsg || err.message || 'Import failed.')
    } finally {
      setCommitBusy(false)
    }
  }

  async function handleExport(event) {
    event.preventDefault()
    if (exportBusy || !exportModule) return
    if (exportModule === 'bonus_calc' && !exportFy) {
      setExportError('Choose a financial year for Bonus Calc export.')
      return
    }
    setExportBusy(true)
    setExportError(null)
    setExportNotice(null)
    try {
      const body = exportModule === 'bonus_calc'
        ? buildBonusFilters({
          financialYear: exportFy,
          month: exportMonth,
          salesEmployeeId: exportEmployeeId,
          stockistId: exportStockistId,
        })
        : {}
      const info = await apiPostDownload(
        `/api/data-transfers/export/${encodeURIComponent(exportModule)}`,
        body,
        `${exportModule}-export.csv`,
      )
      setExportNotice(info)
      setHistoryPage(1)
      setHistoryTick((n) => n + 1)
    } catch (err) {
      const fieldMsg = err.fields?.financialYear || err.fields?.month
      setExportError(fieldMsg || err.message || 'Export failed.')
    } finally {
      setExportBusy(false)
    }
  }

  async function handleHistoryDownload(url, fallbackName) {
    setHistoryDownloadError(null)
    try {
      await apiDownload(url, fallbackName)
    } catch (err) {
      setHistoryDownloadError(err.message || 'Could not download file.')
    }
  }

  const filteredPreviewRows = useMemo(() => {
    const rows = preview?.previewRows ?? []
    const q = previewQuery.trim().toLowerCase()
    return rows.filter((item) => {
      if (previewActionFilter && item.action !== previewActionFilter) return false
      if (!q) return true
      const hay = [
        String(item.row ?? ''),
        item.label ?? '',
        ...(item.messages ?? []),
        ...Object.values(item.data ?? {}).map((v) => String(v ?? '')),
      ].join(' ').toLowerCase()
      return hay.includes(q)
    })
  }, [preview, previewActionFilter, previewQuery])

  const previewColumns = useMemo(() => [
    { key: 'row', header: 'Line', width: 'sm', nowrap: true, render: (r) => r.row },
    {
      key: 'action',
      header: 'Result',
      width: 'sm',
      nowrap: true,
      render: (r) => {
        const meta = PREVIEW_ACTION[r.action] ?? { label: r.action || '—', variant: 'secondary' }
        return <StatusBadge variant={meta.variant}>{meta.label}</StatusBadge>
      },
    },
    { key: 'label', header: 'Record', width: 'md', render: (r) => r.label || '—' },
    {
      key: 'values',
      header: 'Values',
      width: 'lg',
      render: (r) => summarizeRowData(r.data, preview?.importColumns ?? preview?.columns),
    },
    {
      key: 'messages',
      header: 'Messages',
      width: 'lg',
      render: (r) => (r.messages?.length ? r.messages.join(' ') : '—'),
    },
  ], [preview])

  const errorColumns = useMemo(() => [
    { key: 'row', header: 'Line', width: 'sm', nowrap: true, render: (r) => r.row },
    { key: 'field', header: 'Field', width: 'sm', nowrap: true, render: (r) => <code>{r.field || 'record'}</code> },
    { key: 'message', header: 'Error', width: 'xl', render: (r) => r.message },
  ], [])

  const historyColumns = useMemo(() => [
    {
      key: 'createdAt',
      header: 'Date / Time',
      width: 'md',
      nowrap: true,
      render: (row) => formatDateTime(row.createdAt),
    },
    {
      key: 'performedBy',
      header: 'User',
      width: 'sm',
      render: (row) => row.performedBy?.name || '—',
    },
    {
      key: 'direction',
      header: 'Direction',
      width: 'sm',
      nowrap: true,
      render: (row) => {
        const meta = TRANSFER_DIRECTION[row.direction] ?? { label: row.direction, variant: 'secondary' }
        return <StatusBadge variant={meta.variant}>{meta.label}</StatusBadge>
      },
    },
    {
      key: 'module',
      header: 'Module',
      width: 'lg',
      render: (row) => <CellStack primary={row.moduleLabel || row.module} secondary={row.fileName} />,
    },
    {
      key: 'rows',
      header: 'Rows (Tot / Cr / Upd / Fail)',
      width: 'md',
      nowrap: true,
      render: (row) => formatTransferRowCounts(row),
    },
    {
      key: 'status',
      header: 'Status',
      width: 'sm',
      nowrap: true,
      render: (row) => {
        const meta = TRANSFER_STATUS[row.status] ?? { label: row.status || '—', variant: 'secondary' }
        return <StatusBadge variant={meta.variant}>{meta.label}</StatusBadge>
      },
    },
    {
      key: 'actions',
      header: 'Actions',
      sticky: 'end',
      render: (row) => (
        <div className="table-actions">
          {row.hasFile && row.downloadUrl && (
            <button
              type="button"
              className="btn btn-sm btn-outline-primary"
              onClick={() => handleHistoryDownload(row.downloadUrl, row.fileName || `transfer-${row.id}.csv`)}
            >
              <i className="bi bi-download" aria-hidden="true" /> Download CSV
            </button>
          )}
          {row.hasErrorFile && row.errorDownloadUrl && (
            <button
              type="button"
              className="btn btn-sm btn-outline-danger"
              onClick={() => handleHistoryDownload(row.errorDownloadUrl, `transfer-${row.id}-errors.csv`)}
            >
              <i className="bi bi-exclamation-triangle" aria-hidden="true" /> Errors
            </button>
          )}
        </div>
      ),
    },
  ], [])

  const historyChips = useMemo(() => {
    const chips = []
    if (historyDirection) {
      chips.push({
        key: 'direction',
        label: `Direction: ${TRANSFER_DIRECTION[historyDirection]?.label ?? historyDirection}`,
        onRemove: () => { setHistoryDirection(''); setHistoryPage(1) },
      })
    }
    if (historyModule) {
      const label = modulesState.modules.find((m) => m.key === historyModule)?.label ?? historyModule
      chips.push({
        key: 'module',
        label: `Module: ${label}`,
        onRemove: () => { setHistoryModule(''); setHistoryPage(1) },
      })
    }
    return chips
  }, [historyDirection, historyModule, modulesState.modules])

  return (
    <PageShell>
      {modulesState.status === 'error' && (
        <div className="alert alert-danger" role="alert">
          {modulesState.error}
        </div>
      )}

      <Tabs
        label="Import and export sections"
        tabs={TRANSFER_TABS}
        value={activeTab}
        onChange={setTab}
      >
        {activeTab === 'import' && (
          <div className="stack-md">
            <section className="card">
              <div className="card-body">
                <form onSubmit={handlePreview} noValidate>
                  <div className="row g-3 align-items-end mb-3">
                    <div className="col-md-6 col-lg-5">
                      <label htmlFor="dt-import-module" className="form-label">Module</label>
                      <select
                        id="dt-import-module"
                        className="form-select"
                        value={importModule}
                        onChange={(event) => handleImportModuleChange(event.target.value)}
                        disabled={modulesState.status !== 'ready'}
                      >
                        {modulesState.modules.filter((m) => m.supportsImport !== false).map((mod) => (
                          <option key={mod.key} value={mod.key}>{mod.label}</option>
                        ))}
                      </select>
                    </div>
                    <div className="col-md-6 col-lg-4">
                      <button
                        type="button"
                        className="btn btn-outline-primary"
                        onClick={handleDownloadSample}
                        disabled={sampleBusy || modulesState.status !== 'ready'}
                        aria-busy={sampleBusy || undefined}
                      >
                        {sampleBusy
                          ? <span className="spinner-border spinner-border-sm" aria-hidden="true" />
                          : <i className="bi bi-file-earmark-arrow-down" aria-hidden="true" />}{' '}
                        Download Sample CSV
                      </button>
                    </div>
                  </div>

                  {sampleError && (
                    <div className="alert alert-danger py-2" role="alert">{sampleError}</div>
                  )}

                  {selectedImportMeta && (
                    <div className="small text-secondary mb-3">
                      <div>
                        <strong>Required columns:</strong>{' '}
                        {(selectedImportMeta.requiredColumns ?? []).join(', ') || 'See sample CSV'}
                      </div>
                      <div>
                        <strong>All columns:</strong>{' '}
                        {(selectedImportMeta.columns ?? []).join(', ')}
                      </div>
                    </div>
                  )}

                  {importModule === 'bonus_calc' && (
                    <div className="row g-3 mb-3">
                      <div className="col-sm-6 col-md-4">
                        <label htmlFor="dt-import-fy" className="form-label">Financial Year</label>
                        <select
                          id="dt-import-fy"
                          className="form-select"
                          value={importFy}
                          onChange={(event) => setImportFy(event.target.value)}
                        >
                          {fyChoices.map((fy) => (
                            <option key={fy} value={fy}>{fy}</option>
                          ))}
                        </select>
                      </div>
                      <div className="col-sm-6 col-md-4">
                        <label htmlFor="dt-import-month" className="form-label">Month (optional fallback)</label>
                        <select
                          id="dt-import-month"
                          className="form-select"
                          value={importMonth}
                          onChange={(event) => setImportMonth(event.target.value)}
                        >
                          <option value="">Use CSV month column</option>
                          {importMonthChoices.map((opt) => (
                            <option key={opt.value} value={opt.value}>{opt.label}</option>
                          ))}
                        </select>
                      </div>
                    </div>
                  )}

                  <p className="small text-secondary mb-2">
                    Up to {modulesState.maxRows.toLocaleString('en-IN')} rows and {formatBytes(modulesState.maxBytes)}.
                    Nothing is written to the database until you click Confirm Import.
                  </p>

                  <label
                    htmlFor="dt-import-file"
                    className={`file-dropzone d-block text-center rounded-3 p-4 mb-2 ${dragging ? 'is-dragging bg-primary-subtle border-primary' : 'bg-body-tertiary'} ${fileError ? 'border-danger' : ''}`}
                    onDragOver={(event) => {
                      event.preventDefault()
                      setDragging(true)
                    }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={(event) => {
                      event.preventDefault()
                      setDragging(false)
                      chooseFile(event.dataTransfer.files?.[0])
                    }}
                  >
                    <i className="bi bi-filetype-csv fs-2 text-primary" aria-hidden="true" />
                    <span className="d-block fw-semibold mt-2">
                      {file ? file.name : 'Drag and drop a CSV file here, or click to choose'}
                    </span>
                    <span className="d-block small text-secondary">
                      {file ? formatBytes(file.size) : 'CSV (.csv or .txt), UTF-8 or Excel CSV'}
                    </span>
                    <span className="visually-hidden">CSV file</span>
                  </label>
                  <input
                    ref={fileInputRef}
                    id="dt-import-file"
                    type="file"
                    accept={CSV_ACCEPT}
                    className="visually-hidden"
                    onChange={(event) => chooseFile(event.target.files?.[0])}
                  />

                  {fileError && (
                    <div className="text-danger small mb-2" role="alert">{fileError}</div>
                  )}
                  {previewError && (
                    <div className="alert alert-danger mt-2 mb-2" role="alert">{previewError}</div>
                  )}

                  <div className="d-flex flex-wrap gap-2 mt-3">
                    <button
                      type="submit"
                      className="btn btn-primary"
                      disabled={!file || Boolean(fileError) || previewBusy || modulesState.status !== 'ready'}
                      aria-busy={previewBusy || undefined}
                    >
                      {previewBusy
                        ? <span className="spinner-border spinner-border-sm" aria-hidden="true" />
                        : <i className="bi bi-search" aria-hidden="true" />}{' '}
                      {previewBusy ? 'Validating…' : 'Preview & Validate'}
                    </button>
                    {(file || preview || commitResult) && (
                      <button type="button" className="btn btn-outline-secondary" onClick={resetImportFlow}>
                        Reset
                      </button>
                    )}
                  </div>
                </form>
              </div>
            </section>

            {preview && !commitResult && (
              <>
                <StatCardGroup label="Validation summary">
                  <StatCard label="Total rows" value={String(preview.counts?.total ?? 0)} />
                  <StatCard label="Valid" value={String(preview.counts?.valid ?? 0)} tone="success" />
                  <StatCard label="Invalid" value={String(preview.counts?.invalid ?? 0)} tone={preview.counts?.invalid ? 'danger' : null} />
                  <StatCard label="To create" value={String(preview.counts?.toCreate ?? 0)} tone="primary" />
                  <StatCard label="To update" value={String(preview.counts?.toUpdate ?? 0)} tone="info" />
                  <StatCard label="Unchanged" value={String(preview.counts?.unchanged ?? 0)} />
                </StatCardGroup>

                {preview.warnings?.length > 0 && (
                  <div className="alert alert-warning mb-0" role="status">
                    <strong>Warnings:</strong> {preview.warnings.join(' · ')}
                  </div>
                )}

                {preview.counts?.valid === 0 && (
                  <div className="alert alert-warning mb-0" role="status">
                    No valid rows are ready to import. Fix the errors below and upload again.
                  </div>
                )}

                <TableCard
                  title={`Preview: ${preview.fileName || file?.name || importModule}`}
                  count={filteredPreviewRows.length}
                  toolbar={(
                    <button
                      type="button"
                      className="btn btn-primary"
                      onClick={handleCommit}
                      disabled={commitBusy || (preview.counts?.valid ?? 0) === 0}
                      aria-busy={commitBusy || undefined}
                    >
                      {commitBusy
                        ? <span className="spinner-border spinner-border-sm" aria-hidden="true" />
                        : <i className="bi bi-check2-circle" aria-hidden="true" />}{' '}
                      {commitBusy ? 'Importing…' : 'Confirm Import'}
                    </button>
                  )}
                >
                  <FilterBar
                    label="Filter preview rows"
                    search={{
                      value: previewQuery,
                      onChange: setPreviewQuery,
                      label: 'Search preview rows',
                      placeholder: 'Search line, label, value or message',
                    }}
                    shown={filteredPreviewRows.length}
                    total={(preview.previewRows ?? []).length}
                    noun="preview rows"
                  >
                    <select
                      aria-label="Filter by result"
                      className="form-select form-select-sm filter-bar__control"
                      value={previewActionFilter}
                      onChange={(event) => setPreviewActionFilter(event.target.value)}
                    >
                      <option value="">All results</option>
                      {Object.entries(PREVIEW_ACTION).map(([key, meta]) => (
                        <option key={key} value={key}>{meta.label}</option>
                      ))}
                    </select>
                  </FilterBar>
                  <DataTable
                    caption="CSV import preview"
                    columns={previewColumns}
                    rows={filteredPreviewRows}
                    rowKey={(row) => `${row.row}-${row.action}`}
                    emptyText="No preview rows match these filters."
                  />
                </TableCard>

                {preview.errors?.length > 0 && (
                  <TableCard title="Validation Errors" count={preview.errors.length}>
                    <DataTable
                      caption="Line-by-line validation errors"
                      columns={errorColumns}
                      rows={preview.errors.map((err, idx) => ({ ...err, _errKey: `${err.row}-${err.field}-${idx}` }))}
                      rowKey={(row) => row._errKey}
                      emptyText="No errors."
                    />
                  </TableCard>
                )}

                {commitError && (
                  <div className="alert alert-danger mb-0" role="alert">{commitError}</div>
                )}
              </>
            )}

            {commitResult && (
              <section className="card">
                <div className="card-body stack-sm">
                  <div className="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h2 className="h6 mb-0">
                      Import finished — Transfer #{commitResult.transferId}
                    </h2>
                    <StatusBadge variant={TRANSFER_STATUS[commitResult.status]?.variant ?? 'secondary'}>
                      {TRANSFER_STATUS[commitResult.status]?.label ?? commitResult.status}
                    </StatusBadge>
                  </div>

                  <StatCardGroup label="Import results">
                    <StatCard label="Total" value={String(commitResult.counts?.total ?? 0)} />
                    <StatCard label="Created" value={String(commitResult.counts?.created ?? 0)} tone="success" />
                    <StatCard label="Updated" value={String(commitResult.counts?.updated ?? 0)} tone="info" />
                    <StatCard label="Unchanged" value={String(commitResult.counts?.unchanged ?? 0)} />
                    <StatCard
                      label="Failed"
                      value={String(commitResult.counts?.failed ?? 0)}
                      tone={commitResult.counts?.failed ? 'danger' : null}
                    />
                  </StatCardGroup>

                  {commitResult.appLoginsCreated > 0 && (
                    <div className="alert alert-info mb-0" role="status">
                      {commitResult.appLoginsCreated} mobile app {commitResult.appLoginsCreated === 1 ? 'login was' : 'logins were'} created automatically for employees with email addresses.
                    </div>
                  )}

                  <div className="d-flex flex-wrap gap-2">
                    {commitResult.downloadUrl && (
                      <button
                        type="button"
                        className="btn btn-outline-primary"
                        onClick={() => handleHistoryDownload(commitResult.downloadUrl, commitResult.fileName || `${importModule}.csv`)}
                      >
                        <i className="bi bi-download" aria-hidden="true" /> Download Saved CSV
                      </button>
                    )}
                    {commitResult.errorDownloadUrl && (
                      <button
                        type="button"
                        className="btn btn-outline-danger"
                        onClick={() => handleHistoryDownload(commitResult.errorDownloadUrl, `${importModule}-errors.csv`)}
                      >
                        <i className="bi bi-exclamation-triangle" aria-hidden="true" /> Download Error CSV
                      </button>
                    )}
                    <button type="button" className="btn btn-outline-secondary" onClick={() => setTab('history')}>
                      <i className="bi bi-clock-history" aria-hidden="true" /> View in History
                    </button>
                    <button type="button" className="btn btn-primary" onClick={resetImportFlow}>
                      Import Another File
                    </button>
                  </div>
                </div>
              </section>
            )}
          </div>
        )}

        {activeTab === 'export' && (
          <div className="stack-md">
            <section className="card">
              <div className="card-body">
                <form onSubmit={handleExport} noValidate>
                  <div className="row g-3 align-items-end mb-3">
                    <div className="col-md-6 col-lg-5">
                      <label htmlFor="dt-export-module" className="form-label">Module</label>
                      <select
                        id="dt-export-module"
                        className="form-select"
                        value={exportModule}
                        onChange={(event) => handleExportModuleChange(event.target.value)}
                        disabled={modulesState.status !== 'ready'}
                      >
                        {modulesState.modules.filter((m) => m.supportsExport !== false).map((mod) => (
                          <option key={mod.key} value={mod.key}>{mod.label}</option>
                        ))}
                      </select>
                    </div>
                  </div>

                  {selectedExportMeta && (
                    <p className="small text-secondary mb-3">
                      <strong>Exported columns:</strong> {(selectedExportMeta.columns ?? []).join(', ')}
                      {(exportModule === 'employees' || exportModule === 'erp_users') && ' (passwords are never exported)'}
                    </p>
                  )}

                  {exportModule === 'bonus_calc' && (
                    <div className="row g-3 mb-3">
                      <div className="col-sm-6 col-lg-3">
                        <label htmlFor="dt-export-fy" className="form-label">Financial Year</label>
                        <select
                          id="dt-export-fy"
                          className="form-select"
                          value={exportFy}
                          onChange={(event) => {
                            setExportFy(event.target.value)
                            setExportEmployeeId('')
                          }}
                        >
                          {fyChoices.map((fy) => (
                            <option key={fy} value={fy}>{fy}</option>
                          ))}
                        </select>
                      </div>
                      <div className="col-sm-6 col-lg-3">
                        <label htmlFor="dt-export-month" className="form-label">Month (optional)</label>
                        <select
                          id="dt-export-month"
                          className="form-select"
                          value={exportMonth}
                          onChange={(event) => setExportMonth(event.target.value)}
                        >
                          <option value="">All months (Apr–Mar)</option>
                          {exportMonthChoices.map((opt) => (
                            <option key={opt.value} value={opt.value}>{opt.label}</option>
                          ))}
                        </select>
                      </div>
                      <div className="col-sm-6 col-lg-3">
                        <label htmlFor="dt-export-employee" className="form-label">Employee (optional)</label>
                        <select
                          id="dt-export-employee"
                          className="form-select"
                          value={exportEmployeeId}
                          onChange={(event) => setExportEmployeeId(event.target.value)}
                        >
                          <option value="">All employees</option>
                          {bonusEmployees.map((row) => (
                            <option key={row.employeeId} value={String(row.employeeId)}>
                              {row.employeeCode ? `${row.employeeCode} · ${row.employeeName}` : row.employeeName}
                            </option>
                          ))}
                        </select>
                      </div>
                      <div className="col-sm-6 col-lg-3">
                        <label htmlFor="dt-export-stockist" className="form-label">Stockist (optional)</label>
                        <select
                          id="dt-export-stockist"
                          className="form-select"
                          value={exportStockistId}
                          onChange={(event) => setExportStockistId(event.target.value)}
                        >
                          <option value="">All stockists</option>
                          {stockists.map((st) => (
                            <option key={st.id} value={String(st.id)}>
                              {st.code ? `${st.code} · ${st.name}` : st.name}
                            </option>
                          ))}
                        </select>
                      </div>
                    </div>
                  )}

                  {exportError && (
                    <div className="alert alert-danger mb-3" role="alert">{exportError}</div>
                  )}

                  {exportNotice && (
                    <div className="alert alert-success mb-3" role="status">
                      Exported <strong>{exportNotice.fileName}</strong>
                      {exportNotice.rowCount !== null && exportNotice.rowCount !== '' ? ` (${exportNotice.rowCount} rows)` : ''}.
                      {exportNotice.transferId ? ` Saved to History as Transfer #${exportNotice.transferId}.` : ''}
                    </div>
                  )}

                  <div className="d-flex flex-wrap gap-2">
                    <button
                      type="submit"
                      className="btn btn-primary"
                      disabled={exportBusy || modulesState.status !== 'ready'}
                      aria-busy={exportBusy || undefined}
                    >
                      {exportBusy
                        ? <span className="spinner-border spinner-border-sm" aria-hidden="true" />
                        : <i className="bi bi-download" aria-hidden="true" />}{' '}
                      {exportBusy ? 'Exporting…' : 'Export CSV'}
                    </button>
                    <button type="button" className="btn btn-outline-secondary" onClick={() => setTab('history')}>
                      <i className="bi bi-clock-history" aria-hidden="true" /> View History
                    </button>
                  </div>
                </form>
              </div>
            </section>
          </div>
        )}

        {activeTab === 'history' && (
          <div className="stack-md">
            {historyDownloadError && (
              <div className="alert alert-danger mb-0" role="alert">{historyDownloadError}</div>
            )}
            {historyState.status === 'error' && (
              <div className="alert alert-danger mb-0" role="alert">{historyState.error}</div>
            )}
            <TableCard
              title="Import & Export History"
              count={historyState.total}
              toolbar={(
                <button
                  type="button"
                  className="btn btn-sm btn-outline-secondary"
                  onClick={() => setHistoryTick((n) => n + 1)}
                >
                  <i className="bi bi-arrow-clockwise" aria-hidden="true" /> Refresh
                </button>
              )}
              footer={(
                <ListPager
                  total={historyState.total}
                  limit={historyState.perPage}
                  offset={(historyState.page - 1) * historyState.perPage}
                  onPage={setHistoryPage}
                  label="Transfer history pages"
                />
              )}
            >
              <FilterBar
                label="Filter transfer history"
                search={{
                  value: historySearch,
                  onChange: (value) => { setHistorySearch(value); setHistoryPage(1) },
                  label: 'Search transfer history',
                  placeholder: 'Search file name, module, status or user',
                }}
                chips={historyChips}
                onClearAll={() => {
                  setHistoryDirection('')
                  setHistoryModule('')
                  setHistorySearch('')
                  setHistoryPage(1)
                }}
                shown={historyState.items.length}
                total={historyState.total}
                noun="transfers"
              >
                <select
                  aria-label="Filter by direction"
                  className="form-select form-select-sm filter-bar__control"
                  value={historyDirection}
                  onChange={(event) => { setHistoryDirection(event.target.value); setHistoryPage(1) }}
                >
                  <option value="">All directions</option>
                  <option value="import">Import</option>
                  <option value="export">Export</option>
                </select>
                <select
                  aria-label="Filter by module"
                  className="form-select form-select-sm filter-bar__control"
                  value={historyModule}
                  onChange={(event) => { setHistoryModule(event.target.value); setHistoryPage(1) }}
                >
                  <option value="">All modules</option>
                  {modulesState.modules.map((mod) => (
                    <option key={mod.key} value={mod.key}>{mod.label}</option>
                  ))}
                </select>
              </FilterBar>

              {historyState.status === 'loading' && historyState.items.length === 0 ? (
                <div className="card-body"><LoadingIndicator label="Loading transfer history…" /></div>
              ) : (
                <DataTable
                  caption="Import and export history"
                  columns={historyColumns}
                  rows={historyState.items}
                  rowKey={(row) => row.id}
                  emptyText="No import or export transfers recorded yet."
                  emptyIcon="bi-arrow-down-up"
                />
              )}
            </TableCard>
          </div>
        )}
      </Tabs>
    </PageShell>
  )
}
