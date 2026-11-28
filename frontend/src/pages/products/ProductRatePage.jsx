import { Fragment, useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import ContentSection from '../../components/ContentSection.jsx'
import DataTable from '../../components/DataTable.jsx'
import EmptyState from '../../components/EmptyState.jsx'
import ExportCsvButton from '../../components/ExportCsvButton.jsx'
import FormModal from '../../components/FormModal.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import SearchableSelect from '../../components/SearchableSelect.jsx'
import ChangeValue from '../../components/ChangeValue.jsx'
import TableSection, { TableSectionStack } from '../../components/TableSection.jsx'
import { LabelNote, TextAreaField, TextField } from '../../components/FormField.jsx'
import { CellStack, StatusTag } from '../../components/TableCells.jsx'
import { StatCard, StatCardGroup } from '../../components/StatCard.jsx'
import useRouteMeta from '../../hooks/useRouteMeta.js'
import useFormState from '../../hooks/useFormState.js'
import useErpData from '../../data/useErpData.js'
import { api } from '../../api/client.js'
import { formatDateTime } from '../../data/selectors.js'
import { moneyError } from '../../data/productList.js'
import {
  NOT_SET,
  RATE_FIELDS,
  RATE_STATUS,
  changedValuesText,
  currentRateView,
  formatRateValue,
  isPastMonth,
  monthKey,
  monthKeyLabel,
  parseMonthKey,
  rateChanges,
  rateFieldChanged,
  rateMonthOptions,
  rateYearOptions,
} from '../../data/productRates.js'

const RATE_CSV_HEADERS = ['Effective from', 'Effective until', 'Status', 'MRP', 'PTR', 'PTS', 'Scheme', 'Net rate', 'Changed fields', 'Reason', 'Changed by', 'Changed at']

/** A rate value in a table cell: "Not set" stays visible (muted), changed values are highlighted. */
function RateValue({ field, value, changed = false }) {
  const empty = value === null || value === undefined || value === ''
  const className = ['rate-value', empty && 'rate-value--unset', changed && 'rate-value--changed'].filter(Boolean).join(' ')
  return (
    <span className={className} title={changed ? 'Changed in this rate' : undefined}>
      {formatRateValue(field, value)}
      {changed && <span className="visually-hidden"> (changed)</span>}
    </span>
  )
}

function periodText(rate) {
  if (!rate) return ''
  return rate.effectiveUntilLabel ? `${rate.effectiveLabel} – ${rate.effectiveUntilLabel}` : `${rate.effectiveLabel} onwards`
}

/** Add new rate: month + year (current month or later), the five values, a reason, and a live preview. */
function AddRateForm({ formId, productId, history, onSaved }) {
  const current = currentRateView(history)
  // A rate starts in the current month or later, and never before the month the product is introduced in.
  const introducedKey = history.product?.introducedFrom ?? ''
  const startKey = introducedKey > history.currentMonth ? introducedKey : history.currentMonth
  const start = parseMonthKey(startKey)
  const form = useFormState(
    {
      effectiveFrom: start ? String(start.month) : '',
      year: start ? String(start.year) : '',
      ...Object.fromEntries(RATE_FIELDS.map(([field]) => [field, current?.[field] ?? ''])),
      reason: '',
    },
    (values) => {
      const errors = {}
      const key = values.year && values.effectiveFrom ? monthKey(values.year, values.effectiveFrom) : ''
      if (!key) errors.effectiveFrom = 'Choose the month and year the new rate starts.'
      else if (isPastMonth(key, startKey)) errors.effectiveFrom = `${monthKeyLabel(key)} is complete and locked. Choose ${monthKeyLabel(startKey)} or a later month.`
      for (const [field, label, kind] of RATE_FIELDS) {
        if (kind !== 'money') continue
        const message = moneyError(values[field], label)
        if (message) errors[field] = message
      }
      if (String(values.scheme ?? '').trim().length > 50) errors.scheme = 'Scheme must be 50 characters or fewer.'
      const reason = values.reason.trim()
      if (!reason) errors.reason = 'Enter the reason for this rate change.'
      else if (reason.length < 5) errors.reason = 'Reason must be at least 5 characters.'
      return errors
    },
  )
  const key = form.values.year && form.values.effectiveFrom ? monthKey(form.values.year, form.values.effectiveFrom) : ''
  const [preview, setPreview] = useState(null)
  const [previewError, setPreviewError] = useState(null)

  useEffect(() => {
    if (!key || isPastMonth(key, startKey)) {
      setPreview(null)
      return undefined
    }
    const controller = new AbortController()
    setPreviewError(null)
    api(`/api/products/${productId}/rates/preview?effectiveFrom=${encodeURIComponent(key)}`, { signal: controller.signal })
      .then(setPreview)
      .catch((err) => {
        if (err.name === 'AbortError') return
        setPreview(null)
        setPreviewError(err.message || 'The preview could not be loaded.')
      })
    return () => controller.abort()
  }, [key, productId, startKey])

  const inForce = preview?.inForce ?? null
  const changes = rateChanges(inForce, form.values)
  const months = rateMonthOptions(form.values.year, startKey)

  const submit = async (values) => {
    if (changes.length === 0) {
      throw Object.assign(new Error(`These are the rates already in force from ${monthKeyLabel(key)}. Change at least one value.`), { fields: {} })
    }
    const payload = await api(`/api/products/${productId}/rates`, {
      method: 'POST',
      body: {
        effectiveFrom: key,
        ...Object.fromEntries(RATE_FIELDS.map(([field]) => [field, String(values[field] ?? '').trim() === '' ? null : String(values[field]).trim()])),
        reason: values.reason.trim(),
      },
    })
    await onSaved(payload)
  }

  return (
    <form id={formId} className="row g-3" noValidate onSubmit={form.handleSubmit(submit)}>
      <SearchableSelect
        id={form.fieldId('effectiveFrom')}
        label={<LabelNote label="Effective from month" note="required" />}
        ariaLabel="Effective from month"
        required
        value={form.values.effectiveFrom}
        onChange={form.set('effectiveFrom')}
        options={months}
        clearable={false}
        placeholder="Choose month"
        noResultsText="No month matches"
        error={form.errors.effectiveFrom}
        className="col-12 col-md-6"
      />
      <SearchableSelect
        id={form.fieldId('year')}
        label={<LabelNote label="Year" note="required" />}
        ariaLabel="Effective from year"
        required
        value={form.values.year}
        onChange={(value) => {
          const allowed = rateMonthOptions(value, startKey)
          form.setMany({ year: value, effectiveFrom: allowed.some((option) => option.value === form.values.effectiveFrom) ? form.values.effectiveFrom : (allowed[0]?.value ?? '') })
        }}
        options={history.rateYearOptions ?? rateYearOptions(startKey)}
        clearable={false}
        placeholder="Choose year"
        error={form.errors.year}
        className="col-12 col-md-6"
      />
      <p className="form-text col-12 rate-form__hint">
        <i className="bi bi-info-circle" aria-hidden="true" /> The rate applies from the 1st of the month chosen, in every calculation from that month on.
        {' '}Only {monthKeyLabel(startKey)} or a later month can be chosen; completed months are locked.
      </p>
      {RATE_FIELDS.map(([field, label, kind]) => (
        <TextField
          key={field}
          id={form.fieldId(field)}
          label={<LabelNote label={label} note={kind === 'money' ? '₹' : 'e.g. 10+2'} />}
          value={form.values[field] ?? ''}
          onChange={form.set(field)}
          error={form.errors[field]}
          inputMode={kind === 'money' ? 'decimal' : undefined}
          maxLength={kind === 'money' ? undefined : 50}
          autoComplete="off"
          placeholder={kind === 'money' ? NOT_SET : 'No scheme'}
          className={field === 'netRate' || field === 'scheme' ? 'col-6 col-md-6' : 'col-6 col-md-4'}
        />
      ))}
      <TextAreaField
        id={form.fieldId('reason')}
        label={<LabelNote label="Reason" note="required, kept in history" />}
        required
        value={form.values.reason}
        onChange={form.set('reason')}
        error={form.errors.reason}
        maxLength={500}
        rows={2}
        placeholder="e.g. Company price revision letter dated 20 Nov 2026"
        className="col-12"
      />
      <div className="col-12">
        <section className="rate-preview" aria-live="polite" aria-label="Preview of this rate change">
          <h3 className="rate-preview__title">Preview</h3>
          {previewError && <p className="rate-preview__line text-danger">{previewError}</p>}
          {!key && <p className="rate-preview__line">Choose a month to see what changes.</p>}
          {preview && (
            <>
              <p className="rate-preview__line">
                <strong>{preview.effectiveLabel}</strong>
                {preview.untilLabel ? ` to ${preview.untilLabel}` : ' onwards'}
                {preview.nextRateLabel && <> · the rate added for {preview.nextRateLabel} still starts then</>}
              </p>
              {inForce && (
                <p className="rate-preview__line">Rate in force for {preview.effectiveLabel} now: from {inForce.effectiveLabel}.</p>
              )}
              {preview.replaces && (
                <p className="rate-preview__line rate-preview__line--warning">
                  <i className="bi bi-arrow-repeat" aria-hidden="true" /> Replaces the {preview.replaces.effectiveLabel} rate added earlier. It stays in history as Replaced.
                </p>
              )}
              {changes.length > 0 ? (
                <ul className="change-list rate-preview__changes">
                  {changes.map((change) => (
                    <li key={change.field}>
                      <span className="change-list__field">{change.label}: </span>
                      <ChangeValue from={change.from} to={change.to} format={(value) => formatRateValue(change.field, value)} />
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="rate-preview__line">No value differs from the rate in force yet.</p>
              )}
              <p className="rate-preview__line">
                {preview.savedLines > 0
                  ? `${preview.savedLines} saved Bonus Calc ${preview.savedLines === 1 ? 'line' : 'lines'} in ${preview.savedLineMonths.join(', ')} (open months) will use this rate.`
                  : 'No saved Bonus Calc lines change.'}
                {' '}Completed (locked) months never change.
              </p>
            </>
          )}
        </section>
      </div>
    </form>
  )
}

export default function ProductRatePage() {
  const { productId } = useParams()
  const routeMeta = useRouteMeta()
  const { actions } = useErpData()
  const [history, setHistory] = useState(null)
  const [status, setStatus] = useState('loading')
  const [error, setError] = useState(null)
  const [reloadToken, setReloadToken] = useState(0)
  const [adding, setAdding] = useState(false)
  const [saved, setSaved] = useState(null)

  useEffect(() => {
    const controller = new AbortController()
    setStatus('loading')
    setError(null)
    api(`/api/products/${productId}/rates`, { signal: controller.signal })
      .then((payload) => {
        setHistory(payload)
        setStatus('ready')
      })
      .catch((err) => {
        if (err.name === 'AbortError') return
        setError(err)
        setStatus('error')
      })
    return () => controller.abort()
  }, [productId, reloadToken])

  const product = history?.product
  const current = history?.current ?? null
  const rates = useMemo(() => history?.rates ?? [], [history])
  const upcoming = history?.upcoming ?? []
  // A product that starts in a later month has no rate in force yet: show its opening (upcoming) rate instead of "Not set".
  const shownRate = currentRateView(history)
  const breadcrumbs = routeMeta.breadcrumbs.map((crumb, index, all) => (
    index === all.length - 1 ? { label: product?.name ?? 'Product rates' } : crumb
  ))
  const heading = product
    ? (
      <>
        {product.name}
        {product.code && <> <span className="page-header__title-meta">(SKU {product.code})</span></>}
      </>
    )
    : 'Product rates'
  const subtitle = product
    ? ['Rate History', product.packagingUnit, product.deleted ? 'Deleted product (read-only)' : null].filter(Boolean).join(' · ')
    : undefined

  const columns = [
    {
      key: 'effectiveFrom',
      header: 'Effective from',
      title: (rate) => periodText(rate),
      render: (rate) => (
        <CellStack
          strong
          primary={rate.effectiveLabel}
          secondary={rate.status === 'replaced' ? 'Replaced by a later entry' : (rate.effectiveUntilLabel ? `until ${rate.effectiveUntilLabel}` : 'onwards')}
        />
      ),
    },
    {
      key: 'status',
      header: 'Status',
      width: 'sm',
      nowrap: true,
      render: (rate) => (
        <StatusTag tone={RATE_STATUS[rate.status]?.tone ?? 'neutral'}>
          {rate.status === 'current' && <i className="bi bi-check-circle-fill" aria-hidden="true" />}
          {rate.status === 'upcoming' && <i className="bi bi-clock" aria-hidden="true" />}
          {rate.status === 'replaced' && <i className="bi bi-arrow-repeat" aria-hidden="true" />}
          {RATE_STATUS[rate.status]?.label ?? rate.status}
        </StatusTag>
      ),
    },
    ...RATE_FIELDS.map(([field, label]) => ({
      key: field,
      header: label,
      width: field === 'scheme' ? 'sm' : 'money',
      nowrap: true,
      render: (rate) => <RateValue field={field} value={rate[field]} changed={rateFieldChanged(rate, field)} />,
    })),
    {
      key: 'changed',
      header: 'Changed',
      title: (rate) => [rate.changedBy ?? (rate.isOpening ? 'System' : ''), formatDateTime(rate.changedAt), rate.reason].filter(Boolean).join(' · '),
      render: (rate) => (
        <div className="cell-stack">
          <span className="cell-stack__primary table-truncate">{rate.changedBy ?? (rate.isOpening ? 'System' : '—')}</span>
          <span className="cell-stack__secondary">{formatDateTime(rate.changedAt)}{rate.isOpening ? ' · Opening rate' : ''}</span>
          {rate.reason ? <span className="cell-stack__secondary table-truncate" title={rate.reason}>{rate.reason}</span> : null}
        </div>
      ),
    },
  ]

  const csvRecords = rates.map((rate) => ({
    'Effective from': rate.effectiveLabel,
    'Effective until': rate.status === 'replaced' ? '' : (rate.effectiveUntilLabel ?? 'onwards'),
    Status: RATE_STATUS[rate.status]?.label ?? rate.status,
    MRP: rate.mrp ?? NOT_SET,
    PTR: rate.ptr ?? NOT_SET,
    PTS: rate.pts ?? NOT_SET,
    Scheme: rate.scheme ?? NOT_SET,
    'Net rate': rate.netRate ?? NOT_SET,
    'Changed fields': rate.changedFields.join(', '),
    Reason: rate.reason,
    'Changed by': rate.changedBy ?? (rate.isOpening ? 'System' : ''),
    'Changed at': formatDateTime(rate.changedAt),
  }))

  const currentItems = RATE_FIELDS.map(([field, label]) => [field, label, formatRateValue(field, shownRate?.[field])])
  const fitChars = Math.max(6, ...currentItems.map(([, , value]) => String(value).length))

  return (
    <PageShell
      title={heading}
      subtitle={subtitle}
      breadcrumbs={breadcrumbs}
      actions={(
        <>
          <Link className="btn btn-outline-secondary" to="/products/list">Back</Link>
          {history?.canManage && (
            <button type="button" className="btn btn-primary" onClick={() => { setSaved(null); setAdding(true) }}>
              <i className="bi bi-plus-lg" aria-hidden="true" /> Add new rate
            </button>
          )}
        </>
      )}
    >
      {status === 'loading' && <LoadingIndicator label="Loading rate history…" />}
      {status === 'error' && (
        error?.status === 404
          ? <EmptyState icon="bi-box2" title="Product not found" text="It may have been removed. Go back to the product list." action={<Link className="btn btn-outline-secondary" to="/products/list">Back</Link>} />
          : (
            <div className="alert alert-danger" role="alert">
              <i className="bi bi-exclamation-octagon-fill" aria-hidden="true" />
              <div>
                {error?.message || 'Rate history could not be loaded.'}{' '}
                <button type="button" className="btn btn-sm btn-outline-danger ms-2" onClick={() => setReloadToken((token) => token + 1)}>Try again</button>
              </div>
            </div>
          )
      )}
      {status === 'ready' && history && (
        <>
          <ContentSection
            id="rate-current"
            title="Current rate"
            note={current
              ? `In force since ${current.effectiveLabel} · applies to ${history.currentMonthLabel}`
              : (shownRate
                ? (
                  <>
                    <StatusTag tone="warning"><i className="bi bi-clock" aria-hidden="true" /> Upcoming</StatusTag>
                    {' '}Starts in {shownRate.effectiveLabel}
                  </>
                )
                : 'No rate recorded for this month yet.')}
          >
            <StatCardGroup label="Current rate">
              {currentItems.map(([field, label, value]) => (
                <Fragment key={field}>
                  <StatCard
                    label={label}
                    value={value}
                    hint={rateFieldChanged(shownRate, field) ? `Changed from ${shownRate.effectiveLabel}` : null}
                    tone={field === 'netRate' ? 'success' : (field === 'scheme' ? 'violet' : 'info')}
                    fitChars={fitChars}
                  />
                </Fragment>
              ))}
            </StatCardGroup>
            {upcoming.length > 0 && (
              <ul className="rate-upcoming" aria-label="Upcoming rates">
                {upcoming.map((rate) => (
                  <li key={rate.id} className="rate-upcoming__item">
                    <StatusTag tone="warning"><i className="bi bi-clock" aria-hidden="true" /> Upcoming</StatusTag>
                    <span>
                      From <strong>{rate.effectiveLabel}</strong>
                      {changedValuesText(rate) && <>: {changedValuesText(rate)}</>}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </ContentSection>
          {saved && (
            <div className="alert alert-success" role="status">
              <i className="bi bi-check-circle-fill" aria-hidden="true" />
              <div>New rate saved from {saved}.</div>
            </div>
          )}
          <TableSectionStack>
            <TableSection
              title="Rate History"
              count={rates.length}
              actions={(
                <ExportCsvButton
                  name={`product-rates-${product?.code || product?.id}`}
                  headers={RATE_CSV_HEADERS}
                  auditKind="product_rates_csv"
                  mask={false}
                  records={csvRecords}
                />
              )}
            >
              <p className="bonus-sheet-note rate-history__note">
                Rows are never edited or deleted. Each rate applies from the 1st of its month until the next rate starts.
                {' '}Saved figures of completed months keep the rate they were saved with.
              </p>
              <DataTable
                caption="Rate History"
                striped
                fit
                columns={columns}
                rows={rates}
                rowKey={(rate) => String(rate.id)}
                emptyIcon="bi-clock-history"
                emptyText="No rates recorded yet"
                emptyHint="The first rate is recorded when the product is added."
              />
            </TableSection>
          </TableSectionStack>
        </>
      )}

      <FormModal
        size="lg"
        variant="wide"
        open={adding && Boolean(history)}
        onClose={() => setAdding(false)}
        title={`Add new rate · ${product?.name ?? ''}`}
        submitLabel="Save new rate"
        renderForm={(formId) => history && (
          <AddRateForm
            key={`${productId}-${reloadToken}-${adding}`}
            formId={formId}
            productId={productId}
            history={history}
            onSaved={async (payload) => {
              setHistory(payload)
              const added = payload.rates.find((rate) => String(rate.id) === String(payload.added))
              setSaved(added ? added.effectiveLabel : 'the chosen month')
              setAdding(false)
              await actions.reload?.()
            }}
          />
        )}
      />
    </PageShell>
  )
}
