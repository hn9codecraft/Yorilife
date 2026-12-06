/**
 * Copy key for the open month. There are no submit, approve or lock windows in the app:
 * figures can be entered, submitted and corrected at any time. If the backend still marks
 * the month locked, that is respected.
 * Pass the products on the Entry page; leave them out on Home.
 */
export function monthStatusKey(month, products = null) {
  if (month?.locked) return 'home.locked'
  if (!Array.isArray(products)) return 'home.canSubmit'
  const editable = products.some((product) => product?.canEdit)
  return editable ? 'home.canSubmit' : 'entry.readOnlyHint'
}
