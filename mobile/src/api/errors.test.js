import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { ERROR_KEYS, entryErrorText, errorKey, errorText, isAuthFailure, submitBlockReason } from './errors.js'

describe('mobile entry guards', () => {
  it('maps the submit and session errors the app translates', () => {
    assert.equal(errorKey({ code: 'already_submitted', status: 409 }), 'entry.alreadySubmitted')
    assert.equal(errorKey({ code: 'submit_closed' }), 'entry.submitClosed')
    assert.equal(errorKey({ code: 'month_locked' }), 'entry.monthLocked')
    assert.equal(errorKey({ code: 'timeout' }), 'common.timeout')
    assert.equal(errorKey({ status: 401, code: 'http_error' }), 'session.expired')
    assert.equal(errorKey({ code: 'validation_failed', status: 422 }), null)
    assert.equal(errorKey({ code: 'not_team', status: 403 }), 'bonus.notTeam')
  })

  it('has no approval-window or approver codes any more', () => {
    for (const code of ['already_approved', 'resubmit_closed', 'approve_window_closed', 'not_approver', 'not_submittable']) {
      assert.equal(ERROR_KEYS[code], undefined, code)
    }
    assert.equal(errorKey({ code: 'not_approver', status: 403 }), null)
  })

  it('writes banner text in the app language: translations first, the server message last', () => {
    const t = (key) => `<${key}>`
    assert.equal(errorText({ code: 'network', status: 0, message: 'Cannot reach the office server.' }, t), '<common.network>')
    assert.equal(errorText({ code: 'timeout', status: 0, message: 'took too long' }, t), '<common.timeout>')
    assert.equal(errorText({ code: 'invalid_token', status: 401, message: 'x' }, t), '<session.expired>')
    assert.equal(errorText({ code: 'http_error', status: 401, message: 'Request failed (401).' }, t), '<session.expired>')
    assert.equal(errorText({ code: 'http_error', status: 500, message: 'Request failed (500).' }, t), '<common.serverError>')
    assert.equal(errorText({ code: 'invalid_credentials', status: 422, message: 'Wrong password.' }, t), 'Wrong password.')
    assert.equal(errorText(null, t), '<common.network>')
    assert.equal(errorText(undefined, t), '<common.network>')
  })

  it('on sign-in screens a 401 is a wrong password, not an ended session', () => {
    const t = (key) => `<${key}>`
    const wrong = { code: 'invalid_credentials', status: 401, message: 'Wrong login ID or password.' }
    assert.equal(errorText(wrong, t, { session: false }), 'Wrong login ID or password.')
    assert.equal(errorText(wrong, t), '<session.expired>')
    assert.equal(errorText({ code: 'network', status: 0, message: 'x' }, t, { session: false }), '<common.network>')
  })

  it('Submit: 422 means invalid figures, 409 already_submitted is explained, locked and closed are mapped', () => {
    const t = (key) => `<${key}>`
    assert.equal(entryErrorText({ code: 'validation_failed', status: 422, details: { fields: { secQty: 'x' } }, message: 'Validation failed.' }, t), '<entry.invalidValues>')
    assert.equal(entryErrorText({ code: 'already_submitted', status: 409, message: 'x' }, t), '<entry.alreadySubmitted>')
    assert.equal(entryErrorText({ code: 'month_locked', status: 409, message: 'x' }, t), '<entry.monthLocked>')
    assert.equal(entryErrorText({ code: 'submit_closed', status: 409, message: 'x' }, t), '<entry.submitClosed>')
    assert.equal(entryErrorText({ code: 'network', status: 0, message: 'x' }, t), '<common.network>')
    assert.equal(entryErrorText({ code: 'forbidden', status: 403, message: 'Not your stockist.' }, t), 'Not your stockist.')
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
