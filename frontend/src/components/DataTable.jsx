import { Fragment, useEffect, useLayoutEffect, useRef, useState } from 'react'
import EmptyState from './EmptyState.jsx'
import { capToPinnedMax, fillColumnIndex, stickyEndRight, tableMinWidth } from '../utils/tableWidth.js'

/**
 * Responsive data table inside the standard .table-container.
 * columns: [{ key, header, render?(row), align?: 'end', nowrap?: bool, srOnlyHeader?: bool,
 *             width?: 'sm'|'md'|'lg'|'xl'|'money', sticky?: 'start'|'end', truncate?: bool, title?(row) }]
 *   width     min-width from the --table-col-* tokens ('money': right-aligned amount)
 *   The table's min-width is the sum of its column widths, so no column can
 *   hide under a pinned column; narrower screens scroll sideways instead.
 *   sticky    pin the column while the table scrolls sideways.
 *             Several 'end' columns stack from the right (Total, then Actions).
 *   truncate  one line with … ; the tooltip is title(row) or the rendered text
 *   compact   as narrow as its content (one line); wide columns take the rest
 *   key 'actions' is always compact, right-aligned and on one line.
 *   headerNode  optional JSX shown in the header cell instead of `header` (e.g. a month with a lock icon);
 *             `header` stays plain text for sort labels and the stacked phone layout.
 * striped (optional): zebra rows.
 * fit (optional): for narrow panels (the Dashboard top-10 tables). The table fills its panel with no sideways scroll:
 *   text columns wrap, 'money' columns stay on one line, nothing is pinned and there is no blank filler column.
 *   Use it instead of a min-width table when the panel is only about a third to half of the page.
 * nameColumn (optional): shared width for the pinned first column.
 *   Sibling tables pass the same value so they line up.
 *   Without it, the column is measured from this table's own header and cells
 *   (exactly as wide as the text; no truncation).
 *   A blank column just before the pinned end columns takes leftover width, so
 *   the row still spans the card and Actions stays on the right edge.
 * scroll (default true): the standard list box used on every page: the same max
 *   height (--table-scroll-max-height), scroll on both axes and a sticky header
 *   (theme.css .table-container). Pass scroll={false} only for the App Approvals
 *   pop-up table, which grows to its rows.
 * Empty cell values (null, '', '—') show a muted "—".
 * renderAfterRow (optional): (row) => node shown in a full-width row under that row, or null.
 * selection (optional): { isSelected(row), onToggle(row), onToggleAll(), allSelected, indeterminate, label(row), isDisabled?(row) }
 * With no rows, shows `empty` (if given) or a shared EmptyState row under the
 * headers: icon (emptyIcon), title (emptyText), hint (emptyHint) and an
 * optional button (emptyAction).
 */
function sortLabel(column, sort) {
  if (!sort || sort.key !== column.key) return `${column.header}, not sorted`
  return `${column.header}, sorted ${sort.direction === 'asc' ? 'ascending' : 'descending'}`
}

const EMPTY = <span className="table-empty-value">—</span>

function isBlank(value) {
  return value == null || value === false || value === '' || value === '—' || value === '-'
}

function cellContent(column, row) {
  const value = column.render ? column.render(row) : row[column.key]
  if (column.key === 'actions') return value || null
  if (isBlank(value)) return EMPTY
  if (!column.truncate) return value
  const title = column.title?.(row) ?? (typeof value === 'string' || typeof value === 'number' ? String(value) : undefined)
  return <span className="table-truncate" title={title}>{value}</span>
}

/** Tooltip for the pinned first column, whose content is cut with … past its max width. */
function pinnedTitle(column, row) {
  const title = column.title?.(row)
  if (title) return title
  const value = row[column.key]
  return typeof value === 'string' || typeof value === 'number' ? String(value) : undefined
}

function SelectCheckbox({ checked, indeterminate = false, onChange, label, disabled = false }) {
  const ref = useRef(null)

  useEffect(() => {
    if (ref.current) ref.current.indeterminate = Boolean(indeterminate) && !checked
  }, [indeterminate, checked])

  return (
    <input
      ref={ref}
      type="checkbox"
      className="form-check-input table-select"
      checked={checked}
      disabled={disabled}
      aria-label={label}
      onChange={onChange}
    />
  )
}


/** Intrinsic width of a cell's contents, not the already-sized column. */
function cellContentWidth(cell) {
  const range = document.createRange()
  range.selectNodeContents(cell)
  return range.getBoundingClientRect().width
}

/** Pixel width of the Actions column: the widest button row (or header
 *  label) plus cell padding. Must not use cell.scrollWidth: that includes
 *  the locked column width, so each remeasure would add padding again. */
function measureActionsColumnWidth(table) {
  const cells = [...table.querySelectorAll('.table-col--actions')]
  if (cells.length === 0) return undefined
  let content = 0
  for (const cell of cells) {
    const inner = cell.querySelector('.table-actions')
    content = Math.max(
      content,
      inner ? inner.getBoundingClientRect().width : cellContentWidth(cell),
    )
  }
  if (content <= 0) return undefined
  const style = getComputedStyle(cells[0])
  const extra = (parseFloat(style.paddingLeft) || 0) + (parseFloat(style.paddingRight) || 0)
    + (parseFloat(style.borderLeftWidth) || 0) + (parseFloat(style.borderRightWidth) || 0)
  return `${Math.ceil(content + extra)}px`
}

/**
 * Mark the scroll wrapper with is-scrolled-start / has-more-end so pinned
 * columns show an edge shadow only while content is hidden behind them.
 */
function useScrollEdges(ref, deps) {
  useEffect(() => {
    const box = ref.current
    if (!box) return undefined
    const update = () => {
      const max = box.scrollWidth - box.clientWidth
      box.classList.toggle('is-scrolled-start', box.scrollLeft > 1)
      box.classList.toggle('has-more-end', max - box.scrollLeft > 1)
    }
    update()
    box.addEventListener('scroll', update, { passive: true })
    const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(update)
    observer?.observe(box)
    if (box.firstElementChild) observer?.observe(box.firstElementChild)
    return () => {
      box.removeEventListener('scroll', update)
      observer?.disconnect()
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps)
}



/** Width of the pinned name column: the widest header or cell, as rendered. */
function measureStickyNameWidth(table) {
  table.style.setProperty('--table-name-col', 'max-content')
  let px = 0
  for (const cell of table.querySelectorAll('.table-col--sticky-start')) {
    px = Math.max(px, Math.ceil(cell.getBoundingClientRect().width))
  }
  return px > 0 ? `${px}px` : undefined
}

export default function DataTable({ columns, rows, caption, empty, emptyText = 'No records yet.', emptyHint = null, emptyIcon = 'bi-inbox', emptyAction = null, rowKey = (row) => row.id, rowClassName = null, sort = null, onSort = null, selection = null, renderAfterRow = null, striped = false, fit = false, nameColumn, scroll = true, onRowClick = null }) {
  const boxRef = useRef(null)
  const showEmpty = rows.length === 0 && Boolean(empty)
  const [measuredName, setMeasuredName] = useState(nameColumn)
  useScrollEdges(boxRef, [showEmpty, rows.length, columns.length])
  useLayoutEffect(() => {
    const table = boxRef.current?.querySelector('table')
    if (!table) return undefined
    // Size the first sticky column to its text (longest name or the header),
    // with no fixed width and no ellipsis. Bonus Calc still caps its year list
    // so the month columns stay visible.
    const natural = nameColumn || measureStickyNameWidth(table)
    const width = table.closest('.bonus-year') ? capToPinnedMax(table, natural) : natural
    if (width) {
      table.style.setProperty('--table-name-col', width)
      setMeasuredName((current) => (current === width ? current : width))
    }
    const actionWidth = measureActionsColumnWidth(table)
    if (actionWidth) table.style.setProperty('--table-col-actions', actionWidth)
    return undefined
  }, [nameColumn, scroll, rows, columns])
  if (showEmpty) return empty

  const stickyEnds = columns.filter((column) => column.sticky === 'end')
  const stickyEndEdge = stickyEnds[0]?.key
  const stickyEndLast = stickyEnds[stickyEnds.length - 1]?.key
  const cellClass = (column) =>
    [
      (column.align === 'end' || column.width === 'money') && 'text-end',
      column.width === 'money' && 'text-nowrap',
      column.nowrap && 'text-nowrap',
      (column.width ? `table-col--${column.width}` : (!column.sticky && column.key !== 'actions' && 'table-col--auto')),
      column.sticky && `table-col--sticky-${column.sticky}`,
      column.sticky === 'end' && column.key === stickyEndEdge && 'table-col--sticky-end-edge',
      column.sticky === 'end' && column.key === stickyEndLast && 'table-col--sticky-end-last',
      column.key === 'actions' && 'table-col--actions',
      column.compact && 'table-col--compact',
      column.className,
    ].filter(Boolean).join(' ') || undefined
  const cellStyle = (column) => (column.sticky === 'end' ? { right: stickyEndRight(columns, column) } : undefined)
  const showFill = !fit
  const fillAt = fillColumnIndex(columns)
  const columnCount = columns.length + (selection ? 1 : 0) + (showFill ? 1 : 0)
  const stickyStart = columns.some((column) => column.sticky === 'start')
  const tableClass = [
    'table table-hover',
    striped && 'table--striped',
    stickyStart && 'table--sticky-start',
    showFill && 'table--banded',
    fit && 'table--fit',
    selection && 'table--has-select',
  ].filter(Boolean).join(' ')
  const nameWidth = nameColumn || measuredName
  const slots = (renderColumn) => {
    const items = []
    columns.forEach((column, index) => {
      if (showFill && fillAt === index) items.push(renderColumn(null))
      items.push(renderColumn(column))
    })
    if (showFill && fillAt < 0) items.push(renderColumn(null))
    return items
  }

  return (
    <div ref={boxRef} className={`table-container${scroll ? '' : ' table-container--static'}`}>
      <table className={tableClass} style={fit ? undefined : { minWidth: tableMinWidth(columns, Boolean(selection), nameWidth), '--table-name-col': nameWidth }}>
        {caption && <caption className="visually-hidden">{caption}</caption>}
        <thead>
          <tr>
            {selection && (
              <th scope="col" className="table-select-cell">
                <SelectCheckbox
                  checked={selection.allSelected}
                  indeterminate={selection.indeterminate}
                  disabled={rows.length === 0}
                  label="Select all"
                  onChange={selection.onToggleAll}
                />
              </th>
            )}
            {slots((column) => column ? (
                <th key={column.key} scope="col" className={cellClass(column)} style={cellStyle(column)} aria-sort={column.sortable && sort ? (sort.key === column.key ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none') : undefined}>
                  {column.srOnlyHeader ? <span className="visually-hidden">{column.header}</span> : column.sortable && onSort ? (
                    <button type="button" className={`table-sort${sort?.key === column.key ? ' is-active' : ''}`} aria-label={sortLabel(column, sort?.key === column.key ? sort : null)} onClick={() => onSort(column.key)}>
                      {column.header}
                      <i className={`bi ${sort?.key === column.key ? (sort.direction === 'asc' ? 'bi-sort-up' : 'bi-sort-down') : 'bi-arrow-down-up'}`} aria-hidden="true" />
                    </button>
                  ) : (column.headerNode ?? column.header)}
                </th>
              ) : <th key="__fill" className="table-col--fill" aria-hidden="true" />)}
          </tr>
        </thead>
        <tbody>
          {rows.length === 0 ? (
            <tr>
              <td colSpan={columnCount} className="table-empty">
                <div className="table-empty__inner">
                  <EmptyState icon={emptyIcon} title={emptyText} text={emptyHint} action={emptyAction} titleAs="p" variant="table" />
                </div>
              </td>
            </tr>
          ) : (
            rows.map((row) => {
              const after = renderAfterRow?.(row)
              return (
              <Fragment key={rowKey(row)}>
              <tr
                className={[selection?.isSelected(row) ? 'is-selected' : '', onRowClick && 'table-row--clickable', rowClassName?.(row)].filter(Boolean).join(' ') || undefined}
                tabIndex={onRowClick ? 0 : undefined}
                onClick={onRowClick ? (event) => { if (!event.target.closest('a, button, input, select, textarea, label')) onRowClick(row) } : undefined}
                onKeyDown={onRowClick ? (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); onRowClick(row) } } : undefined}
              >
                {selection && (
                  <td className="table-select-cell" data-label="Select">
                    <SelectCheckbox
                      checked={selection.isSelected(row)}
                      label={selection.label(row)}
                      disabled={Boolean(selection.isDisabled?.(row))}
                      onChange={() => selection.onToggle(row)}
                    />
                  </td>
                )}
                {slots((column) => column ? (
                  <td key={column.key} className={cellClass(column)} style={cellStyle(column)} data-label={column.header}>
                    {column.sticky === 'start'
                      ? <span className="table-pinned" title={pinnedTitle(column, row)}>{cellContent(column, row)}</span>
                      : cellContent(column, row)}
                  </td>
                ) : <td key="__fill" className="table-col--fill" aria-hidden="true" />)}
              </tr>
              {after && (
                <tr className="table-subrow">
                  <td colSpan={columnCount}>{after}</td>
                </tr>
              )}
              </Fragment>
              )
            })
          )}
        </tbody>
      </table>
    </div>
  )
}
