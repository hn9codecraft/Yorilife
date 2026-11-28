// Chart helpers shared by components/BarChart.jsx and any future chart.

function toNumber(value) {
  const number = Number(value)
  return Number.isFinite(number) ? number : 0
}

/** "Nice" upper bound and evenly spaced ticks for a chart axis (max is always at least 1). */
export function chartScale(values = [], tickCount = 4) {
  const max = Math.max(0, ...values.map(toNumber))
  if (max <= 0) return { max: 1, ticks: Array.from({ length: tickCount + 1 }, (_, index) => index / tickCount) }
  const rough = max / tickCount
  const magnitude = 10 ** Math.floor(Math.log10(rough))
  const step = [1, 2, 2.5, 5, 10].map((factor) => factor * magnitude).find((candidate) => candidate >= rough)
  return { max: step * tickCount, ticks: Array.from({ length: tickCount + 1 }, (_, index) => step * index) }
}

const compactFormat = new Intl.NumberFormat('en-IN', { notation: 'compact', maximumFractionDigits: 1 })

/** Short axis label such as "1.2K" or "3.4L" (Indian compact notation); blank shows "0". */
export function formatCompact(value) {
  return compactFormat.format(toNumber(value))
}
