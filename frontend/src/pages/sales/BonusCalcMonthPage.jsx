import { Fragment, useEffect, useMemo, useState } from 'react'
import { Link, useBlocker, useParams } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import ContentSection from '../../components/ContentSection.jsx'
import DataTable from '../../components/DataTable.jsx'
import EmptyState from '../../components/EmptyState.jsx'
import ExportCsvButton from '../../components/ExportCsvButton.jsx'
import SearchInput from '../../components/SearchInput.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import Modal from '../../components/Modal.jsx'
import Tabs from '../../components/Tabs.jsx'
import TableSection, { TableSectionStack } from '../../components/TableSection.jsx'
import { StatCard, StatCardGroup, StatCardOperator } from '../../components/StatCard.jsx'
import { StatusTag } from '../../components/TableCells.jsx'
import usePermission from '../../data/usePermission.js'
import useRouteMeta from '../../hooks/useRouteMeta.js'
import { api } from '../../api/client.js'
import { formatMoney } from '../../data/productList.js'
import { monthKeyLabel, rateChangeSummary } from '../../data/productRates.js'
import { closingStockValue, extraValue, secSalesValue, secTotalValue, sheetValueTotals } from '../../utils/bonus.js'
import {
  MONTH_CSV,
  MONTHS,
  fyMonthLabel,
  QTY_FIELDS,
  SHEET_FIELDS,
  combineProductLines,
  entryOpenText,
  filterLines,
  formatQuantity,
  isFinancialYear,
  lockedMonthText,
  monthCsvRecord,
  normalizeQuantity,
  quantityError,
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

function statMoney(value) {
  return formatMoney(value) ?? formatMoney(0)
}

function countLabel(count, singular, plural) {
  const number = Number(count) || 0
  return `${number} ${number === 1 ? singular : plural}`
}

function MonthStats({ totals, label, hint }) {
  // Sec. Total Value − Extra Value = Sec. Sales Value; Closing Stock Value stands alone.
  const items = [
    ['Sec. Total Value', totals.secTotalValue, 'info', '−'],
    ['Extra Value', totals.extraValue, 'warning', '='],
    ['Sec. Sales Value', totals.secSalesValue, 'success', null],
    ['Closing Stock Value', totals.closingStockValue, 'cyan', null],
  ].map(([name, value, tone, sign]) => [name, statMoney(value), tone, sign])
  // Same text size on every card, set by the longest figure in the row.
  const fitChars = Math.max(6, ...items.map(([, value]) => String(value).length))
  return (
    <StatCardGroup label={label}>
      {items.map(([name, value, tone, sign]) => (
        <Fragment key={name}>
          <StatCard label={name} value={value} hint={hint} tone={tone} fitChars={fitChars} />
          {sign && <StatCardOperator symbol={sign} />}
        </Fragment>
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
  // 'all' is the read-only total of every stockist; otherwise the id of one stockist, whose table is editable.
  const [tab, setTab] = useState('all')
  const [pendingTab, setPendingTab] = useState(null)

  useEffect(() => {
    setTab('all')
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

  const tabs = useMemo(() => [
    { value: 'all', label: 'All stockists' },
    ...view.map((stockist) => ({ value: String(stockist.id), label: stockist.name })),
  ], [view])
  const activeStockist = tab === 'all' ? null : (view.find((stockist) => String(stockist.id) === tab) ?? null)
  const isAll = activeStockist === null
  const activeTab = isAll ? 'all' : tab
  const picked = useMemo(() => (isAll ? view : [activeStockist]), [isAll, view, activeStockist])
  const combined = useMemo(() => combineProductLines(picked), [picked])
  // Entries close after the cutoff day of the next month, for every role (Super Admin too). A month that has
  // ended but is not locked yet stays editable: its saved rates are fixed, but quantities can still be entered.
  const locked = Boolean(sheet?.locked)
  const entryOpenTill = !locked && sheet?.rateLocked ? entryOpenText(sheet.entryDeadlineLabel) : ''
  const editable = Boolean(activeStockist && canManage && !locked)
  const tableRows = editable ? activeStockist.shown : filterLines(combined, query)
  const productCount = combined.length
  // Totals add up each stockist's own lines, so All stockists is exactly the sum of the stockist tabs (no cent lost to rounding a combined quantity).
  const grand = sheetValueTotals(picked.flatMap((stockist) => stockist.lines ?? []))
  const back = `/sales/bonus-calc?year=${encodeURIComponent(fy || '')}`
  const employee = sheet?.employee
  const subtitle = employee
    ? `${fyMonthLabel(fy, monthNumber) || monthMeta?.label || ''} · Financial Year ${fy}${employee.employeeCode ? '' : employee.id ? ` · ID ${employee.id}` : ''}`
    : undefined
  // The employee ID sits next to the name as small muted text; the sub line then leaves it out.
  const heading = employee?.name
    ? (
      <>
        {employee.name}
        {employee.employeeCode && <> <span className="page-header__title-meta">({employee.employeeCode})</span></>}
        {locked && <> <StatusTag tone="neutral" title={lockedMonthText(monthMeta?.label, sheet?.entryDeadlineLabel)}><i className="bi bi-lock-fill" aria-hidden="true" /> Locked</StatusTag></>}
        {entryOpenTill && <> <StatusTag tone="success" title={`${monthMeta?.label} has ended. Quantities can be entered until ${sheet.entryDeadlineLabel}.`}><i className="bi bi-unlock-fill" aria-hidden="true" /> {entryOpenTill}</StatusTag></>}
      </>
    )
    : 'Bonus month'
  const monthTitle = fyMonthLabel(fy, monthNumber) || monthMeta?.label || 'Bonus month'
  const crumbLabel = employee && monthMeta ? `${employee.name} - ${monthTitle}` : monthTitle
  const breadcrumbs = routeMeta.breadcrumbs.map((crumb, index, all) => (
    index === all.length - 1 ? { label: crumbLabel } : crumb
  ))
  const dirty = Boolean(editable && sheet && sheet.stockists.some((stockist) => stockist.lines.some((line) => {
    const draft = drafts[lineKey(line)]
    if (!draft) return false
    return [...QTY_FIELDS, ...SHEET_FIELDS].some(([field]) => Object.prototype.hasOwnProperty.call(draft, field) && String(draft[field]) !== String(line[field] ?? ''))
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
    if (!sheet || saving || !activeStockist) return
    const lines = []
    const errors = {}
    // Save writes the open stockist only.
    for (const stockist of sheet.stockists.filter((item) => String(item.id) === String(activeStockist.id))) {
      for (const line of stockist.lines) {
        const values = {
          openingQty: valueOf(line, 'openingQty'),
          newPurchaseQty: valueOf(line, 'newPurchaseQty'),
          productSalesQty: valueOf(line, 'productSalesQty'),
        }
        // Sec. Qty, Extra Qty and Closing Stock stay empty (null) until something is typed.
        const sheetValues = Object.fromEntries(SHEET_FIELDS.map(([field]) => [field, valueOf(line, field)]))
        const touched = [...Object.values(values), ...Object.values(sheetValues)].some((item) => String(item).trim() !== '')
        if (!touched && !line.saved) continue
        for (const [field, label] of QTY_FIELDS) {
          const message = quantityError(values[field], label)
          if (message) errors[fieldKey(line, field)] = message
        }
        for (const [field, label] of SHEET_FIELDS) {
          const message = quantityError(sheetValues[field], label)
          if (message) errors[fieldKey(line, field)] = message
        }
        lines.push({
          stockistId: line.stockistId,
          productId: line.productId,
          openingQty: normalizeQuantity(values.openingQty) ?? '0.00',
          newPurchaseQty: normalizeQuantity(values.newPurchaseQty) ?? '0.00',
          productSalesQty: normalizeQuantity(values.productSalesQty) ?? '0.00',
          ...Object.fromEntries(SHEET_FIELDS.map(([field]) => [field, String(sheetValues[field]).trim() === '' ? null : normalizeQuantity(sheetValues[field])])),
        })
      }
    }
    if (Object.keys(errors).length) {
      setFieldErrors(errors)
      setFormError('Some quantities are not valid.')
      return
    }
    await performSave(lines)
  }

  async function performSave(lines) {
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

  const exportStockist = editable
    ? activeStockist
    : { name: picked.map((stockist) => stockist.name).join('; '), code: '' }
  const exportRecords = tableRows.map((line) => monthCsvRecord(exportStockist, line))
  const noStockists = sheet && sheet.stockists.length === 0
  const noProducts = sheet && sheet.stockists.length > 0 && sheet.stockists.every((stockist) => stockist.lines.length === 0)
  const unassigned = picked.filter((stockist) => stockist.assigned === false)
  const tableCaption = isAll ? 'Products for all stockists' : `${activeStockist.name} products`

  function switchTab(next) {
    setTab(next)
    setPendingTab(null)
    setDrafts({})
    setFieldErrors({})
    setFormError(null)
    setSaved(false)
  }

  // Typed figures belong to the open stockist, so leaving it asks first.
  function selectTab(next) {
    if (next === activeTab) return
    if (dirty) setPendingTab(next)
    else switchTab(next)
  }

  return (
    <PageShell
      title={heading}
      subtitle={subtitle}
      breadcrumbs={breadcrumbs}
      actions={(
        <>
          <Link className="btn btn-outline-secondary" to={back}>Back</Link>
          {editable && status === 'ready' && !noStockists && !noProducts && (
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
          <ContentSection id="bonus-grand" title={isAll ? 'Grand total' : `Grand total · ${activeStockist.name}`}>
            <MonthStats
              totals={grand}
              label="Grand total"
              hint={`${countLabel(picked.length, 'stockist', 'stockists')} · ${countLabel(productCount, 'product', 'products')}`}
            />
          </ContentSection>
          {locked && (
            <div className="alert alert-light" role="status">
              <i className="bi bi-lock-fill" aria-hidden="true" />
              <div>
                <strong>{lockedMonthText(monthMeta?.label, sheet.entryDeadlineLabel)}</strong>
                {' '}Nobody can add or change figures now, Super Admin included. Saved rates never change.
              </div>
            </div>
          )}
          {entryOpenTill && (
            <div className="alert alert-light" role="status">
              <i className="bi bi-unlock-fill" aria-hidden="true" />
              <div>
                <strong>{entryOpenTill}.</strong>
                {' '}{monthMeta?.label} has ended, so its rates are fixed. Quantities can still be entered until {sheet.entryDeadlineLabel}.
                {' '}New rates can only start from {monthKeyLabel(sheet.currentMonth)} or later.
              </div>
            </div>
          )}
          {(sheet.rateChanges ?? []).length > 0 && (
            <div className="alert alert-info" role="status">
              <i className="bi bi-tag-fill" aria-hidden="true" />
              <div>
                <strong>New rates from {monthKeyLabel(sheet.monthKey)}:</strong> {rateChangeSummary({ products: sheet.rateChanges })}.
                {' '}The Rate from column shows the rate each product uses this month.
              </div>
            </div>
          )}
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
              title="No products in this month"
              text={sheet.productsLater > 0
                ? 'Products appear here from the month they are introduced in. Check the Introduced In month on the Product list.'
                : 'Add products on the Product list. They appear here for every stockist.'}
            />
          )}
          {!noStockists && !noProducts && (
            <Tabs label="Stockists" tabs={tabs} value={activeTab} onChange={selectTab}>
              {isAll && (
                <p className="bonus-sheet-note">
                  {locked
                    ? 'Figures are the total of all stockists. This month is locked, so stockist tabs are read-only.'
                    : 'Figures are the total of all stockists. Open a stockist tab to enter values.'}
                </p>
              )}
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
            </Tabs>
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
      <Modal
        open={pendingTab !== null}
        onClose={() => setPendingTab(null)}
        title="Unsaved changes"
        footer={(
          <>
            <button type="button" className="btn btn-outline-secondary" onClick={() => setPendingTab(null)}>Stay</button>
            <button type="button" className="btn btn-primary" onClick={() => switchTab(pendingTab)}>Discard and switch</button>
          </>
        )}
      >
        Switch tab? The quantities you typed for this stockist have not been saved and will be discarded.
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

  const secTotalValueColumn = {
    key: 'secTotalValue',
    header: 'Sec. Total Value',
    width: 'money',
    nowrap: true,
    render: (row) => showMoney(secTotalValue(row)),
  }

  const extraValueColumn = {
    key: 'extraValue',
    header: 'Extra Value',
    width: 'money',
    nowrap: true,
    render: (row) => showMoney(extraValue(row)),
  }

  const secSalesValueColumn = {
    key: 'secSalesValue',
    header: 'Sec. Sales Value',
    width: 'money',
    nowrap: true,
    render: (row) => showMoney(secSalesValue(row)),
  }

  const closingStockValueColumn = {
    key: 'closingStockValue',
    header: 'Closing Stock Value',
    width: 'money',
    nowrap: true,
    render: (row) => showMoney(closingStockValue(row)),
  }

  const computedAfter = {
    secQty: [secTotalValueColumn],
    extraQty: [extraValueColumn, secSalesValueColumn],
    closingStock: [closingStockValueColumn],
  }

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
    {
      // Month the product's rate starts (Rate History). A saved line keeps the rate it was saved with.
      key: 'rateFrom',
      header: 'Rate from',
      width: 'sm',
      nowrap: true,
      title: (row) => (row.rateDiffers ? 'Saved with an earlier rate; saved figures keep the rate they were saved with.' : row.rateFromLabel ?? ''),
      render: (row) => (row.rateFromLabel
        ? (
          <span className="rate-from">
            {row.rateFromLabel}
            {row.rateDiffers && <StatusTag tone="warning" title="Saved with an earlier rate">Saved rate</StatusTag>}
          </span>
        )
        : dash()),
    },
    // Sec. Total Value, Extra Value, Sec. Sales Value and Closing Stock Value are computed (utils/bonus.js): no input, shown after their quantity.
    ...SHEET_FIELDS.flatMap(([field, header]) => [qty(field, header), ...(computedAfter[field] ?? [])]),
  ]
}
