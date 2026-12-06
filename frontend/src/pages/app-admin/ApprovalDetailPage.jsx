import { useCallback, useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import TableCard from '../../components/TableCard.jsx'
import DataTable from '../../components/DataTable.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import FormModal from '../../components/FormModal.jsx'
import Modal from '../../components/Modal.jsx'
import { StatCard, StatCardGroup } from '../../components/StatCard.jsx'
import ConfirmDialog from '../../components/ConfirmDialog.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import {
  addEntryComment,
  approveEntry,
  bulkApproveEntries,
  bulkRejectEntries,
  fetchApprovalDetail,
  historyEventLabel,
  historyRoleLabel,
  rejectEntry,
  rollupStatusLabel,
  rollupStatusVariant,
} from '../../data/appAdmin.js'
import { formatQuantity } from '../../data/bonusCalc.js'
import { formatDateTime } from '../../data/selectors.js'
import { useRefreshOnFocus } from '../../hooks/useRefreshOnFocus.js'

function entryIdOf(item) {
  return item?.entry?.id ?? null
}

function RowAction({ label, icon, variant, disabled, reason, onClick }) {
  const title = disabled ? (reason || `${label} is not available`) : label
  return (
    <span className="table-action" title={title}>
      <button
        type="button"
        className={`btn btn-sm ${variant} btn-icon`}
        disabled={disabled}
        aria-label={disabled ? `${label}. ${title}` : label}
        onClick={(event) => { event.stopPropagation(); onClick() }}
      >
        <i className={`bi ${icon}`} aria-hidden="true" />
      </button>
    </span>
  )
}

function ProductStatus({ item, onOpenHistory }) {
  const label = rollupStatusLabel(item.status)
  const badge = <StatusBadge variant={rollupStatusVariant(item.status)}>{label}</StatusBadge>
  return (
    <span className="d-inline-flex flex-wrap gap-1 align-items-center">
      {item.entry?.id ? (
        <button
          type="button"
          className="btn btn-link p-0 border-0 text-decoration-none"
          title="Show history"
          aria-label={`${label}. Show history of ${item.product?.name ?? 'this product'}`}
          onClick={(event) => { event.stopPropagation(); onOpenHistory(item) }}
        >
          {badge}
        </button>
      ) : badge}
      {item.entry?.isLate && <StatusBadge variant="warning">Late</StatusBadge>}
      {item.entry?.isEscalated && <StatusBadge variant="danger">Escalated</StatusBadge>}
    </span>
  )
}

export default function ApprovalDetailPage() {
  const { financialYear, employeeId, month } = useParams()
  const navigate = useNavigate()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(true)
  const [selected, setSelected] = useState(() => new Set())
  const [rejecting, setRejecting] = useState(null)
  const [commenting, setCommenting] = useState(null)
  const [approving, setApproving] = useState(null)
  const [historyOf, setHistoryOf] = useState(null)
  const [rejectComment, setRejectComment] = useState('')
  const [note, setNote] = useState('')

  const reload = useCallback(async () => {
    const payload = await fetchApprovalDetail(financialYear, employeeId, month)
    setData(payload)
    setError(null)
  }, [financialYear, employeeId, month])

  const quietReload = useCallback(() => {
    reload().catch(() => {})
  }, [reload])
  useRefreshOnFocus(quietReload)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    fetchApprovalDetail(financialYear, employeeId, month)
      .then((payload) => { if (!cancelled) { setData(payload); setError(null) } })
      .catch((err) => { if (!cancelled) setError(err.message || 'This month could not be loaded.') })
      .finally(() => { if (!cancelled) setLoading(false) })
    return () => { cancelled = true }
  }, [financialYear, employeeId, month])

  const actionable = useMemo(() => {
    const items = []
    for (const group of data?.stockists ?? []) {
      for (const item of group.products ?? []) {
        const id = entryIdOf(item)
        if (id && (item.canApprove || item.canReject) && item.status === 'submitted') items.push({ ...item, id })
      }
    }
    return items
  }, [data])

  const selectedIds = actionable.filter((item) => selected.has(item.id)).map((item) => item.id)
  const allSelected = actionable.length > 0 && selectedIds.length === actionable.length

  function toggle(item) {
    const id = entryIdOf(item)
    if (!id || item.status !== 'submitted') return
    setSelected((current) => {
      const next = new Set(current)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })
  }

  function toggleAll() {
    setSelected((current) => {
      if (allSelected) return new Set()
      return new Set(actionable.map((item) => item.id))
    })
  }

  const windowInfo = data?.approveWindow
  const employee = data?.employee ?? {}
  const title = employee.name ? `${employee.name} · ${data?.month?.label ?? ''}`.trim() : 'Approval detail'

  const columnsFor = (group) => ([
    { key: 'product', header: 'Product', render: (item) => (
      <span>
        <strong>{item.product?.name}</strong>
        <span className="text-muted d-block">{[item.product?.code, item.product?.packagingUnit].filter(Boolean).join(' · ')}</span>
      </span>
    ) },
    { key: 'secQty', header: 'Sec. Qty', width: 'compact', align: 'end', render: (item) => formatQuantity(item.entry?.secQty ?? item.entry?.sec_qty) },
    { key: 'closingStock', header: 'Closing', width: 'compact', align: 'end', render: (item) => formatQuantity(item.entry?.closingStock ?? item.entry?.closing_stock) },
    { key: 'status', header: 'Status', nowrap: true, render: (item) => <ProductStatus item={item} onOpenHistory={(row) => setHistoryOf({ item: row, stockistName: group.stockist.name })} /> },
    { key: 'actions', header: 'Actions', render: (item) => {
      const id = entryIdOf(item)
      const reason = item.disabledReason
      const comments = (item.comments ?? []).length
      const commentLabel = comments ? `Add a comment (${comments} posted)` : 'Add a comment'
      return (
        <div className="table-actions">
          <RowAction label="Approve" icon="bi-check-lg" variant="btn-success" disabled={!item.canApprove || !id} reason={reason} onClick={() => setApproving(item)} />
          <RowAction label="Reject" icon="bi-x-lg" variant="btn-outline-danger" disabled={!item.canReject || !id} reason={reason} onClick={() => { setRejectComment(''); setRejecting({ mode: 'one', item, ids: [id] }) }} />
          <RowAction label={commentLabel} icon="bi-chat-dots" variant="btn-outline-secondary" disabled={!id} reason={!id ? 'Save or submit this product before commenting' : undefined} onClick={() => { setNote(''); setCommenting(item) }} />
        </div>
      )
    } },
  ])

  const selection = {
    isSelected: (item) => selected.has(entryIdOf(item)),
    onToggle: toggle,
    onToggleAll: toggleAll,
    allSelected,
    indeterminate: selectedIds.length > 0 && !allSelected,
    label: (item) => `Select ${item.product?.name ?? 'product'}`,
    isDisabled: (item) => !entryIdOf(item) || item.status !== 'submitted' || (!item.canApprove && !item.canReject),
  }

  return (
    <PageShell
      title={title}
      subtitle={employee.employeeCode ? `${employee.employeeCode}${employee.designation ? ` · ${employee.designation}` : ''}` : undefined}
      breadcrumbs={[
        { label: 'App Administration', path: '/app-administration' },
        { label: 'App Approvals', path: '/app-administration/approvals' },
        { label: employee.name || 'Detail' },
      ]}
      actions={(
        <button type="button" className="btn btn-outline-secondary" onClick={() => navigate('/app-administration/approvals')}>Back to queue</button>
      )}
    >
      {error && <div className="alert alert-danger" role="alert"><i className="bi bi-exclamation-octagon-fill" aria-hidden="true" /> {error}</div>}
      {!loading && data?.counts && (
        <StatCardGroup label="This month">
          <StatCard label="Submitted" value={data.counts.submitted ?? 0} tone="info" hint="To approve" />
          <StatCard label="Approved" value={data.counts.approved ?? 0} tone="success" hint="Products" />
          <StatCard label="Rejected" value={data.counts.rejected ?? 0} tone="danger" hint="Products" />
          <StatCard label="Draft" value={data.counts.draft ?? 0} tone="warning" hint="Not submitted" />
          <StatCard label="Late" value={data.counts.late ?? 0} tone="violet" hint="Past due day" />
          <StatCard label="Not entered" value={data.counts.missing ?? 0} tone="cyan" hint={`${data.counts.total ?? 0} products in all`} />
        </StatCardGroup>
      )}
      {windowInfo && (
        <div className={`alert ${windowInfo.open ? 'alert-info' : 'alert-warning'}`} role="status">
          <i className={`bi ${windowInfo.open ? 'bi-info-circle' : 'bi-lock'}`} aria-hidden="true" /> {windowInfo.label}
          {data?.managers?.length ? <span> Approver: {(data.managers ?? []).map((item) => item.name).filter(Boolean).join(', ') || 'Super Admin'}.</span> : null}
        </div>
      )}
      {loading && !data ? <LoadingIndicator label="Loading month detail" /> : (
        <>
          <FilterBar
            shown={selectedIds.length}
            total={actionable.length}
            noun="submitted products selected"
            actions={(
              <>
                <button type="button" className="btn btn-success" disabled={selectedIds.length === 0 || !data?.canApproveEmployee} onClick={() => setApproving({ bulk: true, ids: selectedIds })}>Approve selected</button>
                <button type="button" className="btn btn-outline-danger" disabled={selectedIds.length === 0 || !data?.canApproveEmployee} onClick={() => { setRejectComment(''); setRejecting({ mode: 'bulk', ids: selectedIds }) }}>Reject selected</button>
              </>
            )}
          />
          {(data?.stockists ?? []).map((group) => (
            <TableCard
              key={group.stockist.id}
              title={group.stockist.name || 'Stockist'}
              count={(group.products ?? []).length}
              toolbar={group.stockist.headquartersName ? <span className="text-muted">{group.stockist.headquartersName}{group.stockist.code ? ` · ${group.stockist.code}` : ''}</span> : (group.stockist.code ? <span className="text-muted">{group.stockist.code}</span> : null)}
            >
              <DataTable
                columns={columnsFor(group)}
                rows={group.products ?? []}
                caption={`Products for ${group.stockist.name}`}
                emptyText="No products are assigned for this month."
                rowKey={(item) => `${group.stockist.id}-${item.product.id}`}
                fit
                scroll
                scrollAfter={0}
                selection={selection}
                renderAfterRow={(item) => {
                  const showReason = Boolean(item.disabledReason && item.status === 'submitted' && !item.canApprove)
                  if (!showReason) return null
                  return <p className="text-muted mb-0">{item.disabledReason}</p>
                }}
              />
            </TableCard>
          ))}
          {(data?.stockists ?? []).length === 0 && (
            <TableCard title="Stockists">
              <DataTable columns={[{ key: 'name', header: 'Stockist' }]} rows={[]} emptyText="This employee has no assigned stockists." emptyIcon="bi-shop" />
            </TableCard>
          )}
        </>
      )}

      <Modal
        open={Boolean(historyOf)}
        onClose={() => setHistoryOf(null)}
        title={historyOf ? `History · ${historyOf.item.product?.name ?? 'Product'}` : 'History'}
        footer={<button type="button" className="btn btn-primary" data-bs-dismiss="modal">Close</button>}
      >
        {historyOf && (
          <>
            <p className="text-muted">
              {[historyOf.stockistName, `${employee.name ?? 'Employee'} · ${data?.month?.label ?? ''}`].filter(Boolean).join(' · ')}
            </p>
            {(historyOf.item.history ?? []).length === 0 ? (
              <p className="mb-0">No history has been recorded for this product yet.</p>
            ) : (
              <ol className="list-unstyled d-flex flex-column gap-3 mb-0">
                {historyOf.item.history.map((event, index) => (
                  <li key={`${event.kind}-${event.at}-${index}`} className="border-start border-3 ps-3">
                    <strong>{historyEventLabel(event)}</strong>
                    <span className="text-muted"> · {formatDateTime(event.at)}</span>
                    <span className="d-block">
                      {event.actorName ?? 'Unknown user'}
                      {event.actorRole ? ` (${historyRoleLabel(event.actorRole)})` : ''}
                    </span>
                    {event.note ? <span className="d-block">{event.kind === 'rejected' ? `Reason: ${event.note}` : event.note}</span> : null}
                  </li>
                ))}
              </ol>
            )}
          </>
        )}
      </Modal>

      <ConfirmDialog
        open={Boolean(approving)}
        onClose={() => setApproving(null)}
        title={approving?.bulk ? 'Approve selected products?' : 'Approve this product?'}
        confirmLabel="Approve"
        variant="success"
        onConfirm={async () => {
          if (approving?.bulk) await bulkApproveEntries(approving.ids)
          else await approveEntry(entryIdOf(approving))
          setSelected(new Set())
          await reload()
        }}
      >
        Approved figures are written to Bonus Calc. Extra qty already entered in the office is left unchanged.
      </ConfirmDialog>

      <FormModal
        open={Boolean(rejecting)}
        onClose={() => setRejecting(null)}
        title={rejecting?.mode === 'bulk' ? 'Reject selected products' : 'Reject this product'}
        submitLabel="Reject"
        renderForm={(formId) => (
          <form
            id={formId}
            className="stack-sm"
            onSubmit={async (event) => {
              event.preventDefault()
              const comment = rejectComment.trim()
              if (!comment) return
              if (rejecting?.mode === 'bulk') await bulkRejectEntries(rejecting.ids, comment)
              else await rejectEntry(rejecting.ids[0], comment)
              setRejecting(null)
              setSelected(new Set())
              await reload()
            }}
          >
            <label className="form-label" htmlFor="reject-comment">Comment (required)</label>
            <textarea id="reject-comment" className="form-control" rows="4" required value={rejectComment} onChange={(event) => setRejectComment(event.target.value)} placeholder="Explain what the employee should correct." />
          </form>
        )}
      />

      <FormModal
        open={Boolean(commenting)}
        onClose={() => setCommenting(null)}
        title="Add a comment"
        submitLabel="Post comment"
        renderForm={(formId) => (
          <form
            id={formId}
            className="stack-sm"
            onSubmit={async (event) => {
              event.preventDefault()
              const body = note.trim()
              if (!body || !entryIdOf(commenting)) return
              await addEntryComment(entryIdOf(commenting), body)
              setCommenting(null)
              await reload()
            }}
          >
            <label className="form-label" htmlFor="entry-comment">Comment</label>
            <textarea id="entry-comment" className="form-control" rows="4" required value={note} onChange={(event) => setNote(event.target.value)} />
          </form>
        )}
      />
    </PageShell>
  )
}
