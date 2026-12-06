import { badgeStatus } from '../entry/status.js'

/** Status badges use a medium (500) weight, not semibold or bold. */
export const BADGE_WEIGHT = 'medium'

/** Quiet Pending / Submitted colours from the theme. Pending is never a warning or danger tone. */
export function statusTone(colors, status) {
  const key = badgeStatus(status)
  const tone = {
    pending: { bg: colors.badgePendingBg, fg: colors.badgePendingFg, border: colors.badgePendingBorder },
    submitted: { bg: colors.badgeSubmittedBg, fg: colors.badgeSubmittedFg, border: colors.badgeSubmittedBorder },
  }[key]
  return { key, tone }
}
