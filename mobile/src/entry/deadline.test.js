import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { submitDeadline } from './deadline.js'

describe('future 1st–3rd submit deadline switch', () => {
  it('shows nothing while the backend keeps the deadline off (the default)', () => {
    assert.equal(submitDeadline(null), null)
    assert.equal(submitDeadline({}), null)
    assert.equal(submitDeadline({ deadline: { enabled: false, day: 3 } }), null)
    assert.equal(submitDeadline({ deadline: { enabled: 'true', day: 3 } }), null)
    assert.equal(submitDeadline({ canSubmit: true, submitDeadline: null }), null)
  })

  it('gives the day words only when deadline.enabled is true with a valid day', () => {
    assert.deepEqual(submitDeadline({ deadline: { enabled: true, day: 3 } }), { day: 3, ordinal: '3rd' })
    assert.deepEqual(submitDeadline({ deadline: { enabled: true, day: '1' } }), { day: 1, ordinal: '1st' })
    assert.equal(submitDeadline({ deadline: { enabled: true, day: null } }), null)
    assert.equal(submitDeadline({ deadline: { enabled: true, day: 31 } }), null)
  })
})
