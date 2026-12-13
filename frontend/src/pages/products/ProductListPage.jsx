import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import PageShell from '../../components/PageShell.jsx'
import DataTransferActions from '../../components/DataTransferActions.jsx'
import DataStatusNotice from '../../components/DataStatusNotice.jsx'
import TableCard from '../../components/TableCard.jsx'
import DataTable from '../../components/DataTable.jsx'
import SelectionBar from '../../components/SelectionBar.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import FormModal from '../../components/FormModal.jsx'
import ConfirmDialog from '../../components/ConfirmDialog.jsx'
import ExportCsvButton from '../../components/ExportCsvButton.jsx'
import SearchableSelect from '../../components/SearchableSelect.jsx'
import ContentSection from '../../components/ContentSection.jsx'
import { StatCard, StatCardGroup } from '../../components/StatCard.jsx'
import { LabelNote, TextField } from '../../components/FormField.jsx'
import { CellStack, ChipList, StatusTag } from '../../components/TableCells.jsx'
import useErpData from '../../data/useErpData.js'
import usePermission from '../../data/usePermission.js'
import useEditor from '../../hooks/useEditor.js'
import useFormState from '../../hooks/useFormState.js'
import useRowSelection from '../../hooks/useRowSelection.js'
import useUrlFilters from '../../hooks/useUrlFilters.js'
import { financialYearOfMonthKey } from '../../data/bonusCalc.js'
import {
  NONE,
  PRODUCT_CSV,
  PRODUCT_FILTER_DEFAULTS,
  byId,
  customCategoryName,
  filterProducts,
  formatMoney,
  fyName,
  fyRangeLabel,
  introducedMonthOptions,
  introducedStats,
  isScheduledProduct,
  moneyError,
  productCsvRecord,
  productFinancialYear,
  productFyOptions,
} from '../../data/productList.js'

const MONEY_FIELDS = [
  ['mrp', 'MRP'],
  ['ptr', 'PTR'],
  ['pts', 'PTS'],
  ['netRate', 'Net Rate'],
]

const optionsOf = (records) => records.map((record) => ({ value: String(record.id), label: record.name }))
const idOrBlank = (value) => (value == null ? '' : String(value))

/**
 * Add / edit a product. Only the name is required.
 * Rates (MRP, PTR, PTS, Scheme, Net Rate) are set here when the product is added
 * (its opening rate). After that they change only from the product's Rate History
 * ("Add new rate", Super Admin, with a start month and reason), so on edit they are read-only.
 */
function ProductForm({ formId, record, products, types, groups, customTables = [], currentMonth, onSave }) {
  const customKey = (table) => `custom_${table.id}`
  const ratesLocked = Boolean(record?.id)
  // "Introduced in" is open for a new product and while the product has not started; then it is fixed.
  const introducedLocked = Boolean(record?.id) && !isScheduledProduct(record)
  const form = useFormState(
    {
      // Extra category tables from the Category page, one dropdown each.
      ...Object.fromEntries(customTables.map((table) => [customKey(table), idOrBlank(record?.customCategories?.[String(table.id)])])),
      name: record?.name ?? '',
      sku: record?.sku ?? record?.code ?? '',
      productTypeId: idOrBlank(record?.productTypeId),
      packagingUnit: record?.packagingUnit ?? '',
      productGroupId: idOrBlank(record?.productGroupId),
      mrp: record?.mrp ?? '',
      ptr: record?.ptr ?? '',
      pts: record?.pts ?? '',
      scheme: record?.scheme ?? '',
      netRate: record?.netRate ?? '',
      introducedFrom: record?.introducedFrom ?? currentMonth,
    },
    (values) => {
      const errors = {}
      if (!values.name.trim()) errors.name = 'Enter the product name.'
      // Blank means the current month, which the server also uses when the field is left out.
      const introduced = values.introducedFrom || currentMonth
      if (!introducedLocked && introduced && !introducedMonthOptions(currentMonth, record?.introducedFrom).some((option) => option.value === introduced)) {
        errors.introducedFrom = 'Choose the month this product is introduced in.'
      }
      const sku = values.sku.trim().toLowerCase()
      if (sku && products.some((product) => product.id !== record?.id && (product.sku ?? product.code ?? '').trim().toLowerCase() === sku)) {
        errors.sku = 'An active product already uses this SKU.'
      }
      if (values.productTypeId && !types.some((type) => String(type.id) === values.productTypeId)) errors.productTypeId = 'Choose a product type from the list.'
      if (values.productGroupId && !groups.some((group) => String(group.id) === values.productGroupId)) errors.productGroupId = 'Choose a product group from the list.'
      for (const table of customTables) {
        const value = values[customKey(table)]
        if (value && !(table.items ?? []).some((item) => String(item.id) === value)) errors[customKey(table)] = `Choose a ${table.name} from the list.`
      }
      for (const [field, label] of MONEY_FIELDS) {
        const message = moneyError(values[field], label)
        if (message) errors[field] = message
      }
      return errors
    },
  )

  const submit = (values) => onSave({
    name: values.name.trim(),
    sku: values.sku.trim(),
    productTypeId: values.productTypeId,
    packagingUnit: values.packagingUnit.trim(),
    productGroupId: values.productGroupId,
    mrp: values.mrp.toString().trim(),
    ptr: values.ptr.toString().trim(),
    pts: values.pts.toString().trim(),
    scheme: values.scheme.trim(),
    netRate: values.netRate.toString().trim(),
    introducedFrom: values.introducedFrom || currentMonth,
    customCategories: Object.fromEntries(customTables.map((table) => [String(table.id), values[customKey(table)] || null])),
  })

  return (
    <form id={formId} className="row g-3" noValidate onSubmit={form.handleSubmit(submit)}>
      <TextField
        id={form.fieldId('name')}
        label={<LabelNote label="Product Name" note="required" />}
        required
        value={form.values.name}
        onChange={form.set('name')}
        error={form.errors.name}
        maxLength={200}
        autoComplete="off"
        className="col-12 col-md-6"
      />
      <TextField
        id={form.fieldId('sku')}
        label={<LabelNote label="SKU" note="optional, unique" />}
        value={form.values.sku}
        onChange={form.set('sku')}
        error={form.errors.sku}
        maxLength={50}
        autoComplete="off"
        className="col-12 col-md-6"
      />
      <SearchableSelect
        id={form.fieldId('introducedFrom')}
        label={<LabelNote label="Introduced In" note="month and financial year" />}
        ariaLabel="Introduced In"
        value={form.values.introducedFrom || currentMonth}
        onChange={form.set('introducedFrom')}
        options={introducedMonthOptions(currentMonth, record?.introducedFrom)}
        placeholder="Select month"
        noResultsText="No month matches"
        error={form.errors.introducedFrom}
        disabled={introducedLocked}
        className="col-12 col-md-6"
      />
      <p className="form-text col-12 col-md-6 rate-form__hint align-self-center">
        <i className={`bi ${introducedLocked ? 'bi-lock' : 'bi-info-circle'}`} aria-hidden="true" />{' '}
        {introducedLocked
          ? `Fixed: ${record.introducedLabel} has started. It counts in ${fyName(productFinancialYear(record))}.`
          : `Counts in ${fyName(financialYearOfMonthKey(form.values.introducedFrom || currentMonth))}. Bonus Calc offers it, and its rates start, from this month.`}
      </p>
      <SearchableSelect
        id={form.fieldId('productTypeId')}
        label={<LabelNote label="Product Type" note="from Category" />}
        ariaLabel="Product Type"
        value={form.values.productTypeId}
        onChange={form.set('productTypeId')}
        options={optionsOf(types)}
        placeholder={types.length ? 'Search or select product type' : 'No product types yet'}
        noResultsText="No product type matches"
        error={form.errors.productTypeId}
        disabled={types.length === 0}
        className="col-12 col-md-6"
      />
      <TextField
        id={form.fieldId('packagingUnit')}
        label={<LabelNote label="Packaging Unit" note="e.g. 10 x 10 tablets" />}
        value={form.values.packagingUnit}
        onChange={form.set('packagingUnit')}
        error={form.errors.packagingUnit}
        maxLength={100}
        autoComplete="off"
        className="col-12 col-md-6"
      />
      <SearchableSelect
        id={form.fieldId('productGroupId')}
        label={<LabelNote label="Product Group" note="from Category" />}
        ariaLabel="Product Group"
        value={form.values.productGroupId}
        onChange={form.set('productGroupId')}
        options={optionsOf(groups)}
        placeholder={groups.length ? 'Search or select product group' : 'No product groups yet'}
        noResultsText="No product group matches"
        error={form.errors.productGroupId}
        disabled={groups.length === 0}
        className="col-12 col-md-6"
      />
      {customTables.map((table) => (
        <SearchableSelect
          key={table.id}
          id={form.fieldId(customKey(table))}
          label={<LabelNote label={table.name} note="from Category" />}
          ariaLabel={table.name}
          value={form.values[customKey(table)]}
          onChange={form.set(customKey(table))}
          options={optionsOf(table.items ?? [])}
          placeholder={(table.items ?? []).length ? `Search or select ${table.name.toLowerCase()}` : `No ${table.name.toLowerCase()} items yet`}
          noResultsText={`No ${table.name.toLowerCase()} matches`}
          error={form.errors[customKey(table)]}
          disabled={(table.items ?? []).length === 0}
          className="col-12 col-md-6"
        />
      ))}
      {ratesLocked && (
        <p className="form-text col-12 rate-form__hint">
          <i className="bi bi-lock" aria-hidden="true" /> Rates change only from Rate History, from a chosen month with a reason.
          {' '}<Link to={`/products/list/${record.id}`}>Open Rate History</Link>
        </p>
      )}
      <TextField
        id={form.fieldId('scheme')}
        label={<LabelNote label="Scheme" note="e.g. 10+1" />}
        value={form.values.scheme}
        onChange={form.set('scheme')}
        error={form.errors.scheme}
        maxLength={50}
        autoComplete="off"
        readOnly={ratesLocked}
        className={`col-12 col-md-6${ratesLocked ? ' rate-field--locked' : ''}`}
      />
      {MONEY_FIELDS.map(([field, label]) => (
        <TextField
          key={field}
          id={form.fieldId(field)}
          label={<LabelNote label={label} note="₹" />}
          value={form.values[field]}
          onChange={form.set(field)}
          error={form.errors[field]}
          inputMode="decimal"
          autoComplete="off"
          placeholder="0.00"
          readOnly={ratesLocked}
          className={`col-6 col-md-3${ratesLocked ? ' rate-field--locked' : ''}`}
        />
      ))}
    </form>
  )
}

export default function ProductListPage() {
  const { state, actions } = useErpData()
  const canManage = usePermission('products.manage')
  const canDelete = usePermission('products.delete')
  const editor = useEditor()
  const [filters, setFilter, clearFilters] = useUrlFilters(PRODUCT_FILTER_DEFAULTS)
  const [deleting, setDeleting] = useState(null)
  const [deletingMany, setDeletingMany] = useState(false)

  const types = useMemo(() => state.productTypes ?? [], [state.productTypes])
  const groups = useMemo(() => state.productGroups ?? [], [state.productGroups])
  const typesById = useMemo(() => byId(types), [types])
  const groupsById = useMemo(() => byId(groups), [groups])
  const customTables = useMemo(() => state.productCategoryTables ?? [], [state.productCategoryTables])
  // Deleted products are not shown (their records and history are kept).
  const products = useMemo(() => (state.products ?? []).filter((product) => !product.deletedAt), [state.products])

  const rows = filterProducts(products, filters)
  const selection = useRowSelection(rows)

  // "Today" comes from the server (India time), never from the browser clock.
  const currentMonth = state.meta?.currentMonth ?? ''
  const currentFy = state.meta?.currentFinancialYear ?? financialYearOfMonthKey(currentMonth)
  const statsFy = filters.fy || currentFy
  const stats = introducedStats(products, statsFy)
  const fyOptions = productFyOptions(products, currentFy)

  const typeOptions = [{ value: NONE, label: 'No product type' }, ...optionsOf(types)]
  const groupOptions = [{ value: NONE, label: 'No product group' }, ...optionsOf(groups)]
  const optionLabel = (options, value) => options.find((option) => option.value === value)?.label ?? value
  const chips = [
    filters.q && { key: 'q', label: `Search: ${filters.q}` },
    filters.type && { key: 'type', label: `Product type: ${optionLabel(typeOptions, filters.type)}` },
    filters.group && { key: 'group', label: `Product group: ${optionLabel(groupOptions, filters.group)}` },
    filters.fy && { key: 'fy', label: `Introduced in: ${fyName(filters.fy)}` },
  ].filter(Boolean).map((chip) => ({ ...chip, onRemove: () => setFilter(chip.key, '') }))

  const money = (key, header) => ({
    key,
    header,
    width: 'money',
    render: (product) => formatMoney(product[key]),
  })

  const columns = [
    {
      key: 'name',
      header: 'Product',
      width: 'xl',
      sticky: 'start',
      truncate: true,
      title: (product) => [product.name, product.sku].filter(Boolean).join(' · '),
      render: (product) => (
        <Link to={`/products/list/${product.id}`} className="table-link" aria-label={`${product.name}: open rate history`}>
          <CellStack strong primary={product.name} secondary={product.sku ? `SKU ${product.sku}` : null} />
        </Link>
      ),
    },
    {
      key: 'introduced',
      header: 'Introduced In',
      width: 'md',
      nowrap: true,
      title: (product) => `${product.introducedLabel ?? ''} · ${fyName(productFinancialYear(product))}`,
      render: (product) => (product.introducedLabel ? (
        <CellStack
          primary={(
            <>
              {product.introducedLabel}
              {isScheduledProduct(product) && <>{' '}<StatusTag tone="warning" title="Not in Bonus Calc until this month">Starts later</StatusTag></>}
            </>
          )}
          secondary={fyName(productFinancialYear(product))}
        />
      ) : null),
    },
    { key: 'type', header: 'Product Type', width: 'md', render: (product) => typesById.get(String(product.productTypeId ?? ''))?.name ?? null },
    { key: 'packagingUnit', header: 'Packaging Unit', width: 'md', truncate: true, title: (product) => product.packagingUnit, render: (product) => product.packagingUnit },
    {
      key: 'group',
      header: 'Product Group',
      width: 'md',
      render: (product) => {
        const group = groupsById.get(String(product.productGroupId ?? ''))
        return group ? <ChipList items={[group.name]} label="Product group" /> : null
      },
    },
    ...customTables.map((table) => ({
      key: `custom-${table.id}`,
      header: table.name,
      width: 'md',
      render: (product) => {
        const name = customCategoryName(product, table)
        return name ? <ChipList items={[name]} label={table.name} /> : null
      },
    })),
    money('mrp', 'MRP'),
    money('ptr', 'PTR'),
    money('pts', 'PTS'),
    { key: 'scheme', header: 'Scheme', width: 'sm', nowrap: true, render: (product) => product.scheme },
    money('netRate', 'Net Rate'),
    {
      key: 'actions',
      header: 'Actions',
      align: 'end',
      nowrap: true,
      sticky: 'end',
      render: (product) => (
        <div className="table-actions">
          <Link className="btn btn-sm btn-outline-secondary btn-icon" to={`/products/list/${product.id}`} aria-label={`Rate history of ${product.name}`} title="Rate history">
            <i className="bi bi-clock-history" aria-hidden="true" />
          </Link>
          {canManage && (
            <button type="button" className="btn btn-sm btn-outline-secondary btn-icon" aria-label={`Edit ${product.name}`} title="Edit" onClick={() => editor.openEdit(product)}>
              <i className="bi bi-pencil" aria-hidden="true" />
            </button>
          )}
          {canDelete && (
            <button type="button" className="btn btn-sm btn-outline-danger btn-icon" aria-label={`Delete ${product.name}`} title="Delete" onClick={() => setDeleting(product)}>
              <i className="bi bi-trash" aria-hidden="true" />
            </button>
          )}
        </div>
      ),
    },
  ]

  return (
    <PageShell
      actions={(
        <>
          <DataTransferActions module="products" />
          {canManage && (
            <button type="button" className="btn btn-primary" onClick={editor.openNew}>
              <i className="bi bi-plus-lg" aria-hidden="true" /> Add product
            </button>
          )}
        </>
      )}
    >
      <DataStatusNotice />
      <ContentSection title="Overview" note="Products are counted in the financial year (April to March) they are introduced in" id="product-overview">
        <StatCardGroup label="Product figures">
          <StatCard label="Total products" value={String(stats.total)} hint="Across all financial years" tone="primary" />
          <StatCard label={`New in ${fyName(statsFy)}`} value={String(stats.inFy)} hint={fyRangeLabel(statsFy)} tone="success" />
          <StatCard label="Starting later" value={String(stats.scheduled)} hint="Introduced in a future month" tone="warning" />
        </StatCardGroup>
      </ContentSection>
      <TableCard title="Products" count={products.length}>
        <FilterBar
          label="Filter products"
          search={{ value: filters.q, onChange: (value) => setFilter('q', value), label: 'Search products', placeholder: 'Search name or SKU' }}
          chips={chips}
          onClearAll={() => clearFilters()}
          shown={rows.length}
          total={products.length}
          noun="products"
          actions={(
            <ExportCsvButton
              name={PRODUCT_CSV.filename}
              headers={[...PRODUCT_CSV.headers, ...customTables.map((table) => table.name)]}
              auditKind="products_csv"
              mask={false}
              records={rows.map((product) => ({
                ...productCsvRecord(product, typesById, groupsById),
                ...Object.fromEntries(customTables.map((table) => [table.name, customCategoryName(product, table)])),
              }))}
            />
          )}
        >
          <SearchableSelect
            id="product-list-type"
            label="Product Type"
            labelHidden
            value={filters.type}
            onChange={(value) => setFilter('type', value)}
            options={typeOptions}
            placeholder="All product types"
            noResultsText="No product type matches"
            className="filter-bar__control"
          />
          <SearchableSelect
            id="product-list-group"
            label="Product Group"
            labelHidden
            value={filters.group}
            onChange={(value) => setFilter('group', value)}
            options={groupOptions}
            placeholder="All product groups"
            noResultsText="No product group matches"
            className="filter-bar__control"
          />
          <SearchableSelect
            id="product-list-fy"
            label="Introduced in financial year"
            labelHidden
            value={filters.fy}
            onChange={(value) => setFilter('fy', value)}
            options={fyOptions}
            placeholder="All financial years"
            noResultsText="No financial year matches"
            className="filter-bar__control"
          />
        </FilterBar>
        {canDelete && <SelectionBar count={selection.count} onDelete={() => setDeletingMany(true)} onClear={selection.clear} />}
        <DataTable
          caption="Products"
          striped
          selection={canDelete ? {
            isSelected: (product) => selection.isSelected(product.id),
            onToggle: (product) => selection.toggle(product.id),
            onToggleAll: selection.toggleAll,
            allSelected: selection.allSelected,
            indeterminate: selection.indeterminate,
            label: (product) => `Select ${product.name}`,
          } : null}
          columns={columns}
          rows={rows}
          emptyIcon={products.length ? 'bi-funnel' : 'bi-box2'}
          emptyText={products.length ? 'No products match your filters' : 'No products yet'}
          emptyHint={products.length ? 'Change or clear the filters to see more products.' : 'Add your first product. Only the product name is required.'}
          emptyAction={products.length
            ? <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => clearFilters()}>Clear filters</button>
            : canManage && (
              <button type="button" className="btn btn-primary btn-sm" onClick={editor.openNew}>
                <i className="bi bi-plus-lg" aria-hidden="true" /> Add product
              </button>
            )}
        />
      </TableCard>

      <FormModal
        size="lg"
        variant="wide"
        open={editor.open}
        onClose={editor.close}
        title={editor.record?.id ? 'Edit product' : 'Add product'}
        renderForm={(formId) => (
          <ProductForm
            key={editor.session}
            formId={formId}
            record={editor.record}
            products={products}
            types={types}
            groups={groups}
            customTables={customTables}
            currentMonth={currentMonth}
            onSave={async (values) => {
              await actions.saveProductListItem({ id: editor.record?.id, ...values })
              editor.close()
            }}
          />
        )}
      />

      <ConfirmDialog
        open={Boolean(deleting)}
        onClose={() => setDeleting(null)}
        title="Delete product"
        confirmLabel="Delete"
        onConfirm={() => actions.deleteProduct(deleting.id)}
      >
        Delete {deleting?.name}? It is removed from the product list; its record and change history are kept.
      </ConfirmDialog>

      <ConfirmDialog
        open={deletingMany}
        onClose={() => setDeletingMany(false)}
        title="Delete selected products"
        confirmLabel="Delete selected"
        onConfirm={async () => {
          await actions.deleteMany('products', selection.selectedIds)
          selection.clear()
        }}
      >
        Delete {selection.count} products? They are removed from the product list; their records and change history are kept.
      </ConfirmDialog>
    </PageShell>
  )
}