function one(value) {
  const raw = Array.isArray(value) ? value[0] : value
  const text = String(raw ?? '').trim()
  return text
}

export function entryFocusFromParams(params = {}) {
  return {
    productId: one(params.productId),
    stockistId: one(params.stockistId),
    entryId: one(params.entryId),
  }
}

/** `path` plus ?productId=&stockistId=&entryId= for whichever of the three ids the payload has. */
export function focusQuery(path, payload = {}) {
  const params = []
  for (const key of ['productId', 'stockistId', 'entryId']) {
    const value = payload?.[key]
    if (value === undefined || value === null || String(value).trim() === '') continue
    params.push(`${key}=${encodeURIComponent(String(value))}`)
  }
  return params.length ? `${path}?${params.join('&')}` : path
}

export function entryFocusQuery(payload = {}) {
  return focusQuery('/(tabs)/entry', payload)
}

/** The read-only team member page for one employee, focused on the payload's stockist/product. */
export function teamFocusQuery(employeeId, payload = {}) {
  return focusQuery(`/(tabs)/team/${encodeURIComponent(String(employeeId))}`, payload)
}

export function productMatchesFocus(product, stockistId, focus) {
  if (!focus) return false
  const entryId = String(product?.entry?.id ?? '')
  if (focus.entryId && entryId && entryId === String(focus.entryId)) return true
  if (focus.productId && String(product?.id ?? '') === String(focus.productId)) {
    if (!focus.stockistId || String(stockistId) === String(focus.stockistId)) return true
  }
  return false
}
