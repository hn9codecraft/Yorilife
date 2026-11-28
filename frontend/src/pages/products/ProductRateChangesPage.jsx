import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import ContentSection from '../../components/ContentSection.jsx'
import { StatCard, StatCardGroup } from '../../components/StatCard.jsx'
import TableSection, { TableSectionStack } from '../../components/TableSection.jsx'
import DataTable from '../../components/DataTable.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import SearchableSelect from '../../components/SearchableSelect.jsx'
import ListPager from '../../components/ListPager.jsx'
import LoadingIndicator from '../../components/LoadingIndicator.jsx'
import ChangeValue from '../../components/ChangeValue.jsx'
import { CellStack, StatusTag } from '../../components/TableCells.jsx'
import { formatDateTime } from '../../data/selectors.js'
import { MONTHS } from '../../data/bonusCalc.js'
import { api } from '../../api/client.js'
import { buildCsv, csvFilename, downloadCsv } from '../../utils/csv.js'
import {
  RATE_CHANGES_CSV_HEADERS,
  RATE_FIELDS,
  RATE_STATUS,
  formatRateValue,
  rateChangeCsvRecord,
  rateYearOptions,
} from '../../data/productRates.js'

const PAGE_SIZE = 50
const STATUS_OPTIONS = [
  { value: 'upcoming', label: 'Upcoming' },
  { value: 'current', label: 'Current' },
  { value: 'past', label: 'Past' },
  { value: 'replaced', label: 'Replaced' },
]
const MONTH_OPTIONS = MONTHS.map((month) => ({ value: String(month.value), label: month.label }))

const EMPTY_FILTERS = { q: '', year: '', month: '', status: '' }

function fieldOf(row, key) {
  return (row.fields ?? []).find((field) => field.field === key)
}

function compactRateValue(field, value) {
  const formatted = formatRateValue(field, value)
  if (field === 'scheme' || formatted === 'Not set') return formatted
  return formatted.replace(/^₹\s*/, '')
}

function RateChangeCell({ field }) {
  if (!field) return '—'
  const from = compactRateValue(field.field, field.from)
  const to = compactRateValue(field.field, field.to)
  if (!field.changed) {
    return <span className="rate-change-cell">{to}</span>
  }
  return <ChangeValue from={from} to={to} stacked />
}

export default function ProductRateChangesPage() {
  const navigate = useNavigate()
  const [status, setStatus] = useState('loading')
  const [error, setError] = useState(null)
  const [data, setData] = useState(null)
  const [filters, setFilters] = useState(EMPTY_FILTERS)
  const [offset, setOffset] = useState(0)
  const [exportError, setExportError] = useState(null)
  const [exporting, setExporting] = useState(false)

  useEffect(() => {
    const controller = new AbortController()
    const params = new URLSearchParams()
    params.set('limit', String(PAGE_SIZE))
    params.set('offset', String(offset))
    if (filters.q) params.set('q', filters.q)
    if (filters.year) params.set('year', filters.year)
    if (filters.month) params.set('month', filters.month)
    if (filters.status) params.set('status', filters.status)
    setStatus('loading')
    setError(null)
    api(`/api/product-rates?${params}`, { signal: controller.signal })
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
  }, [filters, offset])

  const yearOptions = data?.rateYearOptions ?? rateYearOptions(data?.currentMonth)
  const items = data?.items ?? []
  const stats = data?.stats ?? { upcomingProducts: 0, effectiveThisMonth: 0, totalChanges: 0 }
  const chips = useMemo(() => {
    const list = []
    if (filters.year) list.push({ key: 'year', label: `Year: ${filters.year}`, onRemove: () => { setOffset(0); setFilters((current) => ({ ...current, year: '' })) } })
    if (filters.month) {
      const month = MONTHS.find((item) => String(item.value) === filters.month)
      list.push({ key: 'month', label: `Month: ${month?.label ?? filters.month}`, onRemove: () => { setOffset(0); setFilters((current) => ({ ...current, month: '' })) } })
    }
    if (filters.status) {
      const option = STATUS_OPTIONS.find((item) => item.value === filters.status)
      list.push({ key: 'status', label: `Status: ${option?.label ?? filters.status}`, onRemove: () => { setOffset(0); setFilters((current) => ({ ...current, status: '' })) } })
    }
    return list
  }, [filters])

  const columns = [
    {
      key: 'product',
      header: 'Product',
      sticky: 'start',
      className: 'table-col--rate-product',
      title: (row) => row.productName,
      render: (row) => (
        <Link to={`/products/list/${row.productId}`} className="table-link" aria-label={`${row.productName}: open rate history`}>
          <CellStack strong primary={row.productName} secondary={row.packagingUnit ?? (row.productDeleted ? 'Deleted product' : null)} />
        </Link>
      ),
    },
    {
      key: 'effectiveFrom',
      header: 'From',
      className: 'table-col--rate-from',
      nowrap: true,
      title: (row) => (row.effectiveUntilLabel ? `${row.effectiveLabel} – ${row.effectiveUntilLabel}` : `${row.effectiveLabel} onwards`),
      render: (row) => row.effectiveLabel,
    },
    ...RATE_FIELDS.map(([field, label, kind]) => ({
      key: field,
      header: label,
      width: kind === 'text' ? undefined : 'money',
      compact: kind === 'text',
      align: 'end',
      nowrap: true,
      title: (row) => {
        const item = fieldOf(row, field)
        if (!item) return ''
        const from = formatRateValue(field, item.from)
        const to = formatRateValue(field, item.to)
        return item.changed ? `${from} → ${to}` : to
      },
      render: (row) => <RateChangeCell field={fieldOf(row, field)} />,
    })),
    {
      key: 'status',
      header: 'Status',
      className: 'table-col--rate-status',
      nowrap: true,
      render: (row) => (
        <StatusTag tone={RATE_STATUS[row.status]?.tone ?? 'neutral'}>
          {RATE_STATUS[row.status]?.label ?? row.status}
        </StatusTag>
      ),
    },
    {
      key: 'changed',
      header: 'Changed',
      width: 'lg',
      title: (row) => [row.changedBy, formatDateTime(row.changedAt), row.reason].filter(Boolean).join(' · '),
      render: (row) => (
        <div className="cell-stack">
          <span className="cell-stack__primary table-truncate">{row.changedBy ?? '—'}</span>
          <span className="cell-stack__secondary table-truncate">{formatDateTime(row.changedAt)}</span>
          {row.reason ? <span className="cell-stack__secondary table-truncate" title={row.reason}>{row.reason}</span> : null}
        </div>
      ),
    },
  ]

  async function exportCsv() {
    if (exporting) return
    setExporting(true)
    setExportError(null)
    try {
      const params = new URLSearchParams()
      params.set('limit', '5000')
      params.set('offset', '0')
      if (filters.q) params.set('q', filters.q)
      if (filters.year) params.set('year', filters.year)
      if (filters.month) params.set('month', filters.month)
      if (filters.status) params.set('status', filters.status)
      const payload = await api(`/api/product-rates?${params}`)
      const records = (payload.items ?? []).map((row) => rateChangeCsvRecord({
        ...row,
        statusLabel: RATE_STATUS[row.status]?.label ?? row.status,
        changedAtLabel: formatDateTime(row.changedAt),
      }))
      const filename = csvFilename('product-rate-changes')
      await api('/api/exports', { method: 'POST', body: { kind: 'product_rate_changes_csv', filename, rowCount: records.length } })
      downloadCsv(filename, buildCsv(RATE_CHANGES_CSV_HEADERS, records, { mask: false }))
    } catch (err) {
      setExportError(err.message || 'The export could not be recorded.')
    } finally {
      setExporting(false)
    }
  }

  return (
    <PageShell
      title="Rate Changes"
      subtitle="Every product rate change in one place: what changed, from when, who changed it and why."
    >
      {status === 'loading' && !data && <LoadingIndicator label="Loading rate changes…" />}
      {status === 'error' && (
        <div className="alert alert-danger" role="alert">
          <i className="bi bi-exclamation-octagon-fill" aria-hidden="true" />
          <div>{error?.message || 'Rate changes could not be loaded.'}</div>
        </div>
      )}
      {data && (
        <>
          <ContentSection title="Overview" note={`As of ${data.currentMonthLabel}`} id="rate-changes-overview">
            <StatCardGroup label="Rate change figures">
              <StatCard label="Upcoming changes" value={String(stats.upcomingProducts)} hint="Starts in a later month" tone="warning" />
              <StatCard label="Effective this month" value={String(stats.effectiveThisMonth)} hint={`Starting ${data.currentMonthLabel}`} tone="info" />
              <StatCard label="Total changes" value={String(stats.totalChanges)} hint="Excluding opening rates" tone="success" />
            </StatCardGroup>
          </ContentSection>

          <TableSectionStack>
            <TableSection title="Rate changes" count={data.total}>
              <FilterBar
                label="Filter rate changes"
                search={{ value: filters.q, onChange: (q) => { setOffset(0); setFilters((current) => ({ ...current, q })) }, label: 'Search products', placeholder: 'Search product' }}
                shown={items.length}
                total={data.total}
                noun="changes"
                chips={chips}
                onClearAll={() => { setOffset(0); setFilters(EMPTY_FILTERS) }}
                actions={(
                  <button type="button" className="btn export-csv__button" onClick={exportCsv} disabled={exporting || data.total === 0} aria-label="Export CSV">
                    <i className="bi bi-download" aria-hidden="true" />
                  </button>
                )}
              >
                <SearchableSelect
                  id="rate-changes-year"
                  label="Year"
                  labelHidden
                  ariaLabel="Effective from year"
                  value={filters.year}
                  onChange={(year) => { setOffset(0); setFilters((current) => ({ ...current, year })) }}
                  options={yearOptions}
                  placeholder="Year"
                  className="filter-bar__control"
                />
                <SearchableSelect
                  id="rate-changes-month"
                  label="Month"
                  labelHidden
                  ariaLabel="Effective from month"
                  value={filters.month}
                  onChange={(month) => { setOffset(0); setFilters((current) => ({ ...current, month })) }}
                  options={MONTH_OPTIONS}
                  placeholder="Month"
                  className="filter-bar__control"
                />
                <SearchableSelect
                  id="rate-changes-status"
                  label="Status"
                  labelHidden
                  ariaLabel="Status"
                  value={filters.status}
                  onChange={(value) => { setOffset(0); setFilters((current) => ({ ...current, status: value })) }}
                  options={STATUS_OPTIONS}
                  placeholder="Status"
                  className="filter-bar__control"
                />
              </FilterBar>
              {exportError && <p className="text-danger small px-4 mb-0" role="alert">{exportError}</p>}
              <div className="rate-changes-table">
                <DataTable
                  caption="Rate changes"
                  striped
                  fit
                  columns={columns}
                  rows={items}
                  rowKey={(row) => String(row.id)}
                  emptyIcon="bi-arrow-left-right"
                  emptyText="No rate changes yet"
                  emptyHint="A change appears here when a Super Admin adds a new rate from Rate History."
                  onRowClick={(row) => navigate(`/products/list/${row.productId}`)}
                />
              </div>
              <div className="px-4 py-3">
                <ListPager total={data.total} limit={data.limit || PAGE_SIZE} offset={offset} onPage={(page) => setOffset((page - 1) * (data.limit || PAGE_SIZE))} label="Rate change pages" />
              </div>
            </TableSection>
          </TableSectionStack>
        </>
      )}
    </PageShell>
  )
}
