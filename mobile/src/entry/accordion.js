import { productMatchesFocus } from './focus.js'

/**
 * Which stockist a notification (or other focus) should open.
 * A named product or entry wins; otherwise a stockistId alone is enough.
 */
export function focusedStockistId(stockists, focus) {
  if (!focus) return null
  const list = Array.isArray(stockists) ? stockists : []
  const hasProduct = Boolean(focus.productId || focus.entryId)
  for (const stockist of list) {
    if (hasProduct) {
      const hit = (stockist?.products ?? []).some((product) => productMatchesFocus(product, stockist.id, focus))
      if (hit) return stockist.id
    } else if (focus.stockistId && String(stockist?.id) === String(focus.stockistId)) {
      return stockist.id
    }
  }
  return null
}

/** The stockist that should start open: the focused one, otherwise the first. */
export function initialOpenStockistId(stockists, focus) {
  const focused = focusedStockistId(stockists, focus)
  if (focused != null) return focused
  return Array.isArray(stockists) && stockists[0] ? stockists[0].id : null
}

/**
 * One open at a time. Tapping the open stockist closes it; tapping another opens that one
 * and closes the rest. `openId` is the id of the open stockist, or null when all are closed.
 */
export function nextOpenStockistId(openId, tappedId) {
  if (tappedId === undefined || tappedId === null || String(tappedId).trim() === '') return openId ?? null
  if (openId === undefined || openId === null || String(openId).trim() === '') return tappedId
  return String(openId) === String(tappedId) ? null : tappedId
}

/**
 * What to open automatically when stockists load or refresh. It returns the id to open,
 * or undefined to leave the user's choice alone (including "all closed").
 * - A new notification focus (focusKey not handled yet) opens its stockist once.
 * - Otherwise the first stockist opens once, on the first load only.
 * `memo` is a mutable { autoOpened, focusKey } kept in a ref by the screen.
 */
export function autoOpenStockistId(memo, stockists, focus, focusKey) {
  const list = Array.isArray(stockists) ? stockists : []
  if (list.length === 0) return undefined
  if (focusKey && memo.focusKey !== focusKey) {
    const focused = focusedStockistId(list, focus)
    if (focused != null) {
      memo.focusKey = focusKey
      memo.autoOpened = true
      return focused
    }
  }
  if (!memo.autoOpened) {
    memo.autoOpened = true
    return list[0].id
  }
  return undefined
}
