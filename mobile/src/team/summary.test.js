import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { memberCounts, memberStatus, teamProductView } from './summary.js'

describe('team list: Pending / Submitted only', () => {
  it('reads counts { pending, submitted } from GET /team', () => {
    assert.deepEqual(memberCounts({ counts: { pending: 2, submitted: 5 } }), { pending: 2, submitted: 5 })
    assert.deepEqual(memberCounts({}), { pending: 0, submitted: 0 })
  })

  it('folds older count keys into the two numbers', () => {
    assert.deepEqual(
      memberCounts({ counts: { missing: 1, draft: 2, submitted: 3, approved: 4, rejected: 1 } }),
      { pending: 3, submitted: 8 },
    )
  })

  it('uses the member status from the API, else Pending while anything is pending', () => {
    assert.equal(memberStatus({ status: 'submitted' }), 'submitted')
    assert.equal(memberStatus({ status: 'pending' }), 'pending')
    assert.equal(memberStatus({ status: 'approved' }), 'submitted')
    assert.equal(memberStatus({ counts: { pending: 0, submitted: 4 } }), 'submitted')
    assert.equal(memberStatus({ counts: { pending: 1, submitted: 4 } }), 'pending')
    assert.equal(memberStatus({}), 'pending')
  })
})

describe('team member page: read-only product', () => {
  it('shows submitted values from the product status', () => {
    assert.deepEqual(
      teamProductView({ status: 'submitted', entry: { secQty: '12.00', closingStock: '3.00' } }),
      { status: 'submitted', secQty: '12.00', closingStock: '3.00' },
    )
    // Values live on product.entry only; top-level secQty/closingStock are ignored.
    assert.deepEqual(
      teamProductView({ status: 'submitted', secQty: 7, closingStock: 1 }),
      { status: 'submitted', secQty: null, closingStock: null },
    )
    assert.deepEqual(
      teamProductView({ status: 'submitted', entry: null }),
      { status: 'submitted', secQty: null, closingStock: null },
    )
  })

  it('shows Pending with no values for nothing filled or a draft', () => {
    assert.deepEqual(teamProductView({ status: 'pending', entry: null }), { status: 'pending', secQty: null, closingStock: null })
    assert.deepEqual(teamProductView({ entry: { status: 'draft', secQty: 5, closingStock: 2 } }), { status: 'pending', secQty: null, closingStock: null })
    assert.deepEqual(teamProductView({}), { status: 'pending', secQty: null, closingStock: null })
  })

  it('treats a legacy approved or rejected entry as Submitted', () => {
    assert.equal(teamProductView({ entry: { status: 'approved', secQty: 1, closingStock: 2 } }).status, 'submitted')
    assert.equal(teamProductView({ entry: { status: 'rejected', secQty: 1, closingStock: 2 } }).status, 'submitted')
  })
})
