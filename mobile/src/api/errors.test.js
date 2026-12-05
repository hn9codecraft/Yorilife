import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { errorKey, isAuthFailure, submitBlockReason } from './errors.js'

describe('mobile entry guards', () => {
  it('maps the submit and session errors the app translates', () => {
    assert.equal(errorKey({ code: 'already_submitted' }), 'entry.alreadySubmitted')
    assert.equal(errorKey({ code: 'resubmit_closed' }), 'entry.resubmitClosed')
    assert.equal(errorKey({ code: 'timeout' }), 'common.timeout')
    assert.equal(errorKey({ status: 401, code: 'http_error' }), 'session.expired')
    assert.equal(errorKey({ code: 'validation_failed', status: 422 }), null)
    assert.equal(errorKey({ code: 'approve_window_closed', status: 409 }), 'team.reasonWindow')
    assert.equal(errorKey({ code: 'not_approver', status: 403 }), 'team.reasonNotApprover')
    assert.equal(errorKey({ code: 'not_submittable', status: 409 }), 'team.notSubmittable')
  })

  it('treats an expired or revoked device token as a sign-in failure', () => {
    assert.equal(isAuthFailure({ status: 401, code: 'invalid_token' }), true)
    assert.equal(isAuthFailure({ status: 409, code: 'already_submitted' }), false)
  })

  it('refuses submit until both quantities are entered', () => {
    assert.equal(submitBlockReason('', '1'), 'both_required')
    assert.equal(submitBlockReason('  ', '1'), 'both_required')
    assert.equal(submitBlockReason('2', ''), 'both_required')
    assert.equal(submitBlockReason('0', '0'), null)
  })
})