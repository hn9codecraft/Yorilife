import { badgeStatus } from '../entry/status.js'

const count = (value) => {
  const number = Number(value)
  return Number.isFinite(number) && number > 0 ? number : 0
}

/**
 * Pending / Submitted counts for one member of GET /team.
 * The API sends counts { pending, submitted }; older keys (missing, draft,
 * approved, rejected) are folded in so an older server still shows two numbers.
 */
export function memberCounts(member) {
  const c = member?.counts && typeof member.counts === 'object' ? member.counts : {}
  return {
    pending: count(c.pending) + count(c.missing) + count(c.draft),
    submitted: count(c.submitted) + count(c.approved) + count(c.rejected),
  }
}

/** The member's single badge: the API's status, or Pending while anything is still pending. */
export function memberStatus(member) {
  if (member?.status) return badgeStatus(member.status)
  const counts = memberCounts(member)
  return counts.pending === 0 && counts.submitted > 0 ? 'submitted' : 'pending'
}

/**
 * One product on the read-only team member page (GET /team/{id}).
 * Status comes from the product (or its entry). Values are read from product.entry only, and are
 * shown only once submitted: while pending the API sends null (entry is null if nothing was saved),
 * and a draft stays the employee's own.
 */
export function teamProductView(product) {
  const status = badgeStatus(product?.status ?? product?.entry?.status)
  if (status !== 'submitted') return { status, secQty: null, closingStock: null }
  const entry = product?.entry || {}
  return {
    status,
    secQty: entry.secQty ?? null,
    closingStock: entry.closingStock ?? null,
  }
}
