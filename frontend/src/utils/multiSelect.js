/**
 * Selection helpers for MultiSelect (components/MultiSelect.jsx).
 * Values are compared as strings so numeric ids and string ids match.
 */

export const ALL_VALUE = 'all'

function asStrings(values) {
  return (values ?? []).map((value) => String(value))
}

/** True when every option is selected (and there is at least one option). */
export function isAllSelected(values, optionValues) {
  const options = asStrings(optionValues)
  if (options.length === 0) return false
  const selected = new Set(asStrings(values))
  return options.every((value) => selected.has(value))
}

/**
 * Next selected values after a click or keypress.
 *   - All selects every option; clicking All when already all leaves them selected
 *   - An option is toggled
 *   - If allOption is set, unchecking the last option snaps back to All
 *     so a filter is never empty
 */
export function nextMultiSelectValues(currentValues, toggledValue, optionValues, { allValue = ALL_VALUE, allOption = false } = {}) {
  const options = asStrings(optionValues)
  const current = asStrings(currentValues)
  const toggled = String(toggledValue)
  if (toggled === String(allValue)) {
    return options
  }
  // From All, the first click on a name keeps only that option, so a filter
  // "select this one" works without unchecking everyone else.
  if (allOption && current.length === options.length) {
    return [toggled]
  }
  const has = current.includes(toggled)
  const next = has ? current.filter((value) => value !== toggled) : current.concat(toggled)
  if (allOption && next.length === 0) return options
  return next
}

/**
 * Text shown in the closed control.
 *   allLabel     used when every option is selected (and allOption is on)
 *   countLabel   (n) => string, used when 2+ options are selected
 *   placeholder  used when nothing is selected
 */
export function multiSelectLabel(values, options, { allOption, allLabel, countLabel, placeholder = 'Select…' } = {}) {
  const optionValues = (options ?? []).map((option) => option.value)
  const selected = asStrings(values)
  if (allOption && isAllSelected(selected, optionValues)) return allLabel ?? 'All'
  if (selected.length === 0) return ''
  if (selected.length === 1) {
    const match = (options ?? []).find((option) => String(option.value) === selected[0])
    return match?.label ?? '1 selected'
  }
  if (typeof countLabel === 'function') return countLabel(selected.length)
  return `${selected.length} selected`
}

export function optionValuesOf(options) {
  return (options ?? []).map((option) => option.value)
}
