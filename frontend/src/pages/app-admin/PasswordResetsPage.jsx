import { useEffect, useState } from 'react'
import TableCard from '../../components/TableCard.jsx'
import DataTable from '../../components/DataTable.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import ConfirmDialog from '../../components/ConfirmDialog.jsx'
import Modal from '../../components/Modal.jsx'
import SearchableSelect from '../../components/SearchableSelect.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import OneTimePasswordField from '../../components/OneTimePasswordField.jsx'
import { REQUEST_STATUS_OPTIONS, completeResetRequest, fetchResetRequests, rollupStatusVariant } from '../../data/appAdmin.js'
import { formatDateTime } from '../../data/selectors.js'

/**
 * Password tab of App Administration > App Requests (AppRequestsPage).
 * typeControl: the Profile / Password switch, shown at the top of the card.
 * onChanged: called after a reset is completed so the tab counts refresh.
 */
export default function PasswordResetsPanel({ typeControl = null, onChanged }) {
  const [status, setStatus] = useState('pending')
  const [query, setQuery] = useState('')
  const [rows, setRows] = useState([])
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(true)
  const [completing, setCompleting] = useState(null)
  const [issued, setIssued] = useState(null)

  async function reload() {
    const payload = await fetchResetRequests(status)
    setRows(payload.requests ?? [])
    setError(null)
  }

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    fetchResetRequests(status)
      .then((payload) => { if (!cancelled) { setRows(payload.requests ?? []); setError(null) } })
      .catch((err) => { if (!cancelled) setError(err.message || 'Reset requests could not be loaded.') })
      .finally(() => { if (!cancelled) setLoading(false) })
    return () => { cancelled = true }
  }, [status])

  const shown = rows.filter((row) => `${row.employeeName ?? ''} ${row.email ?? ''}`.toLowerCase().includes(query.trim().toLowerCase()))

  const columns = [
    { key: 'employeeName', header: 'Employee', sticky: 'start', render: (row) => (
      <span>
        <strong>{row.employeeName || '—'}</strong>
        <span className="text-muted d-block">{row.email}</span>
      </span>
    ) },
    { key: 'matched', header: 'Match', nowrap: true, render: (row) => row.matched ? 'Linked login' : 'No matching login' },
    { key: 'status', header: 'Status', nowrap: true, render: (row) => <StatusBadge variant={row.status === 'completed' ? 'success' : rollupStatusVariant(row.status)}>{row.status === 'completed' ? 'Completed' : 'Pending'}</StatusBadge> },
    { key: 'createdAt', header: 'Requested', nowrap: true, render: (row) => formatDateTime(row.createdAt) },
    ...(status !== 'pending' ? [{ key: 'completedAt', header: 'Completed', nowrap: true, render: (row) => formatDateTime(row.completedAt) }] : []),
    { key: 'actions', header: 'Actions', sticky: 'end', render: (row) => row.status === 'pending' ? (
      <div className="table-actions">
        <span className="table-action" title="Complete reset">
          <button type="button" className="btn btn-sm btn-primary btn-icon" aria-label={`Complete reset for ${row.employeeName || row.email}`} onClick={() => setCompleting(row)}>
            <i className="bi bi-key" aria-hidden="true" />
          </button>
        </span>
      </div>
    ) : null },
  ]

  return (
    <>
      {error && <div className="alert alert-danger" role="alert"><i className="bi bi-exclamation-octagon-fill" aria-hidden="true" /> {error}</div>}
      <TableCard title="Password reset requests" count={shown.length}>
        {typeControl}
        <FilterBar
          search={{ value: query, onChange: setQuery, label: 'Search reset requests', placeholder: 'Search by name or email' }}
          shown={shown.length}
          total={rows.length}
          noun="requests"
        >
          <SearchableSelect id="reset-status" className="filter-bar__control" label="Status" labelHidden ariaLabel="Status" value={status} onChange={(value) => setStatus(value || 'pending')} options={REQUEST_STATUS_OPTIONS.filter((item) => item.value !== 'approved' && item.value !== 'rejected').concat([{ value: 'completed', label: 'Completed' }])} clearable={false} />
        </FilterBar>
        {loading ? <LoadingIndicator label="Loading reset requests" /> : (
          <DataTable scroll scrollAfter={0} columns={columns} rows={shown} caption="App password reset requests" emptyText="No reset requests in this status." emptyIcon="bi-key" />
        )}
      </TableCard>

      <ConfirmDialog
        open={Boolean(completing)}
        onClose={() => setCompleting(null)}
        title="Issue a new one-time password?"
        confirmLabel="Complete reset"
        variant="primary"
        onConfirm={async () => {
          const result = await completeResetRequest(completing.id)
          await reload()
          onChanged?.()
          setIssued(result)
        }}
      >
        {completing?.matched
          ? 'This replaces the current app password with a new one-time password. The employee must change it at the next sign-in.'
          : 'No field login is linked to this email. The request will be marked complete without issuing a password.'}
      </ConfirmDialog>

      <Modal open={Boolean(issued)} onClose={() => setIssued(null)} title="Reset completed" footer={<button type="button" className="btn btn-primary" data-bs-dismiss="modal">Done</button>}>
        {issued?.oneTimePassword ? (
          <>
            <p>Share this one-time password with the employee. It is shown only while they still must change it.</p>
            <OneTimePasswordField value={issued.oneTimePassword} canReveal />
          </>
        ) : (
          <p className="mb-0">{issued?.matched === false
            ? 'The request was closed because no app login matched that email.'
            : 'A one-time password was issued. Ask a Super Admin to reveal it on the App Users list.'}</p>
        )}
      </Modal>
    </>
  )
}
