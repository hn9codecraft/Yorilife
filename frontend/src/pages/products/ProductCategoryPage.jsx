import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { Tooltip } from 'bootstrap'
import PageShell from '../../components/PageShell.jsx'
import DataTransferActions from '../../components/DataTransferActions.jsx'
import DataStatusNotice from '../../components/DataStatusNotice.jsx'
import TableSection, { TableSectionStack } from '../../components/TableSection.jsx'
import DataTable from '../../components/DataTable.jsx'
import FilterBar from '../../components/FilterBar.jsx'
import FormModal from '../../components/FormModal.jsx'
import ConfirmDialog from '../../components/ConfirmDialog.jsx'
import ExportCsvButton from '../../components/ExportCsvButton.jsx'
import { LabelNote, TextField } from '../../components/FormField.jsx'
import TextListField from '../../components/TextListField.jsx'
import { textListRows } from '../../components/textListRows.js'
import { CellStack, CountValue } from '../../components/TableCells.jsx'
import useErpData from '../../data/useErpData.js'
import usePermission from '../../data/usePermission.js'
import useEditor from '../../hooks/useEditor.js'
import useFormState from '../../hooks/useFormState.js'
import useUrlFilters from '../../hooks/useUrlFilters.js'
import { formatDateTime } from '../../data/headquarterList.js'
import {
  PRODUCT_CATEGORY_CSV,
  categoryItemMatches,
  categoryItemValue,
  categoryTableCsv,
  columnNamesProblem,
  reservedColumnIndex,
  ACTION_COLUMN_MESSAGE,
  nameTaken,
  valueTaken,
} from '../../data/productList.js'
import { measureNameColumnWidth } from '../../utils/tableWidth.js'

const FILTER_DEFAULTS = Object.freeze({ qt: '', qg: '' })

/**
 * Every table on this page is described by one config:
 *   columns  [{ key, header, value(record) }]   table columns before Products; the first is pinned
 *   fields   [{ key, label, required, unique, note, value(record) }]   item form fields
 *   toBody(values)   form values -> API body
 *   matches(record, query)   search
 *   usage    show the automatic Products and Last Updated columns (built-in tables only)
 */
const nameOnly = (base) => ({
  ...base,
  columns: [{ key: 'name', header: base.title, value: (record) => record.name ?? '' }],
  fields: [{ key: 'name', label: base.label, required: true, unique: true, note: 'unique, not case-sensitive', placeholder: base.placeholder, value: (record) => record.name ?? '' }],
  toBody: (values) => ({ name: values.name.trim() }),
  usage: true,
  matches: (record, query) => (record.name ?? '').toLowerCase().includes(query.trim().toLowerCase()),
})

/** Product Type and Product Group share one shape: a unique name. */
const KINDS = {
  type: nameOnly({
    title: 'Product Type',
    plural: 'product types',
    label: 'Product Type',
    emptyHint: 'Add the kinds of product you sell. Products pick one product type.',
    collection: 'productTypes',
    filterKey: 'qt',
    productFilter: 'type',
    placeholder: 'e.g. Tablet, Capsule, Syrup',
  }),
  group: nameOnly({
    title: 'Product Group',
    plural: 'product groups',
    label: 'Product Group',
    emptyHint: 'Add groups like Focus Product or Best Selling. Products pick one product group.',
    collection: 'productGroups',
    filterKey: 'qg',
    productFilter: 'group',
    placeholder: 'e.g. Focus Product, Best Selling, Popular',
  }),
}

/**
 * Settings for an extra category table added from this page (e.g. "Brand").
 * Its columns are named by the admin; the first column is the item's name.
 */
function customConfig(table) {
  const columns = table.columns?.length ? table.columns : [{ id: 'name', name: table.name }]
  const valueOf = (column) => (record) => (column.id === 'name' ? record.name ?? '' : categoryItemValue(record, column))
  return {
    title: table.name,
    plural: `${table.name} items`,
    label: table.name,
    emptyHint: `Add the ${table.name} items. Products pick one of them by ${columns[0].name}.`,
    productFilter: null,
    // Only the admin's own columns, then the automatic Edit / Delete actions.
    usage: false,
    columns: columns.map((column) => ({ key: `col-${column.id}`, header: column.name, value: valueOf(column) })),
    fields: columns.map((column, index) => ({
      key: `values.${column.id}`,
      label: column.name,
      required: index === 0,
      unique: index === 0,
      note: index === 0 ? 'unique, shown in the product form' : null,
      value: valueOf(column),
    })),
    toBody: (values) => ({
      values: Object.fromEntries(columns.map((column) => [String(column.id), values[`values.${column.id}`].trim() || null])),
    }),
    matches: (record, query) => categoryItemMatches(record, columns, query),
  }
}

const RESERVED_TABLE_NAMES = ['product type', 'product group']

const MAX_COLUMNS = 20

/** The Actions column every table gets: shown locked in the table form. */
const AUTO_ACTIONS_ROW = [{ key: 'actions', value: 'Actions', note: 'Edit and Delete — added automatically' }]

/** Add or edit an extra category table: its name and its columns. */
function CategoryTableForm({ formId, record, tables, onSave }) {
  const form = useFormState(
    {
      name: record?.name ?? '',
      columns: textListRows(record?.id ? (record.columns ?? []).map((column) => ({ id: column.id, value: column.name })) : ['']),
    },
    (values) => {
      const errors = {}
      const name = values.name.trim()
      if (!name) errors.name = 'Enter the table name.'
      else if (RESERVED_TABLE_NAMES.includes(name.toLowerCase()) || nameTaken(tables, name, record?.id)) errors.name = 'A table with this name already exists.'
      const columns = columnNamesProblem(values.columns.map((row) => row.value))
      if (columns) errors.columns = columns.message
      return errors
    },
  )
  // A column named "Action(s)" (e.g. from before this rule) is flagged at once, not only on Save.
  const names = form.values.columns.map((row) => row.value)
  const reserved = reservedColumnIndex(names)
  const problem = columnNamesProblem(names)
  const columnsError = form.errors.columns ?? (reserved >= 0 ? ACTION_COLUMN_MESSAGE : null)
  const invalidRows = columnsError && problem && problem.index >= 0 ? [problem.index] : []

  return (
    <form
      id={formId}
      className="row g-3"
      noValidate
      onSubmit={form.handleSubmit((values) => onSave({
        name: values.name.trim(),
        columns: values.columns.map((row) => ({ id: row.id ?? null, name: row.value.trim() })),
      }))}
    >
      <TextField
        id={form.fieldId('name')}
        label={<LabelNote label="Table Name" note="unique, shown as a new table on this page" />}
        required
        value={form.values.name}
        onChange={form.set('name')}
        error={form.errors.name}
        maxLength={100}
        autoComplete="off"
        placeholder="e.g. Therapy, Division, Brand"
        className="col-12"
      />
      <TextListField
        id={form.fieldId('columns')}
        label={<LabelNote label="Columns" note="text, at least one" />}
        required
        rows={form.values.columns}
        onChange={form.set('columns')}
        error={columnsError}
        invalidRows={invalidRows}
        fixedRows={AUTO_ACTIONS_ROW}
        addLabel="Add column"
        itemLabel={(index) => `Column ${index + 1} name`}
        placeholder="e.g. Brand Name, Company"
        min={1}
        max={MAX_COLUMNS}
        help={record?.id
          ? 'The first column is the item name that products pick. Actions (Edit and Delete) is added to every row automatically. Removing a column hides it and its values.'
          : 'The first column is the item name that products pick. Actions (Edit and Delete) is added to every row automatically. The table is added below Product Group and can be edited or deleted later.'}
      />
    </form>
  )
}

/** Add or edit one item: one text field per column of its table. */
function CategoryForm({ formId, config, record, records, onSave }) {
  const { fields } = config
  const form = useFormState(
    Object.fromEntries(fields.map((field) => [field.key, record ? field.value(record) : ''])),
    (values) => {
      const errors = {}
      fields.forEach((field) => {
        const text = values[field.key].trim()
        if (field.required && !text) errors[field.key] = `Enter the ${field.label.toLowerCase()}.`
        else if (field.unique && valueTaken(records, field.value, text, record?.id)) errors[field.key] = `This ${field.label.toLowerCase()} already exists.`
      })
      return errors
    },
  )

  return (
    <form id={formId} className="row g-3" noValidate onSubmit={form.handleSubmit((values) => onSave(config.toBody(values)))}>
      {fields.map((field) => (
        <TextField
          key={field.key}
          id={form.fieldId(field.key)}
          label={<LabelNote label={field.label} note={field.note} />}
          required={field.required}
          value={form.values[field.key]}
          onChange={form.set(field.key)}
          error={form.errors[field.key]}
          maxLength={100}
          autoComplete="off"
          placeholder={field.placeholder}
          className={fields.length > 1 ? 'col-md-6' : 'col-12'}
        />
      ))}
    </form>
  )
}

/** Hover tip for a disabled row action. The button itself cannot show one. */
function ActionHint({ title, children }) {
  const ref = useRef(null)
  useEffect(() => {
    const node = ref.current
    if (!node) return undefined
    const tip = new Tooltip(node, { title, container: 'body', placement: 'top', animation: false })
    return () => {
      tip._activeTrigger = tip._activeTrigger || {}
      tip.dispose()
    }
  }, [title])
  return <span ref={ref} className="table-action" title={title}>{children}</span>
}

function CategoryTable({ config, csv, records, canManage, query, onQuery, onAdd, onEdit, onDelete, onEditTable, onDeleteTable, nameColumn }) {
  const rows = query.trim() ? records.filter((record) => config.matches(record, query)) : records

  const locked = `Cannot delete: products are linked to this ${config.label.toLowerCase()}`
  const tableUsed = records.some((record) => record.productCount > 0)
  const columns = [
    ...config.columns.map((column, index) => (index === 0
      ? { key: column.key, header: column.header, sticky: 'start', truncate: true, title: column.value, render: (record) => <CellStack strong primary={column.value(record)} /> }
      : { key: column.key, header: column.header, width: 'lg', truncate: true, title: column.value, render: (record) => column.value(record) || null })),
    ...(config.usage ? [
      {
        key: 'products',
        header: 'Products',
        width: 'sm',
        align: 'end',
        render: (record) => (
          <CountValue
            count={record.productCount}
            to={record.productCount > 0 && config.productFilter ? `/products/list?${config.productFilter}=${record.id}` : null}
            title={record.productCount > 0 ? `Show the ${record.productCount} products` : 'No products'}
          />
        ),
      },
      {
        key: 'updated',
        header: 'Last Updated',
        width: 'xl',
        render: (record) => (record.updatedAt
          ? <CellStack primary={formatDateTime(record.updatedAt)} secondary={record.createdAt ? `Created ${formatDateTime(record.createdAt)}` : null} />
          : null),
      },
    ] : []),
    {
      key: 'actions',
      header: 'Actions',
      align: 'end',
      nowrap: true,
      sticky: 'end',
      render: (record) => canManage ? (
        <div className="table-actions">
          <button type="button" className="btn btn-sm btn-outline-secondary btn-icon" aria-label={`Edit ${record.name}`} title="Edit" onClick={() => onEdit(record)}>
            <i className="bi bi-pencil" aria-hidden="true" />
          </button>
          <ActionHint title={record.productCount > 0 ? locked : 'Delete'}>
            <button
              type="button"
              className="btn btn-sm btn-outline-danger btn-icon"
              aria-label={record.productCount > 0 ? `Delete ${record.name}. ${locked}` : `Delete ${record.name}`}
              disabled={record.productCount > 0}
              onClick={() => onDelete(record)}
            >
              <i className="bi bi-trash" aria-hidden="true" />
            </button>
          </ActionHint>
        </div>
      ) : null,
    },
  ]

  return (
    <TableSection
      title={config.title}
      count={records.length}
      actions={canManage && (
        <div className="d-flex gap-2">
          {onEditTable && (
            <ActionHint title="Edit this table">
              <button type="button" className="btn btn-outline-secondary" aria-label="Edit table" onClick={onEditTable}>
                <i className="bi bi-pencil" aria-hidden="true" />
              </button>
            </ActionHint>
          )}
          {onDeleteTable && (
            <ActionHint title={tableUsed ? `Cannot delete: products use items of ${config.title}` : 'Delete this table'}>
              <button
                type="button"
                className="btn btn-outline-danger"
                disabled={tableUsed}
                aria-label={tableUsed ? `Delete table. Cannot delete: products use items of ${config.title}` : 'Delete table'}
                onClick={onDeleteTable}
              >
                <i className="bi bi-trash" aria-hidden="true" />
              </button>
            </ActionHint>
          )}
          <button type="button" className="btn btn-primary" onClick={onAdd}>
            <i className="bi bi-plus-lg" aria-hidden="true" /> Add {config.label.toLowerCase()}
          </button>
        </div>
      )}
    >
      <FilterBar
        label={`Filter ${config.plural}`}
        search={{ value: query, onChange: onQuery, label: `Search ${config.plural}`, placeholder: `Search ${config.label.toLowerCase()}` }}
        chips={query ? [{ key: 'q', label: `Search: ${query}`, onRemove: () => onQuery('') }] : []}
        onClearAll={() => onQuery('')}
        shown={rows.length}
        total={records.length}
        noun={config.plural}
        actions={(
          <ExportCsvButton
            name={csv.filename}
            headers={csv.headers}
            auditKind="product_categories_csv"
            mask={false}
            records={rows.map((record) => ({
              ...Object.fromEntries(config.columns.map((column, index) => [csv.headers[index], column.value(record) ?? ''])),
              ...(config.usage ? {
                Products: record.productCount ?? 0,
                'Last updated': record.updatedAt ? formatDateTime(record.updatedAt) : '',
              } : {}),
            }))}
          />
        )}
      />
      <DataTable
        caption={config.title}
        striped
        nameColumn={nameColumn}
        columns={columns}
        rows={rows}
        emptyIcon={records.length ? 'bi-search' : 'bi-inbox'}
        emptyText={records.length ? `No ${config.plural} match "${query.trim()}"` : `No ${config.plural} yet`}
        emptyHint={records.length ? 'Try a different search, or clear it to see all.' : config.emptyHint}
        emptyAction={records.length
          ? <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => onQuery('')}>Clear search</button>
          : canManage && (
            <button type="button" className="btn btn-primary btn-sm" onClick={onAdd}>
              <i className="bi bi-plus-lg" aria-hidden="true" /> Add {config.label.toLowerCase()}
            </button>
          )}
      />
    </TableSection>
  )
}

export default function ProductCategoryPage() {
  const { state, actions } = useErpData()
  const canManage = usePermission('catalogue.manage')
  const editor = useEditor()
  const tableEditor = useEditor()
  // Which table the item form is for: 'type', 'group', or an extra table id.
  const [editing, setEditing] = useState({ kind: 'type', tableId: null })
  const [deleting, setDeleting] = useState(null)
  const [deletingTable, setDeletingTable] = useState(null)
  const [filters, setFilter] = useUrlFilters(FILTER_DEFAULTS)
  const [customQueries, setCustomQueries] = useState({})

  const customTables = state.productCategoryTables ?? []
  const tableOf = (tableId) => customTables.find((table) => String(table.id) === String(tableId))
  const recordsOf = (kind, tableId = null) => (kind === 'custom' ? tableOf(tableId)?.items ?? [] : state[KINDS[kind].collection] ?? [])
  const configOf = (kind, tableId = null) => (kind === 'custom' ? customConfig(tableOf(tableId) ?? { name: 'Item' }) : KINDS[kind])
  const nameLabels = [
    'Product Type',
    'Product Group',
    ...recordsOf('type').map((record) => record.name),
    ...recordsOf('group').map((record) => record.name),
    ...customTables.flatMap((table) => {
      const [first] = customConfig(table).columns
      return [first.header, ...(table.items ?? []).map((item) => first.value(item))]
    }),
  ]
  const [nameColumn, setNameColumn] = useState()
  useLayoutEffect(() => {
    setNameColumn(measureNameColumnWidth(nameLabels))
    // Labels are the only input; the array is rebuilt every render.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [nameLabels.join('\n')])
  const openNew = (kind, tableId = null) => { setEditing({ kind, tableId }); editor.openNew() }
  const openEdit = (kind, record, tableId = null) => { setEditing({ kind, tableId }); editor.openEdit(record) }
  const config = configOf(editing.kind, editing.tableId)

  return (
    <PageShell
      actions={(
        <>
          <DataTransferActions module="product_categories" />
          {canManage && (
            <button type="button" className="btn btn-primary" onClick={tableEditor.openNew}>
              <i className="bi bi-plus-lg" aria-hidden="true" /> Add table
            </button>
          )}
        </>
      )}
    >
      <DataStatusNotice />
      {/* Product Type, Product Group, then the tables added with "Add table", in the order they were added. */}
      <TableSectionStack>
        {['type', 'group'].map((kind) => (
          <CategoryTable
            key={kind}
            config={KINDS[kind]}
            csv={PRODUCT_CATEGORY_CSV[kind]}
            records={recordsOf(kind)}
            canManage={canManage}
            query={filters[KINDS[kind].filterKey]}
            onQuery={(value) => setFilter(KINDS[kind].filterKey, value)}
            onAdd={() => openNew(kind)}
            onEdit={(record) => openEdit(kind, record)}
            onDelete={(record) => setDeleting({ kind, record })}
            nameColumn={nameColumn}
          />
        ))}
        {customTables.map((table) => (
          <CategoryTable
            key={`custom-${table.id}`}
            config={customConfig(table)}
            csv={categoryTableCsv(table)}
            records={table.items ?? []}
            canManage={canManage}
            query={customQueries[table.id] ?? ''}
            onQuery={(value) => setCustomQueries((current) => ({ ...current, [table.id]: value }))}
            onAdd={() => openNew('custom', table.id)}
            onEdit={(record) => openEdit('custom', record, table.id)}
            onDelete={(record) => setDeleting({ kind: 'custom', tableId: table.id, record })}
            onEditTable={() => tableEditor.openEdit(table)}
            onDeleteTable={() => setDeletingTable(table)}
            nameColumn={nameColumn}
          />
        ))}
      </TableSectionStack>

      <FormModal
        size="lg"
        variant="wide"
        open={editor.open}
        onClose={editor.close}
        title={`${editor.record?.id ? 'Edit' : 'Add'} ${config.label.toLowerCase()}`}
        renderForm={(formId) => (
          <CategoryForm
            key={`${editing.kind}-${editing.tableId ?? ''}-${editor.session}`}
            formId={formId}
            config={config}
            record={editor.record}
            records={recordsOf(editing.kind, editing.tableId)}
            onSave={async (values) => {
              if (editing.kind === 'custom') await actions.saveCategoryItem(editing.tableId, { id: editor.record?.id, ...values })
              else await actions.saveProductCategory(editing.kind, { id: editor.record?.id, ...values })
              editor.close()
            }}
          />
        )}
      />

      <FormModal
        open={tableEditor.open}
        onClose={tableEditor.close}
        title={tableEditor.record?.id ? 'Edit table' : 'Add table'}
        renderForm={(formId) => (
          <CategoryTableForm
            key={tableEditor.session}
            formId={formId}
            record={tableEditor.record}
            tables={customTables}
            onSave={async (values) => {
              await actions.saveCategoryTable({ id: tableEditor.record?.id, ...values })
              tableEditor.close()
            }}
          />
        )}
      />

      <ConfirmDialog
        open={Boolean(deleting)}
        onClose={() => setDeleting(null)}
        title={`Delete ${deleting ? configOf(deleting.kind, deleting.tableId).label.toLowerCase() : ''}`}
        confirmLabel="Delete"
        onConfirm={() => (deleting.kind === 'custom'
          ? actions.deleteCategoryItem(deleting.record.id)
          : actions.deleteProductCategory(deleting.kind, deleting.record.id))}
      >
        Delete {deleting?.record.name}? It cannot be deleted while a product uses it.
      </ConfirmDialog>

      <ConfirmDialog
        open={Boolean(deletingTable)}
        onClose={() => setDeletingTable(null)}
        title="Delete table"
        confirmLabel="Delete table"
        onConfirm={() => actions.deleteCategoryTable(deletingTable.id).catch((error) => {
          throw new Error(error?.fields?.record ?? error?.message)
        })}
      >
        Delete the {deletingTable?.name} table and its {deletingTable?.items?.length ?? 0} items? It cannot be deleted while a product uses one of its items.
      </ConfirmDialog>
    </PageShell>
  )
}
