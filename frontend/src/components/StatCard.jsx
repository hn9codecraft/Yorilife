import { Link } from 'react-router'

/**
 * One metric on a dashboard row. Label, a large value, an optional unit and
 * an optional muted line. Shared by any page that shows a few figures together.
 *
 *   <StatCardGroup label="Grand total">
 *     <StatCard label="OP" value="0.00" hint="3 products" />
 *     <StatCard label="Bonus" value="₹ 0.00" hint="3 products" tone="warning" />
 *   </StatCardGroup>
 *
 * Optional:
 *   to     the whole card links to the page the figure comes from (drill-down)
 *   tone   colours the card (gradient wash, 4px bar, border, label, hover lift):
 *          'primary' | 'info' | 'success' | 'warning' | 'danger' | 'accent' | 'violet' | 'cyan'
 *          (warning / danger also mark an alert count above zero)
 */
export function StatCard({ label, value, unit = null, hint = null, fitChars = null, to = null, tone = null }) {
  const className = [
    'stat-card',
    to && 'stat-card--link',
    tone && `stat-card--tone-${tone}`,
  ].filter(Boolean).join(' ')
  const body = (
    <>
      <p className="stat-card__label">{label}</p>
      <p className="stat-card__value">
        <span className="stat-card__number" style={{ '--stat-chars': fitChars ?? Math.max(String(value ?? '').length, 6) }}>{value}</span>
        {unit ? <span className="stat-card__unit">{unit}</span> : null}
      </p>
      {hint ? <p className="stat-card__hint">{hint}</p> : null}
    </>
  )

  if (to) {
    return (
      <Link to={to} className={className} role="listitem">
        {body}
      </Link>
    )
  }
  return (
    <article className={className} role="listitem">
      {body}
    </article>
  )
}

/**
 * A sign between two cards of a group, for figures that add up ("−", "=").
 * Decorative: the cards carry the values. Wraps onto its own row on narrow screens.
 *
 *   <StatCard label="Total" ... /><StatCardOperator symbol="−" /><StatCard label="Extra" ... />
 */
export function StatCardOperator({ symbol }) {
  return (
    <span className="stat-card-operator" aria-hidden="true">
      {symbol}
    </span>
  )
}

export function StatCardGroup({ label, children }) {
  return (
    <div className="stat-card-group" role="list" aria-label={label}>
      {children}
    </div>
  )
}
