import { useCallback, useEffect, useMemo, useState } from 'react'
import { useLocation, useSearchParams } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import TableCard from '../../components/TableCard.jsx'
import DataTable from '../../components/DataTable.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import SearchableSelect from '../../components/SearchableSelect.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import Modal from '../../components/Modal.jsx'
import ApprovalMonthDetail from './ApprovalMonthDetail.jsx'
import {
  ROLLUP_STATUS_OPTIONS,
  fetchOverview,
  rollupStatusLabel,
} from '../../data/appAdmin.js'
import { useRefreshOnFocus } from '../../hooks/useRefreshOnFocus.js'

const EMPTY_FILTERS = { monthStart: '', status: '', employeeId: '', managerId: '', stockistId: '', headquartersId: '', q: '' }

export default function ApprovalsPage() {
  // A link such as ?financialYear=2026-27&employeeId=12&month=11&stockistId=4 (from the bell)
  // opens that month with that employee's pop-up open (on that stockist's tab when given).
  const [searchParams] = useSearchParams()
  const location = useLocation()
  const linkYear = searchParams.get('financialYear') ?? ''
  const linkMonth = searchParams.get('month') ?? ''
  const linkEmployee = searchParams.get('employeeId') ?? ''
  const linkStockist = searchParams.get('stockistId') ?? ''
  const linkTarget = () => (linkEmployee && linkYear && linkMonth
    ? { financialYear: linkYear, employeeId: linkEmployee, month: linkMonth, stockistId: linkStockist || null, name: null, seq: Date.now() }
    : null)
  const [filters, setFilters] = useState(EMPTY_FILTERS)
  // The employee whose month is in the pop-up. `dialog` stays set while the pop-up fades out.
  const [dialog, setDialog] = useState(linkTarget)
  const [dialogOpen, setDialogOpen] = useState(() => Boolean(linkTarget()))
  const [dialogName, setDialogName] = useState(null)
  const [dialogMonthLabel, setDialogMonthLabel] = useState(null)
  // A new link while this screen is already open (e.g. another bell notice) jumps to that month and row.
  // The location key changes on every click, so opening the same notice again re-opens its row.
  const linkKey = `${linkYear}|${linkMonth}|${linkEmployee}|${linkStockist}|${linkEmployee ? location.key : ''}`
  const [seenLink, setSeenLink] = useState(linkKey)
  if (seenLink !== linkKey) {
    setSeenLink(linkKey)
    setFilters(EMPTY_FILTERS)
    const target = linkTarget()
    if (target) {
      setDialog(target)
      setDialogName(null)
      setDialogMonthLabel(null)
      setDialogOpen(true)
    }
  }
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(true)

  const quietReload = useCallback(() => {
    const { monthStart, status, employeeId, managerId, stockistId, headquartersId } = filters
    fetchOverview({ monthStart, status, employeeId, managerId, stockistId, headquartersId })
      .then((payload) => {
        setData(payload)
        setError(null)
      })
      .catch(() => {})
  }, [filters.monthStart, filters.status, filters.employeeId, filters.managerId, filters.stockistId, filters.headquartersId])
  useRefreshOnFocus(quietReload)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    const { q, ...query } = filters
    const linked = !query.monthStart && linkYear && linkMonth ? { financialYear: linkYear, month: linkMonth } : {}
    fetchOverview({ ...query, ...linked })
      .then((payload) => {
        if (cancelled) return
        setData(payload)
        setError(null)
        if (!filters.monthStart && payload.month?.monthStart) {
          setFilters((current) => ({ ...current, monthStart: payload.month.monthStart }))
        }
      })
      .catch((err) => {
        if (!cancelled) setError(err.message || 'The approval queue could not be loaded.')
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => { cancelled = true }
  }, [filters.monthStart, filters.status, filters.employeeId, filters.managerId, filters.stockistId, filters.headquartersId, linkYear, linkMonth])

  const options = data?.options ?? { months: [], employees: [], managers: [], stockists: [], headquarters: [] }
  const rows = useMemo(() => {
    const list = data?.employees ?? []
    const q = filters.q.trim().toLowerCase()
    if (!q) return list
    return list.filter((row) => `${row.employeeName} ${row.employeeCode ?? ''} ${row.designation ?? ''}`.toLowerCase().includes(q))
  }, [data, filters.q])

  const chips = [
    filters.status && { key: 'status', label: `Status: ${rollupStatusLabel(filters.status)}`, onRemove: () => setFilters((c) => ({ ...c, status: '' })) },
    filters.employeeId && { key: 'employee', label: `Employee: ${options.employees.find((item) => String(item.id) === String(filters.employeeId))?.name ?? filters.employeeId}`, onRemove: () => setFilters((c) => ({ ...c, employeeId: '' })) },
    filters.managerId && { key: 'manager', label: `Manager: ${options.managers.find((item) => String(item.id) === String(filters.managerId))?.name ?? filters.managerId}`, onRemove: () => setFilters((c) => ({ ...c, managerId: '' })) },
    filters.stockistId && { key: 'stockist', label: `Stockist: ${options.stockists.find((item) => String(item.id) === String(filters.stockistId))?.name ?? filters.stockistId}`, onRemove: () => setFilters((c) => ({ ...c, stockistId: '' })) },
    filters.headquartersId && { key: 'hq', label: `HQ: ${options.headquarters.find((item) => String(item.id) === String(filters.headquartersId))?.name ?? filters.headquartersId}`, onRemove: () => setFilters((c) => ({ ...c, headquartersId: '' })) },
  ].filter(Boolean)

  const monthLabel = options.months.find((item) => item.monthStart === (filters.monthStart || data?.month?.monthStart))?.label
    ?? data?.month?.label

  const openDialog = (row) => {
    setDialog({ financialYear: row.financialYear, employeeId: row.employeeId, month: row.month, stockistId: null, name: row.employeeName, seq: Date.now() })
    setDialogName(row.employeeName)
    setDialogMonthLabel(null)
    setDialogOpen(true)
  }
  const closeDialog = useCallback(() => setDialogOpen(false), [])
  const onDialogLoaded = useCallback((payload) => {
    const name = payload?.employee?.name ?? payload?.employee?.fullName
    if (name) setDialogName(name)
    if (payload?.month?.label) setDialogMonthLabel(payload.month.label)
  }, [])
  const dialogMonth = dialog
    ? (dialogMonthLabel ?? options.months.find((item) => String(item.financialYear) === String(dialog.financialYear) && String(item.month) === String(dialog.month))?.label
      ?? (String(data?.month?.financialYear) === String(dialog.financialYear) && String(data?.month?.month) === String(dialog.month) ? data?.month?.label : null))
    : null
  const dialogTitle = [dialogName || dialog?.name || 'Employee', dialogMonth].filter(Boolean).join(' · ')

  const columns = [
    { key: 'employeeName', header: 'Employee', sticky: 'start', render: (row) => (
      <span>
        <strong>{row.employeeName}</strong>
        <span className="text-muted d-block">{[row.employeeCode, row.designation].filter(Boolean).join(' · ')}</span>
      </span>
    ) },
    { key: 'submitted', header: 'Submitted', width: 'compact', align: 'end', nowrap: true, render: (row) => row.counts?.submitted ?? 0 },
    { key: 'pending', header: 'Pending', width: 'compact', align: 'end', nowrap: true, render: (row) => row.counts?.pending ?? 0 },
    { key: 'actions', header: 'Actions', sticky: 'end', render: (row) => (
      <div className="table-actions">
        <button
          type="button"
          className="btn btn-sm btn-outline-primary"
          aria-haspopup="dialog"
          aria-label={`View ${row.employeeName}`}
          onClick={(event) => { event.stopPropagation(); openDialog(row) }}
        >
          <i className="bi bi-eye" aria-hidden="true" /> View
        </button>
      </div>
    ) },
  ]

  return (
    <PageShell>
      {error && (
        <div className="alert alert-danger" role="alert">
          <i className="bi bi-exclamation-octagon-fill" aria-hidden="true" /> {error}
        </div>
      )}
      <TableCard title={monthLabel ? `Approvals · ${monthLabel}` : 'Approvals'} count={rows.length}>
        <FilterBar
          search={{ value: filters.q, onChange: (value) => setFilters((c) => ({ ...c, q: value })), label: 'Search employees', placeholder: 'Search by name or code' }}
          chips={chips}
          onClearAll={() => setFilters((c) => ({ ...EMPTY_FILTERS, monthStart: c.monthStart }))}
          shown={rows.length}
          total={(data?.employees ?? []).length}
          noun="employees"
        >
          <SearchableSelect
            id="approval-month"
            className="filter-bar__control"
            label="Month"
            labelHidden
            ariaLabel="Month"
            value={filters.monthStart || data?.month?.monthStart || ''}
            onChange={(value) => setFilters((c) => ({ ...c, monthStart: value }))}
            options={(options.months ?? []).map((item) => ({ value: item.monthStart, label: item.label }))}
            clearable={false}
          />
          <SearchableSelect id="approval-status" className="filter-bar__control" label="Status" labelHidden ariaLabel="Status" value={filters.status} onChange={(value) => setFilters((c) => ({ ...c, status: value ?? '' }))} options={ROLLUP_STATUS_OPTIONS.filter((item) => item.value !== '').map((item) => ({ value: item.value, label: item.label }))} placeholder="All statuses" />
          <SearchableSelect id="approval-employee" className="filter-bar__control" label="Employee" labelHidden ariaLabel="Employee" value={filters.employeeId} onChange={(value) => setFilters((c) => ({ ...c, employeeId: value ?? '' }))} options={(options.employees ?? []).map((item) => ({ value: String(item.id), label: item.name }))} placeholder="All employees" />
          <SearchableSelect id="approval-manager" className="filter-bar__control" label="Manager" labelHidden ariaLabel="Manager" value={filters.managerId} onChange={(value) => setFilters((c) => ({ ...c, managerId: value ?? '' }))} options={(options.managers ?? []).map((item) => ({ value: String(item.id), label: item.name }))} placeholder="All managers" />
          <SearchableSelect id="approval-stockist" className="filter-bar__control" label="Stockist" labelHidden ariaLabel="Stockist" value={filters.stockistId} onChange={(value) => setFilters((c) => ({ ...c, stockistId: value ?? '' }))} options={(options.stockists ?? []).map((item) => ({ value: String(item.id), label: item.name }))} placeholder="All stockists" />
          <SearchableSelect id="approval-hq" className="filter-bar__control" label="Headquarters" labelHidden ariaLabel="Headquarters" value={filters.headquartersId} onChange={(value) => setFilters((c) => ({ ...c, headquartersId: value ?? '' }))} options={(options.headquarters ?? []).map((item) => ({ value: String(item.id), label: item.name }))} placeholder="All headquarters" />
        </FilterBar>
        {loading && !data ? <LoadingIndicator label="Loading approvals" /> : (
          <DataTable
            columns={columns}
            rows={rows}
            caption="Employee submissions for the selected month"
            emptyText="No employees match these filters."
            emptyHint="Try a different month or clear the filters."
            emptyIcon="bi-clipboard-check"
            onRowClick={openDialog}
            rowKey={(row) => `${row.employeeId}-${row.monthStart}`}
          />
        )}
      </TableCard>
      <Modal open={dialogOpen} onClose={closeDialog} title={dialogTitle} size="xl">
        {dialog && (
          <ApprovalMonthDetail
            key={`${dialog.employeeId}-${dialog.seq}`}
            financialYear={dialog.financialYear}
            employeeId={dialog.employeeId}
            month={dialog.month}
            initialStockistId={dialog.stockistId}
            onChanged={quietReload}
            onLoaded={onDialogLoaded}
          />
        )}
      </Modal>
    </PageShell>
  )
}
