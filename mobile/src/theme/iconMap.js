/** Concept → Bootstrap Icons glyph. Matches the Yorilife ERP (bootstrap-icons 1.13.2).
 *  Screens look up a key here; they do not pick glyphs themselves.
 */
export const ERP_ICONS = {
  home: 'house-door',
  entry: 'clipboard-check',
  team: 'people',
  announcement: 'megaphone',
  profile: 'person',
  notifications: 'bell',
  language: 'translate',
  login: 'box-arrow-in-right',
  'forgot-password': 'key',
  'new-password': 'lock',
  teamMember: 'person',
  stockists: 'shop',
  employees: 'people',
  teamStockists: 'shop',
  myStockists: 'shop',
  secQty: 'box-seam',
  closingStock: 'archive',
  bonus: 'bar-chart-line',
  chevronRight: 'chevron-right',
  chevronLeft: 'chevron-left',
  photoEdit: 'pencil',
  takePhoto: 'camera',
  uploadPhoto: 'image',
  signOut: 'box-arrow-right',
  pending: 'clock',
  sent: 'check-circle',
  eye: 'eye',
  eyeOff: 'eye-slash',
  submit: 'send',
  expand: 'chevron-down',
  collapse: 'chevron-up',
}

/** Sizes follow the ERP tokens: icon-size-md (16–18px), toolbar 1.25rem (20px). */
export const iconSize = {
  sm: 16,
  md: 18,
  toolbar: 20,
  tab: 20,
  lg: 22,
}

export function glyphFor(name) {
  if (!name) return ERP_ICONS.home
  return ERP_ICONS[name] || name
}
