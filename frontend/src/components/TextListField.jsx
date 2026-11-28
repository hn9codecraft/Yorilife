// A list of text inputs the user can grow and shrink, e.g. the column names
// of a category table. Each row has a remove button; "Add" appends a row.
//
//   import { textListRows } from './textListRows.js'
//   const [rows, setRows] = useState(() => textListRows(['Brand Name']))
//   <TextListField id="columns" label="Columns" rows={rows} onChange={setRows}
//     addLabel="Add column" itemLabel={(index) => `Column ${index + 1}`} min={1} max={20} />
//
// rows: [{ key, value, ...anything else }]. Extra keys (for example the id of
// a stored column) are kept as they are, so a caller can tell new rows from
// existing ones. Use textListRows / newTextListRow (textListRows.js) to build rows.
//
// invalidRows: row indexes to mark red (with `error`); without it, empty rows
// are marked when there is an error.
// fixedRows: [{ key, value, note }] locked rows shown after the editable ones
// (greyed, with a lock), e.g. a column the system always adds.

import { newTextListRow } from './textListRows.js'

export default function TextListField({
  id,
  label,
  required = false,
  error,
  help,
  rows,
  onChange,
  addLabel = 'Add',
  itemLabel = (index) => `Item ${index + 1}`,
  placeholder,
  maxLength = 100,
  min = 0,
  max = Infinity,
  className = 'col-12',
  invalidRows,
  fixedRows = [],
}) {
  const update = (key, value) => onChange(rows.map((row) => (row.key === key ? { ...row, value } : row)))
  const remove = (key) => onChange(rows.filter((row) => row.key !== key))
  const add = () => {
    onChange([...rows, newTextListRow()])
    // Focus the new input once it is rendered.
    requestAnimationFrame(() => {
      const inputs = document.querySelectorAll(`[data-text-list="${id}"] input`)
      inputs[inputs.length - 1]?.focus()
    })
  }
  const describedBy = [help && `${id}-help`, error && `${id}-error`].filter(Boolean).join(' ') || undefined
  const atMax = rows.length >= max

  return (
    <div className={className}>
      <fieldset aria-describedby={describedBy} aria-invalid={error ? 'true' : undefined}>
        <legend className="form-label">
          {label}
          {required && <span className="required" aria-hidden="true">*</span>}
          {required && <span className="visually-hidden"> (required)</span>}
        </legend>
        <ol className="list-unstyled d-grid gap-2 mb-2" data-text-list={id}>
          {rows.map((row, index) => {
            const name = itemLabel(index)
            return (
              <li key={row.key} className="d-flex align-items-center gap-2">
                <span className="text-secondary small text-end flex-shrink-0" style={{ minWidth: '1.5rem' }} aria-hidden="true">{index + 1}.</span>
                <input
                  id={index === 0 ? id : undefined}
                  type="text"
                  className={`form-control${error && (invalidRows ? invalidRows.includes(index) : !row.value.trim()) ? ' is-invalid' : ''}`}
                  aria-invalid={error && invalidRows?.includes(index) ? 'true' : undefined}
                  value={row.value}
                  onChange={(event) => update(row.key, event.target.value)}
                  aria-label={name}
                  maxLength={maxLength}
                  placeholder={placeholder}
                  autoComplete="off"
                />
                <button
                  type="button"
                  className="btn btn-outline-danger btn-icon flex-shrink-0"
                  aria-label={`Remove ${name}`}
                  title={rows.length <= min ? `At least ${min} needed` : 'Remove'}
                  disabled={rows.length <= min}
                  onClick={() => remove(row.key)}
                >
                  <i className="bi bi-trash" aria-hidden="true" />
                </button>
              </li>
            )
          })}
          {fixedRows.map((row) => (
            <li key={row.key ?? row.value} className="d-flex align-items-center gap-2" title={row.note}>
              <span className="text-secondary small text-end flex-shrink-0" style={{ minWidth: '1.5rem' }} aria-hidden="true">
                <i className="bi bi-lock-fill" />
              </span>
              <div className="input-group">
                <input type="text" className="form-control" value={row.value} readOnly disabled aria-label={`${row.value} (fixed${row.note ? `: ${row.note}` : ''})`} />
                {row.note && <span className="input-group-text small text-secondary">{row.note}</span>}
              </div>
              <span className="btn btn-outline-secondary btn-icon flex-shrink-0 disabled" aria-hidden="true">
                <i className="bi bi-lock" />
              </span>
            </li>
          ))}
        </ol>
        <button type="button" className="btn btn-outline-secondary btn-sm" onClick={add} disabled={atMax} title={atMax ? `At most ${max}` : undefined}>
          <i className="bi bi-plus-lg" aria-hidden="true" /> {addLabel}
        </button>
      </fieldset>
      {help && <div id={`${id}-help`} className="form-text">{help}</div>}
      {error && <div id={`${id}-error`} className="invalid-feedback d-block">{error}</div>}
    </div>
  )
}
