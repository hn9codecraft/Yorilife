import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { monthStatusKey } from './window.js'

describe('open month copy (no submit, approve or lock windows)', () => {
  it('says figures can be entered and corrected while any product is editable', () => {
    assert.equal(monthStatusKey({ canSubmit: false, locked: false }, [{ canEdit: true }]), 'home.canSubmit')
    assert.equal(monthStatusKey({ locked: false }, [{ canEdit: false }, { canEdit: true }]), 'home.canSubmit')
  })

  it('ignores canSubmit: a missing or false value does not close the month', () => {
    assert.equal(monthStatusKey({ canSubmit: false }), 'home.canSubmit')
    assert.equal(monthStatusKey({}), 'home.canSubmit')
    assert.equal(monthStatusKey(null), 'home.canSubmit')
  })

  it('is read-only on Entry when the backend lets nothing be edited', () => {
    assert.equal(monthStatusKey({ locked: false }, [{ canEdit: false }]), 'entry.readOnlyHint')
  })

  it('still respects a month the backend marks locked', () => {
    assert.equal(monthStatusKey({ locked: true }, [{ canEdit: true }]), 'home.locked')
    assert.equal(monthStatusKey({ locked: true }), 'home.locked')
  })
})
