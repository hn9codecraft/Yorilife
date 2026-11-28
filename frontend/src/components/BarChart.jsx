import { chartScale } from '../utils/chart.js'

/**
 * Simple responsive bar chart drawn with CSS (no chart library).
 *   items        [{ key, label, short, tiny?, value }]  value is a number or numeric string;
 *                short is the axis label, tiny (default: first letter) is used on narrow cards
 *   formatValue  full value text (tooltips and the screen-reader table)
 *   formatAxis   short axis text (e.g. 1.2K)
 *   caption      accessible name; the figures are also given as a hidden table
 *   onSelect     optional (item) => void; bars become buttons (e.g. pick that month)
 *   activeKey    highlights one bar
 * Styles: theme.css "Bar chart". Colours come from the theme tokens, so dark mode follows.
 */
export default function BarChart({ items = [], formatValue = String, formatAxis = String, caption, onSelect = null, activeKey = null }) {
  const values = items.map((item) => Number(item.value) || 0)
  const { max, ticks } = chartScale(values)

  return (
    <figure className="bar-chart">
      <div className="bar-chart__plot" aria-hidden="true">
        <div className="bar-chart__axis">
          {[...ticks].reverse().map((tick) => <span key={tick} className="bar-chart__tick">{formatAxis(tick)}</span>)}
        </div>
        <div className="bar-chart__area">
          <div className="bar-chart__grid">
            {ticks.map((tick) => <span key={tick} className="bar-chart__line" />)}
          </div>
          <div className="bar-chart__bars">
            {items.map((item, index) => {
              const value = values[index]
              const height = max > 0 ? Math.max(0, Math.min(100, (value / max) * 100)) : 0
              const title = `${item.label}: ${formatValue(item.value)}`
              const barClass = `bar-chart__bar${value > 0 ? '' : ' is-zero'}${activeKey === item.key ? ' is-active' : ''}`
              const bar = <span className={barClass} style={{ '--bar-height': `${height}%` }} />
              return (
                <div key={item.key} className="bar-chart__column" title={title}>
                  {onSelect
                    ? <button type="button" className="bar-chart__hit" tabIndex={-1} onClick={() => onSelect(item)}>{bar}</button>
                    : bar}
                  <span className="bar-chart__label">
                    <span className="bar-chart__label-full">{item.short ?? item.label}</span>
                    <span className="bar-chart__label-tiny">{item.tiny ?? String(item.short ?? item.label).charAt(0)}</span>
                  </span>
                </div>
              )
            })}
          </div>
        </div>
      </div>
      <figcaption className="visually-hidden">{caption}</figcaption>
      <table className="visually-hidden">
        <caption>{caption}</caption>
        <tbody>
          {items.map((item) => (
            <tr key={item.key}><th scope="row">{item.label}</th><td>{formatValue(item.value)}</td></tr>
          ))}
        </tbody>
      </table>
    </figure>
  )
}
