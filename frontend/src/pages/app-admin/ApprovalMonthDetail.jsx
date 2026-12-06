import { useCallback, useEffect, useRef, useState } from 'react'
import TableCard from '../../components/TableCard.jsx'
import DataTable from '../../components/DataTable.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import Tabs from '../../components/Tabs.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import {
  editEntry,
  fetchApprovalDetail,
  rollupStatusLabel,
  rollupStatusVariant,
} from '../../data/appAdmin.js'
import { formatQuantity } from '../../data/bonusCalc.js'
import { useRefreshOnFocus } from '../../hooks/useRefreshOnFocus.js'

function entryIdOf(item) {
  return item?.entry?.id ?? null
}

// Saved (draft) figures stay private to the employee until they submit.
function isShared(item) {
  return ['submitted', 'approved', 'rejected'].includes(item?.status)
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

// Only two states: Pending (not submitted yet) or Submitted. The badge is not clickable.
function ProductStatus({ item }) {
  return <StatusBadge variant={rollupStatusVariant(item.status)}>{rollupStatusLabel(item.status)}</StatusBadge>
}

/**
 * One employee's month, shown in the App Approvals pop-up: a tab per stockist
 * (no tabs when there is only one), that stockist's products, and for Super
 * Admin an "Edit figures" form that opens in the same pop-up.
 */
export default function ApprovalMonthDetail({ financialYear, employeeId, month, initialStockistId = null, onChanged, onLoaded }) {
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(true)
  const [tab, setTab] = useState(initialStockistId != null && initialStockistId !== '' ? String(initialStockistId) : null)
  const [editing, setEditing] = useState(null)
  const [editValues, setEditValues] = useState({ secQty: '', closingStock: '' })
  const [editErrors, setEditErrors] = useState({})
  const [saving, setSaving] = useState(false)
  const secQtyRef = useRef(null)
  // The Edit button disappears when the form opens; move focus to the first field.
  useEffect(() => {
    if (editing) secQtyRef.current?.focus()
  }, [editing])

  const openEdit = (item, group) => {
    setEditValues({
      secQty: String(item.entry?.secQty ?? item.entry?.sec_qty ?? ''),
      closingStock: String(item.entry?.closingStock ?? item.entry?.closing_stock ?? ''),
    })
    setEditErrors({})
    setEditing({ item, stockistName: group.stockist.name })
  }

  const reload = useCallback(async () => {
    const payload = await fetchApprovalDetail(financialYear, employeeId, month)
    setData(payload)
    setError(null)
    onLoaded?.(payload)
  }, [financialYear, employeeId, month, onLoaded])

  const quietReload = useCallback(() => {
    reload().catch(() => {})
  }, [reload])
  useRefreshOnFocus(quietReload)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    fetchApprovalDetail(financialYear, employeeId, month)
      .then((payload) => { if (!cancelled) { setData(payload); setError(null); onLoaded?.(payload) } })
      .catch((err) => { if (!cancelled) setError(err.message || 'This month could not be loaded.') })
      .finally(() => { if (!cancelled) setLoading(false) })
    return () => { cancelled = true }
    // onLoaded only reports the result; a new callback must not refetch.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [financialYear, employeeId, month])

  const groups = data?.stockists ?? []
  // The linked stockist when it is still assigned, otherwise the first one.
  const active = groups.find((group) => String(group.stockist.id) === tab) ?? groups[0] ?? null

  const columns = [
    { key: 'product', header: 'Product', render: (item) => (
      <span>
        <strong>{item.product?.name}</strong>
        <span className="text-muted d-block">{[item.product?.code, item.product?.packagingUnit].filter(Boolean).join(' · ')}</span>
      </span>
    ) },
    { key: 'secQty', header: 'Sec. Qty', width: 'compact', align: 'end', render: (item) => (isShared(item) ? formatQuantity(item.entry?.secQty ?? item.entry?.sec_qty) : '—') },
    { key: 'closingStock', header: 'Closing', width: 'compact', align: 'end', render: (item) => (isShared(item) ? formatQuantity(item.entry?.closingStock ?? item.entry?.closing_stock) : '—') },
    { key: 'status', header: 'Status', nowrap: true, render: (item) => <ProductStatus item={item} /> },
    // Only Super Admin gets an Actions column: Edit figures on submitted products.
    ...(data?.canEdit ? [{ key: 'actions', header: 'Actions', render: (item) => {
      const id = entryIdOf(item)
      return (
        <div className="table-actions">
          <RowAction label="Edit figures" icon="bi-pencil" variant="btn-outline-primary" disabled={!item.canEdit || !id} reason="Only submitted figures can be edited" onClick={() => openEdit(item, active)} />
        </div>
      )
    } }] : []),
  ]

  const table = active ? (
    <DataTable
      columns={columns}
      rows={active.products ?? []}
      caption={`Products for ${active.stockist.name}`}
      emptyText="No products are assigned for this month."
      rowKey={(item) => `${active.stockist.id}-${item.product.id}`}
      fit
      scroll={false}
    />
  ) : null

  const save = async (event) => {
    event.preventDefault()
    const id = entryIdOf(editing?.item)
    if (!id || saving) return
    const values = { secQty: editValues.secQty.trim(), closingStock: editValues.closingStock.trim() }
    const errors = {}
    if (!/^\d+(\.\d{1,2})?$/.test(values.secQty)) errors.secQty = 'Enter a quantity of 0 or more, with up to two decimals.'
    if (!/^\d+(\.\d{1,2})?$/.test(values.closingStock)) errors.closingStock = 'Enter a quantity of 0 or more, with up to two decimals.'
    setEditErrors(errors)
    if (Object.keys(errors).length) return
    setSaving(true)
    try {
      await editEntry(id, values)
      setEditing(null)
      await reload()
      onChanged?.()
    } catch (err) {
      const fields = err.fields ?? {}
      const shownOnInput = Boolean(fields.secQty || fields.closingStock)
      setEditErrors({ ...fields, form: shownOnInput ? undefined : (err.message || 'The figures could not be saved.') })
      // 409 (no longer submitted) or 404 (entry gone): refresh so the table shows the current state.
      if (err.status === 409 || err.status === 404) {
        reload().catch(() => {})
        onChanged?.()
      }
    } finally {
      setSaving(false)
    }
  }

  if (editing) {
    return (
      <form className="stack-sm" noValidate onSubmit={save} aria-label="Edit figures">
        <h3 className="h6 mb-0">Edit figures · {editing.item.product?.name ?? 'Product'}{editing.stockistName ? ` · ${editing.stockistName}` : ''}</h3>
        {editErrors.form && <div className="alert alert-danger" role="alert">{editErrors.form}</div>}
        <p className="text-muted mb-0">Saving updates Bonus Calc and notifies the employee and their manager.</p>
        <div>
          <label className="form-label" htmlFor="edit-sec-qty">Sec. Qty</label>
          <input id="edit-sec-qty" className={`form-control${editErrors.secQty ? ' is-invalid' : ''}`} inputMode="decimal" required ref={secQtyRef} value={editValues.secQty} onChange={(event) => setEditValues((c) => ({ ...c, secQty: event.target.value }))} aria-describedby={editErrors.secQty ? 'edit-sec-qty-error' : undefined} />
          {editErrors.secQty && <div id="edit-sec-qty-error" className="invalid-feedback">{editErrors.secQty}</div>}
        </div>
        <div>
          <label className="form-label" htmlFor="edit-closing">Closing Stock</label>
          <input id="edit-closing" className={`form-control${editErrors.closingStock ? ' is-invalid' : ''}`} inputMode="decimal" required value={editValues.closingStock} onChange={(event) => setEditValues((c) => ({ ...c, closingStock: event.target.value }))} aria-describedby={editErrors.closingStock ? 'edit-closing-error' : undefined} />
          {editErrors.closingStock && <div id="edit-closing-error" className="invalid-feedback">{editErrors.closingStock}</div>}
        </div>
        <div className="d-flex justify-content-end gap-2">
          <button type="button" className="btn btn-outline-secondary" onClick={() => setEditing(null)} disabled={saving}>Cancel</button>
          <button type="submit" className="btn btn-primary" aria-busy={saving || undefined} disabled={saving}>Save</button>
        </div>
      </form>
    )
  }

  return (
    <div className="stack-sm">
      {error && <div className="alert alert-danger" role="alert"><i className="bi bi-exclamation-octagon-fill" aria-hidden="true" /> {error}</div>}
      {loading && !data ? <LoadingIndicator label="Loading month detail" /> : (
        <>
          {groups.length > 1 && (
            <Tabs
              label="Stockists"
              tabs={groups.map((group) => ({ value: String(group.stockist.id), label: group.stockist.name || 'Stockist' }))}
              value={String(active.stockist.id)}
              onChange={setTab}
            >
              {table}
            </Tabs>
          )}
          {groups.length === 1 && (
            <TableCard
              title={active.stockist.name || 'Stockist'}
              count={(active.products ?? []).length}
              toolbar={active.stockist.headquartersName ? <span className="text-muted">{active.stockist.headquartersName}{active.stockist.code ? ` · ${active.stockist.code}` : ''}</span> : (active.stockist.code ? <span className="text-muted">{active.stockist.code}</span> : null)}
            >
              {table}
            </TableCard>
          )}
          {!error && groups.length === 0 && (
            <TableCard title="Stockists">
              <DataTable columns={[{ key: 'name', header: 'Stockist' }]} rows={[]} emptyText="This employee has no assigned stockists." emptyIcon="bi-shop" />
            </TableCard>
          )}
        </>
      )}
    </div>
  )
}
