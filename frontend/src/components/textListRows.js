// Rows for TextListField: { key, value, ...extra }. Keys are unique per page load.

let nextKey = 0

/** A new row with a unique key; `extra` is kept on the row (e.g. { id }). */
export function newTextListRow(value = '', extra = {}) {
  nextKey += 1
  return { ...extra, key: `row-${nextKey}`, value }
}

/** Rows from strings, or from objects with a `value` (other keys kept). */
export function textListRows(values = []) {
  return values.map((entry) => (typeof entry === 'object' && entry !== null
    ? newTextListRow(entry.value ?? '', entry)
    : newTextListRow(entry ?? '')))
}
