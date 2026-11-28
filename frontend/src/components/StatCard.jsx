import { Link } from 'react-router'

/**
 * One metric on a dashboard row. Label, a large value, an optional unit and
 * an optional muted line. Shared by any page that shows a few figures together.
 *
 *   <StatCardGroup label="Grand total">
 *     <StatCard label="OP" value="0.00" hint="3 products" />
 *     <StatCard label="Bonus" value="₹ 0.00" hint="3 products" accent />
 *   </StatCardGroup>
 *
 * Optional:
 *   to     the whole card links to the page the figure comes from (drill-down)
 *   trend  { direction: 'up' | 'down' | 'flat' | 'new' | 'none', text } shown as a
 *          small coloured chip before the hint, e.g. "+12% vs Oct 2026"
 *   tone   light tint from the design-system colours:
 *          'primary' | 'info' | 'success' | 'warning' | 'danger' | 'accent'
 *          (warning / danger also mark an alert count above zero)
 */
export function StatCard({ label, value, unit = null, hint = null, accent = false, fitChars = null, to = null, trend = null, tone = null }) {
  const className = [
    'stat-card',
    accent && 'stat-card--accent',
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
      {(trend || hint) ? (
        <p className="stat-card__hint">
          {trend ? <span className={`stat-card__trend stat-card__trend--${trend.direction}`}>{trend.text}</span> : null}
          {hint ? <span className="stat-card__hint-text">{hint}</span> : null}
        </p>
      ) : null}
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

export function StatCardGroup({ label, children }) {
  return (
    <div className="stat-card-group" role="list" aria-label={label}>
      {children}
    </div>
  )
}
