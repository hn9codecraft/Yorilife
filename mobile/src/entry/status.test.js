import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { badgeStatus, isSubmitted } from './status.js'

describe('two entry badges', () => {
  it('shows Pending when nothing is filled or only a draft exists', () => {
    assert.equal(badgeStatus(undefined), 'pending')
    assert.equal(badgeStatus(null), 'pending')
    assert.equal(badgeStatus('missing'), 'pending')
    assert.equal(badgeStatus('draft'), 'pending')
    assert.equal(badgeStatus('pending'), 'pending')
    assert.equal(badgeStatus('something_new'), 'pending')
  })

  it('shows Submitted for submitted, and for legacy approved or rejected values', () => {
    assert.equal(badgeStatus('submitted'), 'submitted')
    assert.equal(badgeStatus('approved'), 'submitted')
    assert.equal(badgeStatus('rejected'), 'submitted')
    assert.equal(badgeStatus('SUBMITTED'), 'submitted')
    assert.equal(isSubmitted('approved'), true)
    assert.equal(isSubmitted('draft'), false)
  })
})
