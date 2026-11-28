// "old → new" display for audit/history rows. Empty values show as "—".
// compact: one line, tighter gap — table cells that must stay on a single row.
// stacked: old above (muted, strike), new below (bold, success) — rate tables.
export default function ChangeValue({ from, to, format = (value) => value, compact = false, stacked = false }) {
  const show = (value) => (value === null || value === undefined || value === '' ? '—' : format(value))
  const className = ['change-value', compact && 'change-value--compact', stacked && 'change-value--stacked'].filter(Boolean).join(' ')
  return (
    <span className={className}>
      <span className="change-value__old">{show(from)}</span>
      {!stacked && <i className="bi bi-arrow-right change-value__arrow" aria-hidden="true" />}
      <span className="visually-hidden"> changed to </span>
      <span className="change-value__new">{show(to)}</span>
    </span>
  )
}
