/**
 * Where to put a floating menu (dropdown list, popover) next to its trigger so
 * it stays inside the viewport. Pure: the caller passes measured numbers, so
 * the menu can be rendered `position: fixed` in a portal and never be clipped
 * by a scrolling parent such as a modal body.
 *
 *   trigger        { top, bottom, left, width } from getBoundingClientRect()
 *   viewport       { width, height } (window.innerWidth / innerHeight)
 *   contentHeight  the menu's natural height (scrollHeight)
 *   maxHeight      the tallest the menu may ever be (design limit)
 *   gap            space between trigger and menu
 *   margin         space kept free at the viewport edges
 *
 * Opens below unless the menu does not fit there and there is more room above.
 * Returns fixed-position styles: { placement, top | bottom, left, width, maxHeight }.
 */
export function placeFloating({ trigger, viewport, contentHeight, maxHeight, gap = 4, margin = 8 }) {
  const spaceBelow = Math.max(0, viewport.height - trigger.bottom - gap - margin)
  const spaceAbove = Math.max(0, trigger.top - gap - margin)
  const wanted = Math.min(contentHeight, maxHeight)
  const below = spaceBelow >= wanted || spaceBelow >= spaceAbove

  const width = trigger.width
  const maxLeft = viewport.width - width - margin
  const left = maxLeft < margin ? Math.max(0, trigger.left) : Math.min(Math.max(margin, trigger.left), maxLeft)

  if (below) {
    return { placement: 'bottom', top: trigger.bottom + gap, left, width, maxHeight: Math.min(maxHeight, spaceBelow) }
  }
  return { placement: 'top', bottom: viewport.height - trigger.top + gap, left, width, maxHeight: Math.min(maxHeight, spaceAbove) }
}

/**
 * Element a floating menu should be portalled into: the open Bootstrap modal
 * that holds the trigger (so the modal's focus trap and aria-modal still treat
 * the menu as inside the dialog), otherwise document.body. `.modal` itself has
 * no transform, so `position: fixed` inside it is relative to the viewport.
 */
export function floatingContainer(trigger) {
  return trigger?.closest?.('.modal') ?? (typeof document === 'undefined' ? null : document.body)
}
