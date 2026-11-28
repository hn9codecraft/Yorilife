import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import TableCard from '../../components/TableCard.jsx'
import DataTable from '../../components/DataTable.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import SearchableSelect from '../../components/SearchableSelect.jsx'
import SegmentedControl from '../../components/SegmentedControl.jsx'
import BarChart from '../../components/BarChart.jsx'
import RefreshControl from '../../components/RefreshControl.jsx'
import ContentSection, { CardGrid } from '../../components/ContentSection.jsx'
import { StatCard, StatCardGroup } from '../../components/StatCard.jsx'
import { CellStack, StatusTag } from '../../components/TableCells.jsx'
import useUrlFilters from '../../hooks/useUrlFilters.js'
import useLiveData from '../../hooks/useLiveData.js'
import { MONTHS, financialYearOptions } from '../../data/bonusCalc.js'
import { formatDate } from '../../data/stockists.js'
import { formatCompact } from '../../utils/chart.js'
import {
  DASHBOARD_FILTER_DEFAULTS,
  LICENCE_BUCKETS,
  MONTH_OPTIONS,
  dashboardLinks,
  dashboardQuery,
  formatAmount,
  formatCount,
  formatQty,
  headquartersForState,
  licenceDueText,
  percentChange,
} from '../../data/dashboard.js'

const EMPTY = []

function monthLabel(value) {
  return MONTHS.find((month) => String(month.value) === String(value))?.label ?? ''
}

function trendFor(pair, comparison) {
  const change = percentChange(pair?.current, pair?.previous)
  return { trend: { direction: change.direction, text: change.text }, hint: comparison ? `vs ${comparison.label}` : null }
}

function DashboardSkeleton() {
  return (
    <div className="dashboard" aria-busy="true">
      <span className="visually-hidden" role="status">Loading dashboard…</span>
      {[0, 1].map((row) => (
        <div key={row} className="stat-card-group" aria-hidden="true">
          {[0, 1, 2, 3].map((card) => (
            <div key={card} className="stat-card">
              <span className="skeleton skeleton--label" />
              <span className="skeleton skeleton--figure" />
              <span className="skeleton skeleton--hint" />
            </div>
          ))}
        </div>
      ))}
      <div className="card dashboard-skeleton__panel" aria-hidden="true"><span className="skeleton skeleton--block" /></div>
    </div>
  )
}

function rankColumn() {
  return { key: 'rank', header: '#', compact: true, align: 'end', render: (row) => <span className="dashboard-rank">{row.rank}</span> }
}

function figureColumns() {
  return [
    { key: 'salesQty', header: 'Sales Qty', width: 'money', sticky: 'end', render: (row) => formatQty(row.salesQty) },
    { key: 'bonus', header: 'Bonus', width: 'money', sticky: 'end', render: (row) => formatAmount(row.bonus) },
  ]
}

function withRank(rows) {
  return rows.map((row, index) => ({ ...row, rank: index + 1 }))
}

function TopTable({ title, caption, rows, nameColumn, emptyText, viewAll }) {
  return (
    <TableCard title={title} toolbar={viewAll}>
      <DataTable
        caption={caption}
        striped
        columns={[rankColumn(), nameColumn, ...figureColumns()]}
        rows={withRank(rows)}
        emptyIcon="bi-bar-chart"
        emptyText={emptyText}
        emptyHint="Figures appear here once Bonus Calc months are saved for this period."
      />
    </TableCard>
  )
}

function SalesSection({ sales, year, month, onPickMonth }) {
  const [metric, setMetric] = useState('salesQty')
  const { kpis, comparison } = sales
  const qty = trendFor(kpis.salesQty, comparison)
  const bonus = trendFor(kpis.bonus, comparison)
  const stock = trendFor(kpis.openingPurchase, comparison)
  const value = trendFor(kpis.salesValue, comparison)
  const active = trendFor(kpis.activeStockists, comparison)
  const chartItems = sales.trend.map((point) => ({ key: String(point.month), label: point.label, short: point.short, value: point[metric] }))
  const period = month ? `${monthLabel(month)} · FY ${year}` : `FY ${year}`

  return (
    <ContentSection title="Sales performance" note={`From Bonus Calc · ${period}`} id="dashboard-sales">
      <StatCardGroup label="Sales figures">
        <StatCard label="Total Sales Qty" value={formatQty(kpis.salesQty.current)} {...qty} tone="info" to={dashboardLinks.bonusCalc(year)} />
        <StatCard label="Total Bonus" value={formatAmount(kpis.bonus.current)} {...bonus} tone="primary" to={dashboardLinks.bonusCalc(year)} />
        <StatCard label="Opening + New Purchase" value={formatQty(kpis.openingPurchase.current)} {...stock} tone="warning" to={dashboardLinks.bonusCalc(year)} />
        <StatCard label="Total Sales Value" value={formatAmount(kpis.salesValue.current)} {...value} tone="success" to={dashboardLinks.bonusCalc(year)} />
        <StatCard label="Active Stockists" value={formatCount(kpis.activeStockists.current)} {...active} tone="accent" to="/sales-office/stockists" />
      </StatCardGroup>

      <TableCard
        title={`Monthly trend · FY ${year}`}
        className="dashboard-trend"
        toolbar={(
          <SegmentedControl
            label="Chart figure"
            value={metric}
            onChange={setMetric}
            options={[{ value: 'salesQty', label: 'Sales Qty' }, { value: 'bonus', label: 'Bonus' }]}
          />
        )}
      >
        <div className="card-body">
          <BarChart
            caption={`${metric === 'bonus' ? 'Bonus' : 'Sales Qty'} by month, FY ${year}`}
            items={chartItems}
            activeKey={month ? String(month) : null}
            formatValue={metric === 'bonus' ? formatAmount : formatQty}
            formatAxis={formatCompact}
            onSelect={(item) => onPickMonth(item.key)}
          />
          <p className="dashboard-note">Click a month to filter the dashboard to it.</p>
        </div>
      </TableCard>

      <CardGrid columns={3}>
        <TopTable
          title="Top 10 Employees"
          caption="Top 10 employees by sales quantity"
          rows={sales.topEmployees}
          emptyText="No employee sales in this period"
          nameColumn={{
            key: 'name',
            header: 'Employee',
            render: (row) => (
              <Link className="table-link" to={month ? dashboardLinks.bonusMonth(year, row.id, month) : dashboardLinks.bonusCalc(year)}>
                <CellStack primary={row.name} secondary={row.code} strong />
              </Link>
            ),
          }}
        />
        <TopTable
          title="Top 10 Stockists"
          caption="Top 10 stockists by sales quantity"
          rows={sales.topStockists}
          emptyText="No stockist sales in this period"
          nameColumn={{
            key: 'name',
            header: 'Stockist',
            render: (row) => (
              <Link className="table-link" to={dashboardLinks.stockist(row)}>
                <CellStack primary={row.name} secondary={[row.code, row.headquartersName].filter(Boolean).join(' · ')} strong />
              </Link>
            ),
          }}
        />
        <TopTable
          title="Top 10 Products"
          caption="Top 10 products by sales quantity"
          rows={sales.topProducts}
          emptyText="No product sales in this period"
          nameColumn={{
            key: 'name',
            header: 'Product',
            render: (row) => (
              <Link className="table-link" to={dashboardLinks.product(row)}>
                <CellStack primary={row.name} secondary={row.packagingUnit} strong />
              </Link>
            ),
          }}
        />
      </CardGrid>
    </ContentSection>
  )
}

function CountsSection({ counts }) {
  return (
    <ContentSection title="Records" note="Live counts. Deleted records are not counted." id="dashboard-records">
      <StatCardGroup label="Record counts">
        {counts.stockists !== undefined && <StatCard label="Stockists" value={formatCount(counts.stockists)} hint="Stockist Entry" to="/sales-office/stockists" />}
        {counts.employees !== undefined && <StatCard label="Employees" value={formatCount(counts.employees)} hint="Employee List" to="/sales-office/employees" />}
        {counts.products !== undefined && <StatCard label="Products" value={formatCount(counts.products)} hint="Product List" to="/products/list" />}
        {counts.headquarters !== undefined && (
          <StatCard
            label="Headquarters"
            value={formatCount(counts.headquarters)}
            hint={`in ${formatCount(counts.statesWithHeadquarters)} ${counts.statesWithHeadquarters === 1 ? 'state' : 'states'}`}
            to="/sales-office/headquarter-list"
          />
        )}
      </StatCardGroup>
    </ContentSection>
  )
}

const BUCKET_LINK = { expired: 'expired', within30: 'soon' }

function AlertsSection({ alerts }) {
  const { licences } = alerts
  const bucket = Object.fromEntries(LICENCE_BUCKETS.map((item) => [item.key, item]))

  return (
    <ContentSection title="Alerts" note="Drug 20B, Drug 21B, Food and FSSAI licences expired or due within 90 days" id="dashboard-alerts">
      <StatCardGroup label="Licence expiry">
        {LICENCE_BUCKETS.map((item) => (
          <StatCard
            key={item.key}
            label={`Licences ${item.label.toLowerCase()}`}
            value={formatCount(licences[item.key])}
            hint={item.key === 'expired' ? 'Renew now' : 'Valid-up-to date'}
            tone={item.cardTone}
            to={BUCKET_LINK[item.key] ? dashboardLinks.stockistsByLicence(BUCKET_LINK[item.key]) : '/sales-office/stockists'}
          />
        ))}
      </StatCardGroup>

      <TableCard title="Licence Expiry" count={licences.total}>
        <DataTable
          caption="Licences expired or expiring within 90 days"
          striped
          rows={licences.items}
          rowKey={(row) => `${row.stockistId}-${row.licence}`}
          columns={[
            {
              key: 'name',
              header: 'Stockist',
              render: (row) => (
                <Link className="table-link" to={dashboardLinks.stockist(row)}>
                  <CellStack primary={row.name} secondary={`${row.licenceLabel} · ${formatDate(row.validUpto)}`} strong />
                </Link>
              ),
            },
            {
              key: 'days',
              header: 'Status',
              nowrap: true,
              align: 'end',
              sticky: 'end',
              render: (row) => <StatusTag tone={bucket[row.bucket]?.tone ?? 'neutral'}>{licenceDueText(row.days)}</StatusTag>,
            },
          ]}
          emptyIcon="bi-patch-check"
          emptyText="No licences due in the next 90 days"
        />
      </TableCard>
    </ContentSection>
  )
}

export default function DashboardPage() {
  const [filters, setFilter, clearFilters] = useUrlFilters(DASHBOARD_FILTER_DEFAULTS)
  const path = `/api/dashboard${dashboardQuery(filters)}`
  const { data, status, error, refreshing, lastUpdated, refresh } = useLiveData(path)

  const options = data?.options ?? { financialYears: EMPTY, states: EMPTY, headquarters: EMPTY, employees: EMPTY }
  const sections = data?.sections ?? {}
  const year = data?.filters?.financialYear ?? filters.fy
  const month = filters.month
  const years = useMemo(() => financialYearOptions([year, ...(options.financialYears ?? EMPTY)].filter(Boolean)), [year, options.financialYears])
  const offices = headquartersForState(options.headquarters, filters.state)

  const nameOf = (list, id) => list.find((item) => String(item.id) === String(id))?.name ?? ''
  const chips = [
    month && { key: 'month', label: `Month: ${monthLabel(month)}`, onRemove: () => setFilter('month', '') },
    filters.state && { key: 'state', label: `State: ${nameOf(options.states, filters.state)}`, onRemove: () => setFilter({ state: '', hq: '' }) },
    filters.hq && { key: 'hq', label: `Headquarter: ${nameOf(options.headquarters, filters.hq)}`, onRemove: () => setFilter('hq', '') },
    filters.employee && { key: 'employee', label: `Employee: ${nameOf(options.employees, filters.employee)}`, onRemove: () => setFilter('employee', '') },
  ].filter(Boolean)

  const hasSales = Boolean(sections.sales)

  return (
    <PageShell actions={<RefreshControl lastUpdated={lastUpdated} refreshing={refreshing || (status === 'loading' && Boolean(data))} onRefresh={refresh} />}>
      {hasSales && (
        <div className="card dashboard-filters">
          <FilterBar label="Dashboard filters" chips={chips} onClearAll={() => clearFilters(['month', 'state', 'hq', 'employee'])}>
            <SearchableSelect
              id="dashboard-fy"
              label="Financial year"
              labelHidden
              ariaLabel="Financial year"
              value={year}
              clearable={false}
              onChange={(value) => setFilter('fy', value)}
              options={years.map((item) => ({ value: item, label: `FY ${item}` }))}
              placeholder="Financial year"
              className="filter-bar__control"
            />
            <SearchableSelect
              id="dashboard-month"
              label="Month"
              labelHidden
              ariaLabel="Month"
              value={month}
              onChange={(value) => setFilter('month', value)}
              options={MONTH_OPTIONS}
              placeholder="All months"
              className="filter-bar__control"
            />
            <SearchableSelect
              id="dashboard-state"
              label="State"
              labelHidden
              ariaLabel="State"
              value={filters.state}
              onChange={(value) => {
                const keepHq = value && offices.some((office) => String(office.id) === filters.hq && String(office.stateId) === value)
                setFilter({ state: value, hq: keepHq ? filters.hq : '' })
              }}
              options={options.states.map((state) => ({ value: String(state.id), label: state.name }))}
              placeholder="All states"
              noResultsText="No state matches"
              className="filter-bar__control"
            />
            <SearchableSelect
              id="dashboard-hq"
              label="Headquarter"
              labelHidden
              ariaLabel="Headquarter"
              value={filters.hq}
              onChange={(value) => setFilter('hq', value)}
              options={offices.map((office) => ({ value: String(office.id), label: office.name, keywords: [office.stateName] }))}
              placeholder="All headquarters"
              noResultsText="No headquarter matches"
              className="filter-bar__control"
            />
            <SearchableSelect
              id="dashboard-employee"
              label="Employee"
              labelHidden
              ariaLabel="Employee"
              value={filters.employee}
              onChange={(value) => setFilter('employee', value)}
              options={options.employees.map((employee) => ({
                value: String(employee.id),
                label: employee.code ? `${employee.name} (${employee.code})` : employee.name,
                keywords: [employee.code].filter(Boolean),
              }))}
              placeholder="All employees"
              noResultsText="No employee matches"
              className="filter-bar__control"
            />
          </FilterBar>
        </div>
      )}

      {status === 'loading' && !data && <DashboardSkeleton />}

      {status === 'error' && (
        <div className="alert alert-danger" role="alert">
          <i className="bi bi-exclamation-octagon-fill" aria-hidden="true" />
          <div>
            {error?.message || 'The dashboard could not be loaded.'}{' '}
            <button type="button" className="btn btn-sm btn-outline-danger ms-2" onClick={refresh}>Try again</button>
          </div>
        </div>
      )}

      {data && error && (
        <div className="alert alert-warning" role="alert">
          <i className="bi bi-exclamation-triangle-fill" aria-hidden="true" />
          <div>{error.message || 'The latest figures could not be loaded.'} The figures below are from the last successful update.</div>
        </div>
      )}

      {data && (
        <div className={`dashboard${refreshing ? ' is-refreshing' : ''}`}>
          {hasSales && (
            <SalesSection sales={sections.sales} year={year} month={month} onPickMonth={(value) => setFilter('month', value === month ? '' : value)} />
          )}
          {sections.counts && <CountsSection counts={sections.counts} />}
          {sections.alerts && <AlertsSection alerts={sections.alerts} />}
        </div>
      )}
    </PageShell>
  )
}
