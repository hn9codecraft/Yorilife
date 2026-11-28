import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import DataTable from '../../components/DataTable.jsx'
import ExportCsvButton from '../../components/ExportCsvButton.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import FormModal from '../../components/FormModal.jsx'
import ConfirmDialog from '../../components/ConfirmDialog.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import SelectionBar from '../../components/SelectionBar.jsx'
import SearchableSelect from '../../components/SearchableSelect.jsx'
import TableSection from '../../components/TableSection.jsx'
import RateLegend from '../../components/RateLegend.jsx'
import { CellStack } from '../../components/TableCells.jsx'
import { LabelNote, MultiSelectField } from '../../components/FormField.jsx'
import useFormState from '../../hooks/useFormState.js'
import useRowSelection from '../../hooks/useRowSelection.js'
import usePermission from '../../data/usePermission.js'
import { api } from '../../api/client.js'
import { formatMoney } from '../../data/productList.js'
import { rateChangeSummary, ratePeriodsText } from '../../data/productRates.js'
import {
  BONUS_CSV,
  DEFAULT_FINANCIAL_YEAR,
  FY_MONTHS,
  bonusCsvRecord,
  fyMonthLabel,
  employeeOptionLabel,
  filterBonusRows,
  entryOpenText,
  financialYearOptions,
  isFinancialYear,
  lockedMonthText,
} from '../../data/bonusCalc.js'

const EMPTY_ROWS = []

function dash() {
  return <span className="bonus-month__empty">–</span>
}

function employeeOptions(employees) {
  return employees.map((employee) => ({
    value: String(employee.id),
    label: employeeOptionLabel(employee),
    keywords: [employee.employeeCode, employee.name].filter(Boolean),
  }))
}

function AddEmployeesForm({ formId, employees, onSave }) {
  const form = useFormState({ employeeIds: [] }, (values) => (
    values.employeeIds.length ? {} : { employeeIds: 'Choose at least one employee.' }
  ))

  return (
    <form
      id={formId}
      className="row g-3"
      noValidate
      onSubmit={form.handleSubmit((values) => onSave({ employeeIds: values.employeeIds }))}
    >
      <MultiSelectField
        id={form.fieldId('employeeIds')}
        label={<LabelNote label="Employees" note="from Employee List" />}
        ariaLabel="Employees"
        value={form.values.employeeIds}
        onChange={form.set('employeeIds')}
        options={employeeOptions(employees)}
        placeholder="None selected"
        emptyText="No employees to add. Everyone active is already on this financial year, or the Employee List is empty."
        error={form.errors.employeeIds}
      />
    </form>
  )
}

function EditEmployeeForm({ formId, row, employees, onSave }) {
  const form = useFormState(
    { employeeId: String(row.employeeId) },
    (values) => (values.employeeId ? {} : { employeeId: 'Choose an employee.' }),
  )

  return (
    <form
      id={formId}
      className="row g-3"
      noValidate
      onSubmit={form.handleSubmit((values) => onSave({ employeeId: values.employeeId }))}
    >
      <SearchableSelect
        id={form.fieldId('employeeId')}
        label={<LabelNote label="Employee" note="from Employee List" />}
        ariaLabel="Employee"
        value={form.values.employeeId}
        onChange={form.set('employeeId')}
        options={employeeOptions(employees)}
        placeholder="Search name or employee code"
        noResultsText="No employee matches"
        error={form.errors.employeeId}
      />
    </form>
  )
}

export default function BonusCalcPage() {
  const canManage = usePermission('sales.manage')
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const requested = params.get('year') || DEFAULT_FINANCIAL_YEAR
  const year = isFinancialYear(requested) ? requested : DEFAULT_FINANCIAL_YEAR
  const [data, setData] = useState(null)
  const [status, setStatus] = useState('loading')
  const [error, setError] = useState(null)
  const [reloadToken, setReloadToken] = useState(0)
  const [query, setQuery] = useState('')
  const [adding, setAdding] = useState(false)
  const [editing, setEditing] = useState(null)
  const [deleting, setDeleting] = useState(null)
  const [deletingMany, setDeletingMany] = useState(false)

  useEffect(() => {
    const controller = new AbortController()
    setStatus('loading')
    setError(null)
    api(`/api/bonus-calc?financialYear=${encodeURIComponent(year)}`, { signal: controller.signal })
      .then((payload) => {
        setData(payload)
        setStatus('ready')
      })
      .catch((err) => {
        if (err.name === 'AbortError') return
        setError(err)
        setStatus('error')
      })
    return () => controller.abort()
  }, [year, reloadToken])

  const rows = data?.rows ?? EMPTY_ROWS
  const employees = data?.employees ?? []
  const taken = useMemo(() => new Set(rows.map((row) => String(row.employeeId))), [rows])
  const available = employees.filter((employee) => !taken.has(String(employee.id)))
  const shown = useMemo(() => filterBonusRows(rows, query), [rows, query])
  const selection = useRowSelection(canManage ? shown : EMPTY_ROWS)
  const years = financialYearOptions(data?.financialYear ? [data.financialYear] : [])
  // The lock icon marks months whose ENTRIES are locked (after the 15th of the next month, for everyone).
  // A month that has ended but still accepts entries is shown open; rate changes come from product Rate History.
  const lockedMonths = useMemo(() => new Set((data?.lockedMonths ?? []).map(Number)), [data])
  const entryOpen = useMemo(() => new Map((data?.entryOpenMonths ?? []).map((item) => [Number(item.month), item.deadlineLabel])), [data])
  const entryOpenNotes = useMemo(
    () => [...entryOpen].map(([month, deadline]) => `${fyMonthLabel(year, month)}: ${entryOpenText(deadline)}`),
    [entryOpen, year],
  )
  const rateChanges = data?.rateChanges ?? []
  const ratePeriods = data?.ratePeriods ?? []
  const periodsText = ratePeriodsText(ratePeriods)

  const columns = [
    {
      key: 'employee',
      header: 'Employee',
      sticky: 'start',
      title: (row) => [row.employeeName, row.employeeCode || `ID ${row.employeeId}`].filter(Boolean).join(' · '),
      render: (row) => (
        <CellStack strong primary={row.employeeName} secondary={row.employeeCode || `ID ${row.employeeId}`} />
      ),
    },
    ...FY_MONTHS.map((month) => {
      const locked = lockedMonths.has(month.value)
      const openTill = entryOpen.get(month.value)
      const change = rateChanges.find((item) => item.month === month.value)
      const shortLabel = fyMonthLabel(year, month.value, { short: true })
      const fullLabel = fyMonthLabel(year, month.value)
      return {
        key: month.short,
        header: shortLabel,
        headerNode: (
          <span className="bonus-month-head">
            {locked && <i className="bi bi-lock-fill bonus-month-head__lock" title={lockedMonthText(fullLabel, null)} aria-hidden="true" />}
            {openTill && <i className="bi bi-unlock-fill bonus-month-head__open" title={`${fullLabel}: ${entryOpenText(openTill)}`} aria-hidden="true" />}
            {shortLabel}
            {change && <i className="bi bi-tag-fill bonus-month-head__rate" title={`New rates from ${change.label}: ${rateChangeSummary(change)}`} aria-hidden="true" />}
            {locked && <span className="visually-hidden"> (locked)</span>}
            {openTill && <span className="visually-hidden"> ({entryOpenText(openTill).toLowerCase()})</span>}
            {change && <span className="visually-hidden"> (new rates from {change.label})</span>}
          </span>
        ),
        width: 'money',
        nowrap: true,
        render: (row) => {
          const amount = row.months?.[String(month.value)] ?? null
          const label = amount == null
            ? `Open ${fullLabel} for ${row.employeeName}, no figures yet`
            : `Open ${fullLabel} for ${row.employeeName}`
          return (
            <button
              type="button"
              className="bonus-month"
              aria-label={label}
              onClick={() => navigate(`/sales/bonus-calc/${year}/${row.employeeId}/${month.value}`)}
            >
              {amount == null ? dash() : formatMoney(amount)}
            </button>
          )
        },
      }
    }),
    {
      key: 'total',
      header: 'Total',
      width: 'money',
      nowrap: true,
      sticky: 'end',
      render: (row) => (row.total == null ? dash() : formatMoney(row.total)),
    },
    ...(canManage ? [{
      key: 'actions',
      header: 'Actions',
      align: 'end',
      nowrap: true,
      sticky: 'end',
      render: (row) => (
        <div className="table-actions">
          <button type="button" className="btn btn-sm btn-outline-secondary btn-icon" aria-label={`Edit ${row.employeeName}`} title="Edit" onClick={() => setEditing(row)}>
            <i className="bi bi-pencil" aria-hidden="true" />
          </button>
          <button type="button" className="btn btn-sm btn-outline-danger btn-icon" aria-label={`Delete ${row.employeeName}`} title="Delete" onClick={() => setDeleting(row)}>
            <i className="bi bi-trash" aria-hidden="true" />
          </button>
        </div>
      ),
    }] : []),
  ]

  const editChoices = editing
    ? employees.filter((employee) => String(employee.id) === String(editing.employeeId) || !taken.has(String(employee.id)))
    : []

  return (
    <PageShell
      actions={canManage && (
        <button type="button" className="btn btn-primary" onClick={() => setAdding(true)}>
          <i className="bi bi-plus-lg" aria-hidden="true" /> Add Employee
        </button>
      )}
    >
      {status === 'loading' && <LoadingIndicator label="Loading Bonus Calc…" />}
      {status === 'error' && (
        <div className="alert alert-danger" role="alert">
          <i className="bi bi-exclamation-octagon-fill" aria-hidden="true" />
          <div>
            {error?.message || 'Bonus Calc could not be loaded.'}{' '}
            <button type="button" className="btn btn-sm btn-outline-danger ms-2" onClick={() => setReloadToken((token) => token + 1)}>Try again</button>
          </div>
        </div>
      )}
      {status === 'ready' && (
        <TableSection title={`Financial Year ${year}`} count={rows.length}>
          <FilterBar
            label="Filter Bonus Calc"
            search={{ value: query, onChange: setQuery, label: 'Search employees', placeholder: 'Search name or employee code' }}
            shown={shown.length}
            total={rows.length}
            noun="employees"
            actions={(
              <ExportCsvButton
                name={`${BONUS_CSV.filename}-${year}`}
                headers={BONUS_CSV.headers}
                auditKind="bonus_calc_csv"
                mask={false}
                records={shown.map((row) => bonusCsvRecord(row, periodsText))}
              />
            )}
          >
            <SearchableSelect
              id="bonus-calc-year"
              label="Financial year"
              labelHidden
              ariaLabel="Financial year"
              value={year}
              clearable={false}
              onChange={(value) => setParams(value ? { year: value } : {})}
              options={years.map((item) => ({ value: item, label: item }))}
              placeholder="Financial year"
              className="filter-bar__control"
            />
          </FilterBar>
          {canManage && <SelectionBar count={selection.count} onDelete={() => setDeletingMany(true)} onClear={selection.clear} />}
          <RateLegend periods={ratePeriods} changes={rateChanges} entryLocked={lockedMonths.size > 0} entryOpen={entryOpenNotes} />
          <div className="bonus-year">
          <DataTable
            caption={`Financial Year ${year}`}
            striped
            scroll
            scrollAfter={0}
            selection={canManage ? {
              isSelected: (row) => selection.isSelected(row.id),
              onToggle: (row) => selection.toggle(row.id),
              onToggleAll: selection.toggleAll,
              allSelected: selection.allSelected,
              indeterminate: selection.indeterminate,
              label: (row) => `Select ${row.employeeName}`,
            } : null}
            columns={columns}
            rows={shown}
            emptyIcon={rows.length ? 'bi-funnel' : 'bi-calculator'}
            emptyText={rows.length ? 'No employees match your search' : `No employees in Financial Year ${year}`}
            emptyHint={rows.length ? 'Change the search to see more employees.' : 'Add employees from the Sales Office Employee List. Removing someone here does not delete the employee.'}
            emptyAction={rows.length
              ? <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => setQuery('')}>Clear search</button>
              : canManage && (
                <button type="button" className="btn btn-primary btn-sm" onClick={() => setAdding(true)}>
                  <i className="bi bi-plus-lg" aria-hidden="true" /> Add Employee
                </button>
              )}
          />
          </div>
        </TableSection>
      )}

      <FormModal
        size="lg"
        variant="wide"
        open={adding}
        onClose={() => setAdding(false)}
        title="Add employees"
        submitLabel="Add"
        renderForm={(formId) => (
          <AddEmployeesForm
            key={year}
            formId={formId}
            employees={available}
            onSave={async (values) => {
              const payload = await api('/api/bonus-calc/rows', {
                method: 'POST',
                body: { financialYear: year, employeeIds: values.employeeIds },
              })
              setData(payload)
              setAdding(false)
            }}
          />
        )}
      />

      <FormModal
        size="lg"
        variant="wide"
        open={Boolean(editing)}
        onClose={() => setEditing(null)}
        title="Edit employee"
        renderForm={(formId) => editing && (
          <EditEmployeeForm
            key={editing.id}
            formId={formId}
            row={editing}
            employees={editChoices}
            onSave={async (values) => {
              const payload = await api(`/api/bonus-calc/rows/${editing.id}`, {
                method: 'PATCH',
                body: values,
              })
              setData(payload)
              setEditing(null)
            }}
          />
        )}
      />

      <ConfirmDialog
        open={Boolean(deleting)}
        onClose={() => setDeleting(null)}
        title="Remove from Bonus Calc"
        confirmLabel="Remove"
        onConfirm={async () => {
          const payload = await api(`/api/bonus-calc/rows/${deleting.id}/delete`, { method: 'POST', body: {} })
          setData(payload)
        }}
      >
        Remove {deleting?.employeeName} from Financial Year {year}? The employee stays on the Employee List. Month figures already entered are kept if you add them again.
      </ConfirmDialog>

      <ConfirmDialog
        open={deletingMany}
        onClose={() => setDeletingMany(false)}
        title="Remove from Bonus Calc"
        confirmLabel="Delete selected"
        onConfirm={async () => {
          const payload = await api('/api/bonus-calc/rows/delete', {
            method: 'POST',
            body: { financialYear: year, ids: selection.selectedIds },
          })
          setData(payload)
          selection.clear()
        }}
      >
        Remove {selection.count} {selection.count === 1 ? 'employee' : 'employees'} from Financial Year {year}? They stay on the Employee List. Month figures already entered are kept if you add them again.
      </ConfirmDialog>
    </PageShell>
  )
}
