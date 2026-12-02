/**
 * Copy key for the open month.
 * Days 1–5 can submit. After the 15th the month is locked.
 * Between those, new figures are closed but a rejected product can still be edited.
 */
export function monthStatusKey(month, products = []) {
  if (month?.locked) return 'home.locked'
  if (month?.canSubmit) return 'home.canSubmit'
  const editable = products.some((product) => product?.canEdit || product?.entry?.canEdit)
  return editable ? 'home.between' : 'entry.readOnlyHint'
}
