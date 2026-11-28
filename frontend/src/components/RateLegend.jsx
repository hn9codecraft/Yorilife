/**
 * Rate periods in force (Rate History), shown as compact chips on Bonus Calc
 * and the Dashboard. Pass `entryLocked` for the locked-month note and `entryOpen`
 * (text per ended month that still accepts entries) for the open-month hint.
 */
import { ChipList } from './TableCells.jsx'
import { rateChangeSummary } from '../data/productRates.js'

export default function RateLegend({ periods = [], changes = [], entryLocked = false, entryOpen = [], compact = false, label = 'Rates used' }) {
  if (periods.length === 0 && changes.length === 0 && !entryLocked && entryOpen.length === 0) return null
  const periodItems = periods.map((period) => period.label ?? String(period))
  const changeItems = changes.map((change) => `${change.label}: ${rateChangeSummary(change)}`)
  return (
    <div className={`rate-legend${compact ? ' rate-legend--compact' : ''}`} aria-label="Product rates used">
      {periodItems.length > 0 && (
        <>
          <span className="rate-legend__label">{label}</span>
          <ChipList items={periodItems} max={periodItems.length} label="Rate periods" />
        </>
      )}
      {changeItems.length > 0 && (
        <div className="rate-legend__changes">
          <ChipList items={changeItems} max={changeItems.length} label="Rate changes" />
        </div>
      )}
      {entryLocked && (
        <span className="rate-legend__item rate-legend__item--muted">
          <i className="bi bi-lock-fill bonus-month-head__lock" aria-hidden="true" />
          Locked months: entries closed
        </span>
      )}
      {entryOpen.map((note) => (
        <span key={note} className="rate-legend__item rate-legend__item--muted">
          <i className="bi bi-unlock-fill bonus-month-head__open" aria-hidden="true" />
          {note}
        </span>
      ))}
    </div>
  )
}
