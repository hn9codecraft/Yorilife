/** Wait for the stockist box to open and lay out before scrolling. */
export const SCROLL_DELAY_MS = 250

/**
 * Bring one product row into view inside a ScrollView.
 * Web: the DOM scrollIntoView. Phone: measure the row against the ScrollView's content and scroll there.
 * Never throws; if the phone cannot measure, the row is still highlighted.
 */
export function scrollRowIntoView(scrollView, node, offset = 80) {
  if (!node) return false
  if (typeof node.scrollIntoView === 'function') {
    node.scrollIntoView({ block: 'center' })
    return true
  }
  const inner = scrollView?.getInnerViewRef?.() ?? scrollView?.getInnerViewNode?.()
  if (!inner || typeof node.measureLayout !== 'function' || typeof scrollView.scrollTo !== 'function') return false
  try {
    node.measureLayout(
      inner,
      (_x, y) => scrollView.scrollTo({ y: Math.max(0, y - offset), animated: true }),
      () => {},
    )
    return true
  } catch {
    return false
  }
}
