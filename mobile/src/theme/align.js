import { fontSize } from './tokens.js'

/**
 * Line heights that sit evenly with the icon sizes (16 / 18 / 20 / 22).
 * AppText uses these so an icon and a label share a common vertical rhythm.
 */
export const lineHeight = {
  xs: 16,
  sm: 18,
  base: 20,
  md: 20,
  lg: 22,
  xl: 24,
  '2xl': 28,
  '3xl': 32,
}

/** Gap, in dp, between an icon and its label (Home boxes, and similar rows). */
export const ICON_LABEL_GAP = 8

/** Type size shared by the packaging-unit line and the compact Pending/Submitted badge. */
export const PACKAGING_FONT_SIZE = fontSize.xs

/** Tight padding so the compact badge is no taller than the packaging-unit text. */
export const compactBadge = {
  paddingHorizontal: 6,
  paddingVertical: 1,
  gap: 4,
}

/**
 * Top offset that parks an icon on the first line of a multi-line label,
 * instead of floating in the middle of the block. The icon is optically
 * centred against that first line: (lineHeight - iconSize) / 2, not below 0.
 */
export function iconFirstLineOffset(iconSizePx, textLineHeight) {
  const icon = Number(iconSizePx) || 0
  const line = Number(textLineHeight) || 0
  if (!(icon > 0) || !(line > 0)) return 0
  return Math.max(0, (line - icon) / 2)
}
