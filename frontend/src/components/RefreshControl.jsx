/**
 * "Last updated" time plus a Refresh button, for pages that show live figures
 * (pair with hooks/useLiveData.js).
 *
 *   <RefreshControl lastUpdated={lastUpdated} refreshing={refreshing} onRefresh={refresh} />
 */
const timeFormat = new Intl.DateTimeFormat('en-IN', { hour: 'numeric', minute: '2-digit', second: '2-digit' })

export default function RefreshControl({ lastUpdated, refreshing = false, onRefresh, label = 'Refresh' }) {
  return (
    <div className="refresh-control">
      <span className="refresh-control__time" aria-live="polite">
        {refreshing ? 'Updating…' : lastUpdated ? `Last updated ${timeFormat.format(lastUpdated)}` : 'Not loaded yet'}
      </span>
      <button type="button" className="btn btn-outline-secondary" onClick={onRefresh} disabled={refreshing}>
        {refreshing
          ? <span className="spinner-border spinner-border-sm" aria-hidden="true" />
          : <i className="bi bi-arrow-clockwise" aria-hidden="true" />}
        {label}
      </button>
    </div>
  )
}
