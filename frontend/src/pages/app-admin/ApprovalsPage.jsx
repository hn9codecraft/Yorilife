import { useCallback, useEffect, useMemo, useState } from 'react'
import { useNavigate } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import TableCard from '../../components/TableCard.jsx'
import DataTable from '../../components/DataTable.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import SearchableSelect from '../../components/SearchableSelect.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import {
  ROLLUP_STATUS_OPTIONS,
  approvalDetailPath,
  fetchOverview,
  rollupStatusLabel,
} from '../../data/appAdmin.js'
import { useRefreshOnFocus } from '../../hooks/useRefreshOnFocus.js'

const EMPTY_FILTERS = { monthStart: '', status: '', employeeId: '', managerId: '', stockistId: '', headquartersId: '', q: '' }

export default function ApprovalsPage() {
  const navigate = useNavigate()
  const [filters, setFilters] = useState(EMPTY_FILTERS)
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
    fetchOverview(query)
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
  }, [filters.monthStart, filters.status, filters.employeeId, filters.managerId, filters.stockistId, filters.headquartersId])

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

  const columns = [
    { key: 'employeeName', header: 'Employee', sticky: 'start', render: (row) => (
      <span>
        <strong>{row.employeeName}</strong>
        <span className="text-muted d-block">{[row.employeeCode, row.designation].filter(Boolean).join(' · ')}</span>
      </span>
    ) },
    { key: 'managers', header: 'Manager', truncate: true, render: (row) => (row.managers ?? []).map((item) => item.name).filter(Boolean).join(', ') || '—' },
    { key: 'stockists', header: 'Stockists', truncate: true, render: (row) => (row.stockists ?? []).map((item) => item.name).filter(Boolean).join(', ') || '—' },
    { key: 'actions', header: 'Actions', sticky: 'end', render: (row) => (
      <div className="table-actions">
        <button
          type="button"
          className="btn btn-sm btn-outline-primary"
          aria-label={`View ${row.employeeName}`}
          onClick={(event) => { event.stopPropagation(); navigate(approvalDetailPath(row)) }}
        >
          View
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
            scroll
            scrollAfter={0}
            columns={columns}
            rows={rows}
            caption="Employee submissions for the selected month"
            emptyText="No employees match these filters."
            emptyHint="Try a different month or clear the filters."
            emptyIcon="bi-clipboard-check"
            onRowClick={(row) => navigate(approvalDetailPath(row))}
            rowKey={(row) => `${row.employeeId}-${row.monthStart}`}
          />
        )}
      </TableCard>
    </PageShell>
  )
}
