import { useEffect, useMemo, useState } from 'react'
import { Link, useBlocker, useParams } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import DataTable from '../../components/DataTable.jsx'
import EmptyState from '../../components/EmptyState.jsx'
import ExportCsvButton from '../../components/ExportCsvButton.jsx'
import SearchInput from '../../components/SearchInput.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import Modal from '../../components/Modal.jsx'
import MultiSelect from '../../components/MultiSelect.jsx'
import TableSection, { TableSectionStack } from '../../components/TableSection.jsx'
import { StatCard, StatCardGroup } from '../../components/StatCard.jsx'
import usePermission from '../../data/usePermission.js'
import useRouteMeta from '../../hooks/useRouteMeta.js'
import { api } from '../../api/client.js'
import { formatMoney } from '../../data/productList.js'
import {
  MONTH_CSV,
  MONTHS,
  QTY_FIELDS,
  SHEET_FIELDS,
  combineProductLines,
  filterLines,
  formatQuantity,
  isFinancialYear,
  monthCsvRecord,
  monthTotals,
  normalizeQuantity,
  quantityError,
  selectedStockists,
} from '../../data/bonusCalc.js'

function fieldKey(line, field) {
  return `s${line.stockistId}-p${line.productId}-${field}`
}

function lineKey(line) {
  return `${line.stockistId}:${line.productId}`
}

function dash() {
  return <span className="bonus-month__empty">–</span>
}

function showMoney(value) {
  return formatMoney(value) ?? dash()
}

function showQuantity(value) {
  return formatQuantity(value) ?? dash()
}

function statQuantity(value) {
  return formatQuantity(value) ?? formatQuantity(0)
}

function statMoney(value) {
  return formatMoney(value) ?? formatMoney(0)
}

function countLabel(count, singular, plural) {
  const number = Number(count) || 0
  return `${number} ${number === 1 ? singular : plural}`
}

function MonthStats({ totals, label, hint }) {
  const items = [
    ['OP', statQuantity(totals.openingQty)],
    ['New purchase', statQuantity(totals.newPurchaseQty)],
    ['Total product', statQuantity(totals.totalProduct)],
    ['Sales', statQuantity(totals.productSalesQty)],
    ['Bonus', statMoney(totals.bonusAmount)],
  ]
  // Same text size on every card, set by the longest figure in the row.
  const fitChars = Math.max(6, ...items.map(([, value]) => String(value).length))
  return (
    <StatCardGroup label={label}>
      {items.map(([name, value]) => (
        <StatCard key={name} label={name} value={value} hint={hint} accent={name === 'Bonus'} fitChars={fitChars} />
      ))}
    </StatCardGroup>
  )
}

export default function BonusCalcMonthPage() {
  const canManage = usePermission('sales.manage')
  const routeMeta = useRouteMeta()
  const { fy, employeeId, month } = useParams()
  const monthNumber = MONTHS.some((item) => String(item.value) === month) ? Number(month) : null
  const yearOk = isFinancialYear(fy)
  const monthMeta = MONTHS.find((item) => item.value === monthNumber)
  const [sheet, setSheet] = useState(null)
  const [status, setStatus] = useState('loading')
  const [error, setError] = useState(null)
  const [reloadToken, setReloadToken] = useState(0)
  const [drafts, setDrafts] = useState({})
  const [query, setQuery] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})
  const [formError, setFormError] = useState(null)
  const [saving, setSaving] = useState(false)
  const [saved, setSaved] = useState(false)
  // null means All stockists.
  const [selectedIds, setSelectedIds] = useState(null)

  useEffect(() => {
    setSelectedIds(null)
  }, [fy, employeeId, monthNumber])

  useEffect(() => {
    if (!yearOk || !monthNumber) {
      setStatus('invalid')
      return undefined
    }
    const controller = new AbortController()
    setStatus('loading')
    setError(null)
    api(`/api/bonus-calc/${fy}/${employeeId}/${monthNumber}`, { signal: controller.signal })
      .then((payload) => {
        setSheet(payload)
        setDrafts({})
        setStatus('ready')
      })
      .catch((err) => {
        if (err.name === 'AbortError') return
        setSheet(null)
        setError(err)
        setStatus('error')
      })
    return () => controller.abort()
  }, [fy, employeeId, monthNumber, yearOk, reloadToken])

  function valueOf(line, field) {
    const draft = drafts[lineKey(line)]
    if (draft && Object.prototype.hasOwnProperty.call(draft, field)) return draft[field]
    return line[field] ?? ''
  }

  const view = useMemo(() => {
    if (!sheet) return []
    return sheet.stockists.map((stockist) => {
      const lines = stockist.lines.map((line) => {
        const draft = drafts[`${line.stockistId}:${line.productId}`]
        const pick = (field) => (draft && Object.prototype.hasOwnProperty.call(draft, field) ? draft[field] : (line[field] ?? ''))
        return {
          ...line,
          stockistName: stockist.name,
          openingQty: pick('openingQty'),
          newPurchaseQty: pick('newPurchaseQty'),
          productSalesQty: pick('productSalesQty'),
          ...Object.fromEntries(SHEET_FIELDS.map(([field]) => [field, pick(field)])),
        }
      })
      return { ...stockist, lines, shown: filterLines(lines, query) }
    })
  }, [sheet, drafts, query])

  const allIds = useMemo(() => view.map((stockist) => String(stockist.id)), [view])
  const activeIds = useMemo(() => {
    if (selectedIds == null) return allIds
    const allowed = new Set(allIds)
    return selectedIds.map(String).filter((id) => allowed.has(id))
  }, [selectedIds, allIds])
  const isAll = selectedIds == null || (allIds.length > 0 && activeIds.length === allIds.length)
  const picked = selectedStockists(view, isAll ? null : activeIds)
  const combined = useMemo(() => combineProductLines(picked), [picked])
  const editable = Boolean(canManage && picked.length === 1)
  const tableRows = editable ? (picked[0]?.shown ?? []) : filterLines(combined, query)
  const productCount = combined.length
  const grand = monthTotals(picked)
  const back = `/sales/bonus-calc?year=${encodeURIComponent(fy || '')}`
  const employee = sheet?.employee
  const subtitle = employee
    ? `${monthMeta?.label ?? ''} · Financial Year ${fy}${employee.employeeCode ? ` · ${employee.employeeCode}` : employee.id ? ` · ID ${employee.id}` : ''}`
    : undefined
  const crumbLabel = employee && monthMeta ? `${employee.name} - ${monthMeta.label}` : (monthMeta?.label ?? 'Bonus month')
  const breadcrumbs = routeMeta.breadcrumbs.map((crumb, index, all) => (
    index === all.length - 1 ? { label: crumbLabel } : crumb
  ))
  const dirty = Boolean(canManage && sheet && sheet.stockists.some((stockist) => stockist.lines.some((line) => {
    const draft = drafts[lineKey(line)]
    if (!draft) return false
    return QTY_FIELDS.some(([field]) => Object.prototype.hasOwnProperty.call(draft, field) && String(draft[field]) !== String(line[field] ?? ''))
  })))
  const blocker = useBlocker(({ currentLocation, nextLocation }) => dirty && currentLocation.pathname !== nextLocation.pathname)

  useEffect(() => {
    if (!dirty) return undefined
    const warn = (event) => {
      event.preventDefault()
      event.returnValue = ''
    }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [dirty])

  function setQty(line, field, next) {
    setSaved(false)
    setDrafts((current) => ({
      ...current,
      [lineKey(line)]: { ...(current[lineKey(line)] ?? {}), [field]: next },
    }))
  }

  async function save() {
    if (!sheet || saving) return
    const lines = []
    const errors = {}
    for (const stockist of sheet.stockists) {
      for (const line of stockist.lines) {
        const values = {
          openingQty: valueOf(line, 'openingQty'),
          newPurchaseQty: valueOf(line, 'newPurchaseQty'),
          productSalesQty: valueOf(line, 'productSalesQty'),
        }
        const touched = Object.values(values).some((item) => String(item).trim() !== '')
        if (!touched && !line.saved) continue
        for (const [field, label] of QTY_FIELDS) {
          const message = quantityError(values[field], label)
          if (message) errors[fieldKey(line, field)] = message
        }
        lines.push({
          stockistId: line.stockistId,
          productId: line.productId,
          openingQty: normalizeQuantity(values.openingQty) ?? '0.00',
          newPurchaseQty: normalizeQuantity(values.newPurchaseQty) ?? '0.00',
          productSalesQty: normalizeQuantity(values.productSalesQty) ?? '0.00',
        })
      }
    }
    if (Object.keys(errors).length) {
      setFieldErrors(errors)
      setFormError('Some quantities are not valid.')
      return
    }
    setSaving(true)
    setFormError(null)
    try {
      const payload = await api(`/api/bonus-calc/${fy}/${employeeId}/${monthNumber}`, { method: 'PUT', body: { lines } })
      setSheet(payload)
      setDrafts({})
      setFieldErrors({})
      setSaved(true)
    } catch (err) {
      setFormError(err.message || 'The month could not be saved.')
      setFieldErrors(err.fields ?? {})
    } finally {
      setSaving(false)
    }
  }

  const stockistOptions = view.map((stockist) => ({
    value: String(stockist.id),
    label: stockist.name,
    keywords: stockist.code,
  }))
  const exportStockist = editable
    ? picked[0]
    : { name: picked.map((stockist) => stockist.name).join('; '), code: '' }
  const exportRecords = tableRows.map((line) => monthCsvRecord(exportStockist, line))
  const noStockists = sheet && sheet.stockists.length === 0
  const noProducts = sheet && sheet.stockists.length > 0 && sheet.stockists.every((stockist) => stockist.lines.length === 0)
  const unassigned = picked.filter((stockist) => stockist.assigned === false)
  const tableCaption = editable
    ? `${picked[0].name} products`
    : (isAll ? 'Products for all stockists' : `Products for ${picked.map((stockist) => stockist.name).join(', ')}`)

  function onStockistsChange(ids) {
    const allowed = new Set(allIds)
    const next = ids.map(String).filter((id) => allowed.has(id))
    if (next.length === 0 || next.length === allIds.length) setSelectedIds(null)
    else setSelectedIds(next)
  }

  return (
    <PageShell
      title={employee?.name || 'Bonus month'}
      subtitle={subtitle}
      breadcrumbs={breadcrumbs}
      actions={(
        <>
          <Link className="btn btn-outline-secondary" to={back}>Back</Link>
          {canManage && status === 'ready' && !noStockists && !noProducts && (
            <button type="button" className="btn btn-primary" onClick={save} aria-busy={saving || undefined} disabled={saving}>
              {saving && <span className="spinner-border spinner-border-sm" aria-hidden="true" />} {saving ? 'Saving…' : 'Save'}
            </button>
          )}
        </>
      )}
    >
      {status === 'loading' && <LoadingIndicator label="Loading month…" />}
      {status === 'invalid' && (
        <EmptyState icon="bi-calculator" title="That bonus month was not found" text="Check the financial year and month, then go back to Bonus Calc." action={<Link className="btn btn-outline-secondary" to={back}>Back</Link>} />
      )}
      {status === 'error' && (
        <div className="alert alert-danger" role="alert">
          <i className="bi bi-exclamation-octagon-fill" aria-hidden="true" />
          <div>
            {error?.message || 'This month could not be loaded.'}{' '}
            {error?.status !== 404 && (
              <button type="button" className="btn btn-sm btn-outline-danger ms-2" onClick={() => setReloadToken((token) => token + 1)}>Try again</button>
            )}
          </div>
        </div>
      )}
      {status === 'ready' && sheet && (
        <>
          <section className="bonus-grand" aria-labelledby="bonus-grand-title">
            <h2 id="bonus-grand-title" className="bonus-grand__title">Grand total</h2>
            <MonthStats
              totals={grand}
              label="Grand total"
              hint={`${countLabel(picked.length, 'stockist', 'stockists')} · ${countLabel(productCount, 'product', 'products')}`}
            />
          </section>
          <p className="bonus-note">Rates are kept from the first save of each product, so a later price change does not change this month.</p>
          {saved && <div className="alert alert-success" role="status">Saved.</div>}
          {formError && (
            <div className="alert alert-danger" role="alert">
              <i className="bi bi-exclamation-octagon-fill" aria-hidden="true" />
              <div>{formError}</div>
            </div>
          )}
          {noStockists && (
            <EmptyState
              icon="bi-shop"
              title="No stockists assigned"
              text="Assign stockists to this employee on Stockist Entry. Each assigned stockist appears here with every product."
            />
          )}
          {noProducts && (
            <EmptyState
              icon="bi-box2"
              title="No products yet"
              text="Add products on the Product list. They appear here for every stockist."
            />
          )}
          {!noStockists && !noProducts && (
            <>
              <p className="bonus-sheet-note">
                {editable
                  ? `Enter figures for ${picked[0].name}.`
                  : 'Figures are the total of the selected stockists. Select one stockist to enter values.'}
              </p>
              {unassigned.length > 0 && (
                <p className="bonus-sheet-note">
                  {unassigned.length === 1
                    ? `${unassigned[0].name} is no longer assigned to this employee.`
                    : `${unassigned.map((stockist) => stockist.name).join(', ')} are no longer assigned to this employee.`}
                </p>
              )}
              <TableSectionStack>
                <TableSection
                  title="Products"
                  count={productCount}
                  actions={(
                    <>
                      <SearchInput value={query} onChange={setQuery} label="Search products" placeholder="Search product name" />
                      <MultiSelect
                        id="bonus-stockists"
                        className="searchable-select--toolbar"
                        label="Stockists"
                        labelHidden
                        placeholder="Select stockists"
                        options={stockistOptions}
                        value={isAll ? allIds : activeIds}
                        onChange={onStockistsChange}
                        allOption={{ label: 'All stockists' }}
                        countLabel={(count) => `${count} stockists`}
                      />
                      <ExportCsvButton
                        name={`bonus-calc-${fy}-${monthMeta?.short ?? month}`}
                        headers={MONTH_CSV.headers}
                        auditKind="bonus_calc_month_csv"
                        mask={false}
                        records={exportRecords}
                      />
                    </>
                  )}
                >
                  {query.trim() !== '' && (
                    <p className="bonus-sheet-summary" aria-live="polite">
                      Showing <strong>{tableRows.length}</strong> of {productCount} products
                    </p>
                  )}
                  <div className="bonus-sheet">
                    <DataTable
                      caption={tableCaption}
                      striped
                      columns={sheetColumns({ canManage, editable, fieldErrors, setQty })}
                      rows={tableRows}
                      rowKey={(row) => (editable ? lineKey(row) : String(row.productId))}
                      emptyText={productCount ? 'No products match your search' : 'No products yet'}
                      emptyHint={productCount ? 'Change the search or the stockist filter to see products.' : 'Add products on the Product list. They appear here for every stockist.'}
                      emptyIcon={productCount ? 'bi-funnel' : 'bi-box2'}
                    />
                  </div>
                </TableSection>
              </TableSectionStack>
            </>
          )}
        </>
      )}
      <Modal
        open={blocker.state === 'blocked'}
        onClose={() => blocker.reset()}
        title="Unsaved changes"
        footer={(
          <>
            <button type="button" className="btn btn-outline-secondary" onClick={() => blocker.reset()}>Stay</button>
            <button type="button" className="btn btn-primary" onClick={() => blocker.proceed()}>Leave</button>
          </>
        )}
      >
        Leave this month? The quantities you typed have not been saved.
      </Modal>
    </PageShell>
  )
}

function sheetColumns({ canManage, editable, fieldErrors, setQty }) {
  const money = (key, header) => ({
    key,
    header,
    width: 'money',
    nowrap: true,
    render: (row) => showMoney(row[key]),
  })
  const qty = (field, header) => ({
    key: field,
    header,
    width: 'sm',
    align: 'end',
    nowrap: true,
    render: (row) => {
      if (!editable) return showQuantity(row[field])
      const error = fieldErrors[fieldKey(row, field)]
      return (
        <input
          className={`form-control form-control-sm bonus-qty${error ? ' is-invalid' : ''}`}
          inputMode="decimal"
          autoComplete="off"
          aria-label={`${header} for ${row.productName} at ${row.stockistName}`}
          aria-invalid={error ? 'true' : undefined}
          title={error || undefined}
          value={row[field] ?? ''}
          readOnly={!canManage}
          onChange={(event) => setQty(row, field, event.target.value)}
        />
      )
    },
  })

  return [
    {
      key: 'productName',
      header: 'Product Name',
      sticky: 'start',
      title: (row) => row.productName,
      render: (row) => row.productName || dash(),
    },
    { key: 'packagingUnit', header: 'Packaging Unit', width: 'md', render: (row) => (row.packagingUnit ? row.packagingUnit : dash()) },
    money('mrp', 'MRP'),
    money('ptr', 'PTR'),
    money('pts', 'PTS'),
    { key: 'scheme', header: 'Scheme', width: 'sm', nowrap: true, render: (row) => (row.scheme ? row.scheme : dash()) },
    money('netRate', 'Net Rate'),
    ...SHEET_FIELDS.map(([field, header]) => qty(field, header)),
  ]
}
