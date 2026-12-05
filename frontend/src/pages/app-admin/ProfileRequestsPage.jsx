import { useCallback, useEffect, useState } from 'react'
import TableCard from '../../components/TableCard.jsx'
import DataTable from '../../components/DataTable.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import ChangeValue from '../../components/ChangeValue.jsx'
import FormModal from '../../components/FormModal.jsx'
import ConfirmDialog from '../../components/ConfirmDialog.jsx'
import SearchableSelect from '../../components/SearchableSelect.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import {
  REQUEST_STATUS_OPTIONS,
  approveProfileRequest,
  fetchProfileRequests,
  rejectProfileRequest,
  rollupStatusVariant,
} from '../../data/appAdmin.js'
import { formatDateTime } from '../../data/selectors.js'
import { useRefreshOnFocus } from '../../hooks/useRefreshOnFocus.js'

/**
 * Profile tab of App Administration > App Requests (AppRequestsPage).
 * typeControl: the Profile / Password switch, shown at the top of the card.
 * onChanged: called after an approve or reject so the tab counts refresh.
 */
export default function ProfileRequestsPanel({ typeControl = null, onChanged }) {
  const [status, setStatus] = useState('pending')
  const [query, setQuery] = useState('')
  const [rows, setRows] = useState([])
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(true)
  const [approving, setApproving] = useState(null)
  const [rejecting, setRejecting] = useState(null)
  const [comment, setComment] = useState('')

  const reload = useCallback(async () => {
    const payload = await fetchProfileRequests(status)
    setRows(payload.requests ?? [])
    setError(null)
  }, [status])

  const quietReload = useCallback(() => {
    reload().catch(() => {})
  }, [reload])
  useRefreshOnFocus(quietReload)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    fetchProfileRequests(status)
      .then((payload) => { if (!cancelled) { setRows(payload.requests ?? []); setError(null) } })
      .catch((err) => { if (!cancelled) setError(err.message || 'Profile requests could not be loaded.') })
      .finally(() => { if (!cancelled) setLoading(false) })
    return () => { cancelled = true }
  }, [status])

  const shown = rows.filter((row) => {
    const hay = `${row.employeeName ?? ''} ${row.employeeCode ?? ''}`.toLowerCase()
    return hay.includes(query.trim().toLowerCase())
  })

  const columns = [
    { key: 'employeeName', header: 'Employee', sticky: 'start', title: (row) => `${row.employeeName ?? ''} ${row.employeeCode ?? ''}`.trim(), render: (row) => (
      <span>
        <strong>{row.employeeName}</strong>
        <span className="text-muted d-block">{row.employeeCode || '—'}</span>
      </span>
    ) },
    { key: 'changes', header: 'Requested changes', width: 'lg', render: (row) => (
      <div className="stack-sm">
        {(row.changes ?? []).map((change) => (
          <div key={change.field}>
            <span className="text-muted d-block">{change.label}</span>
            <ChangeValue from={change.from} to={change.to} />
          </div>
        ))}
        {(row.changes ?? []).length === 0 && '—'}
      </div>
    ) },
    { key: 'status', header: 'Status', nowrap: true, render: (row) => <StatusBadge variant={rollupStatusVariant(row.status)}>{row.status === 'pending' ? 'Pending' : row.status === 'approved' ? 'Approved' : 'Rejected'}</StatusBadge> },
    { key: 'createdAt', header: 'Requested', nowrap: true, render: (row) => formatDateTime(row.createdAt) },
    ...(status !== 'pending' ? [
      { key: 'reviewedAt', header: 'Reviewed', nowrap: true, render: (row) => (row.reviewedAt ? formatDateTime(row.reviewedAt) : '—') },
      { key: 'reviewComment', header: 'Review comment', width: 'lg', truncate: true, title: (row) => row.reviewComment || '', render: (row) => row.reviewComment || '—' },
    ] : []),
    { key: 'actions', header: 'Actions', sticky: 'end', render: (row) => row.status === 'pending' ? (
      <div className="table-actions">
        <span className="table-action" title="Approve">
          <button type="button" className="btn btn-sm btn-success btn-icon" aria-label={`Approve request for ${row.employeeName}`} onClick={() => setApproving(row)}>
            <i className="bi bi-check-lg" aria-hidden="true" />
          </button>
        </span>
        <span className="table-action" title="Reject">
          <button type="button" className="btn btn-sm btn-outline-danger btn-icon" aria-label={`Reject request for ${row.employeeName}`} onClick={() => { setComment(''); setRejecting(row) }}>
            <i className="bi bi-x-lg" aria-hidden="true" />
          </button>
        </span>
      </div>
    ) : null },
  ]

  return (
    <>
      {error && <div className="alert alert-danger" role="alert"><i className="bi bi-exclamation-octagon-fill" aria-hidden="true" /> {error}</div>}
      <TableCard title="Profile change requests" count={shown.length}>
        {typeControl}
        <FilterBar
          search={{ value: query, onChange: setQuery, label: 'Search requests', placeholder: 'Search by employee' }}
          chips={status && status !== 'pending' ? [{ key: 'status', label: `Status: ${REQUEST_STATUS_OPTIONS.find((item) => item.value === status)?.label}`, onRemove: () => setStatus('pending') }] : []}
          shown={shown.length}
          total={rows.length}
          noun="requests"
        >
          <SearchableSelect id="profile-status" className="filter-bar__control" label="Status" labelHidden ariaLabel="Status" value={status} onChange={(value) => setStatus(value || 'pending')} options={REQUEST_STATUS_OPTIONS} clearable={false} />
        </FilterBar>
        {loading ? <LoadingIndicator label="Loading profile requests" /> : (
          <DataTable scroll scrollAfter={0} columns={columns} rows={shown} caption="Profile change requests" emptyText="No profile requests in this status." emptyIcon="bi-person-gear" rowKey={(row) => row.id} />
        )}
      </TableCard>

      <ConfirmDialog
        open={Boolean(approving)}
        onClose={() => setApproving(null)}
        title="Apply these profile changes?"
        confirmLabel="Approve"
        variant="success"
        onConfirm={async () => { await approveProfileRequest(approving.id); await reload().catch(() => {}); onChanged?.() }}
      >
        The new values will replace the current employee record in the ERP.
      </ConfirmDialog>

      <FormModal
        open={Boolean(rejecting)}
        onClose={() => setRejecting(null)}
        title="Reject this profile request"
        submitLabel="Reject"
        renderForm={(formId) => (
          <form
            id={formId}
            className="stack-sm"
            onSubmit={async (event) => {
              event.preventDefault()
              await rejectProfileRequest(rejecting.id, comment.trim())
              setRejecting(null)
              await reload().catch(() => {})
              onChanged?.()
            }}
          >
            <label className="form-label" htmlFor="profile-reject-reason">Reason (optional)</label>
            <textarea id="profile-reject-reason" className="form-control" rows="4" value={comment} onChange={(event) => setComment(event.target.value)} />
          </form>
        )}
      />
    </>
  )
}
