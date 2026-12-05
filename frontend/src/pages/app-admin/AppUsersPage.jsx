import { useEffect, useState } from 'react'
import PageShell from '../../components/PageShell.jsx'
import TableCard from '../../components/TableCard.jsx'
import DataTable from '../../components/DataTable.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import { StatCard, StatCardGroup } from '../../components/StatCard.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import ConfirmDialog from '../../components/ConfirmDialog.jsx'
import Modal from '../../components/Modal.jsx'
import SearchableSelect from '../../components/SearchableSelect.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import OneTimePasswordField from '../../components/OneTimePasswordField.jsx'
import useAuth from '../../auth/useAuth.js'
import {
  LOGIN_STATUS_OPTIONS,
  fetchAppUsers,
  loginStatusLabel,
  loginStatusVariant,
  provisionAppLogin,
  revealOneTimePassword,
} from '../../data/appAdmin.js'
import { formatDateTime } from '../../data/selectors.js'

export default function AppUsersPage() {
  const { user } = useAuth()
  const isSuper = user?.role?.slug === 'super_admin'
  const [status, setStatus] = useState('')
  const [query, setQuery] = useState('')
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(true)
  const [confirm, setConfirm] = useState(null)
  const [issued, setIssued] = useState(null)
  const [revealed, setRevealed] = useState({})

  async function reload() {
    const payload = await fetchAppUsers({ status, q: query })
    setData(payload)
    setError(null)
    return payload
  }

  useEffect(() => {
    let cancelled = false
    const handle = window.setTimeout(() => {
      setLoading(true)
      fetchAppUsers({ status, q: query })
        .then((payload) => { if (!cancelled) { setData(payload); setError(null) } })
        .catch((err) => { if (!cancelled) setError(err.message || 'App users could not be loaded.') })
        .finally(() => { if (!cancelled) setLoading(false) })
    }, query ? 200 : 0)
    return () => { cancelled = true; window.clearTimeout(handle) }
  }, [status, query])

  const rows = data?.users ?? []
  const counts = data?.counts ?? {}
  const canReveal = Boolean(data?.canRevealOneTimePassword || isSuper)

  const columns = [
    { key: 'name', header: 'Employee', render: (row) => (
      <span>
        <strong>{row.name}</strong>
        <span className="text-muted d-block">{[row.employeeCode, row.designation].filter(Boolean).join(' · ')}</span>
      </span>
    ) },
    { key: 'email', header: 'Login ID', render: (row) => (
      <span>
        {row.email || '—'}
        {row.lastLoginAt ? <span className="text-muted d-block">Last {formatDateTime(row.lastLoginAt)}</span> : null}
      </span>
    ) },
    { key: 'loginStatus', header: 'App login', nowrap: true, render: (row) => <StatusBadge variant={loginStatusVariant(row.loginStatus)}>{loginStatusLabel(row.loginStatus)}</StatusBadge> },
    { key: 'oneTime', header: 'One-time', render: (row) => {
      if (!canReveal) {
        return row.hasStoredOneTimePassword ? (
          <span title="Ask a Super Admin to reveal the one-time password.">
            <StatusBadge variant="info">Stored</StatusBadge>
          </span>
        ) : '—'
      }
      if (row.loginStatus !== 'mustChangePassword') return '—'
      return (
        <OneTimePasswordField
          compact
          name={row.name}
          value={revealed[row.id] ?? null}
          canReveal={row.canRevealOneTimePassword}
          onReveal={async () => {
            const payload = await revealOneTimePassword(row.id)
            setRevealed((current) => ({ ...current, [row.id]: payload.oneTimePassword }))
          }}
        />
      )
    } },
    { key: 'actions', header: 'Actions', render: (row) => (
      <div className="table-actions">
        {(row.loginStatus === 'noLogin') && (
          <span className="table-action" title={row.email ? 'Create an app login' : 'Add an email on the employee record first'}>
            <button type="button" className="btn btn-sm btn-primary btn-icon" disabled={!row.email} aria-label={`Create an app login for ${row.name}`} onClick={() => setConfirm({ type: 'provision', row })}>
              <i className="bi bi-person-plus" aria-hidden="true" />
            </button>
          </span>
        )}
        {row.userId && row.loginStatus !== 'noLogin' && row.loginStatus !== 'noEmail' && (
          <span className="table-action" title="Reset password">
            <button type="button" className="btn btn-sm btn-outline-secondary btn-icon" aria-label={`Reset password for ${row.name}`} onClick={() => setConfirm({ type: 'reset', row })}>
              <i className="bi bi-key" aria-hidden="true" />
            </button>
          </span>
        )}
      </div>
    ) },
  ]

  return (
    <PageShell>
      {error && <div className="alert alert-danger" role="alert"><i className="bi bi-exclamation-octagon-fill" aria-hidden="true" /> {error}</div>}
      <StatCardGroup label="App logins">
        <StatCard label="All employees" value={counts.all ?? 0} tone="primary" />
        <StatCard label="Active" value={counts.active ?? 0} tone="success" />
        <StatCard label="Must change password" value={counts.mustChangePassword ?? 0} tone="warning" />
        <StatCard label="Disabled / left" value={counts.disabled ?? 0} tone="secondary" />
        <StatCard label="No login" value={counts.noLogin ?? 0} tone="info" />
        <StatCard label="No email" value={counts.noEmail ?? 0} tone="danger" />
      </StatCardGroup>
      <TableCard title="App users" count={rows.length}>
        <FilterBar
          search={{ value: query, onChange: setQuery, label: 'Search app users', placeholder: 'Search by name, code or email' }}
          chips={status ? [{ key: 'status', label: loginStatusLabel(status), onRemove: () => setStatus('') }] : []}
          onClearAll={() => { setStatus(''); setQuery('') }}
          shown={rows.length}
          total={counts.all ?? rows.length}
          noun="employees"
        >
          <SearchableSelect id="user-status" className="filter-bar__control" label="Login status" labelHidden ariaLabel="Login status" value={status} onChange={(value) => setStatus(value ?? '')} options={LOGIN_STATUS_OPTIONS.filter((item) => item.value)} placeholder="All login statuses" />
        </FilterBar>
        {loading && !data ? <LoadingIndicator label="Loading app users" /> : (
          <DataTable scroll scrollAfter={0} columns={columns} rows={rows} caption="Sales employees and their app logins" emptyText="No employees match these filters." emptyIcon="bi-person-vcard" />
        )}
      </TableCard>

      <ConfirmDialog
        open={Boolean(confirm)}
        onClose={() => setConfirm(null)}
        title={confirm?.type === 'provision' ? 'Create an app login?' : 'Reset the one-time password?'}
        confirmLabel={confirm?.type === 'provision' ? 'Provision login' : 'Reset password'}
        variant="primary"
        onConfirm={async () => {
          const result = await provisionAppLogin(confirm.row.id)
          await reload()
          setIssued({ ...result, name: confirm.row.name, type: confirm.type })
          if (result.oneTimePassword) {
            setRevealed((current) => ({ ...current, [confirm.row.id]: result.oneTimePassword }))
          }
        }}
      >
        {confirm?.type === 'provision'
          ? `A field-staff login will be created for ${confirm.row.name}. They must change the one-time password at first sign-in.`
          : confirm ? `A new one-time password will be issued for ${confirm.row.name}. Their previous password will no longer work.` : null}
      </ConfirmDialog>

      <Modal open={Boolean(issued)} onClose={() => setIssued(null)} title={issued?.type === 'provision' ? 'Login created' : 'Password reset'} footer={<button type="button" className="btn btn-primary" data-bs-dismiss="modal">Done</button>}>
        {issued?.oneTimePassword ? (
          <>
            <p>Share this one-time password with {issued.name}. It will stay available here only until they choose their own password.</p>
            <OneTimePasswordField value={issued.oneTimePassword} canReveal />
          </>
        ) : (
          <p className="mb-0">The login was updated. Ask a Super Admin to reveal the one-time password from this list.</p>
        )}
      </Modal>
    </PageShell>
  )
}
