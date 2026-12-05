import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { DISABLED_REASON_KEYS, approvableEntryIds, approvalView, rejectReasonValid } from './approval.js'
import en from '../i18n/en.js'

const submitted = (extra) => ({ entry: { id: 7, status: 'submitted' }, canApprove: false, canReject: false, ...extra })

describe('team approval', () => {
  it('shows the buttons only for a submitted product the API allows', () => {
    assert.deepEqual(approvalView(submitted({ canApprove: true, canReject: true })), { mode: 'actions', reasonKey: null })
    assert.deepEqual(approvalView({ entry: { id: 7, status: 'approved' }, canApprove: false }), { mode: null, reasonKey: null })
    assert.deepEqual(approvalView({ entry: null, canApprove: false, disabledCode: 'not_submitted' }), { mode: null, reasonKey: null })
  })

  it('explains why a submitted product cannot be approved', () => {
    assert.equal(approvalView(submitted({ disabledCode: 'approve_window_closed' })).reasonKey, 'team.reasonWindow')
    assert.equal(approvalView(submitted({ disabledCode: 'escalated' })).reasonKey, 'team.reasonEscalated')
    assert.equal(approvalView(submitted({ disabledCode: 'not_approver' })).mode, 'reason')
    assert.equal(approvalView(submitted({ disabledCode: 'unknown' })).mode, null)
    for (const key of Object.values(DISABLED_REASON_KEYS)) {
      assert.ok(en.team[key.split('.')[1]], key)
    }
  })

  it('collects every approvable entry for Approve All', () => {
    const stockists = [
      { products: [submitted({ canApprove: true }), { entry: { id: 8, status: 'approved' }, canApprove: false }] },
      { products: [{ entry: { id: 9, status: 'submitted' }, canApprove: true }, submitted({ entry: { id: 10, status: 'submitted' } })] },
    ]
    assert.deepEqual(approvableEntryIds(stockists), [7, 9])
    assert.deepEqual(approvableEntryIds(undefined), [])
  })

  it('needs a reject reason', () => {
    assert.equal(rejectReasonValid('  '), false)
    assert.equal(rejectReasonValid('Recount the stock'), true)
    assert.equal(rejectReasonValid('x'.repeat(1001)), false)
  })
})
