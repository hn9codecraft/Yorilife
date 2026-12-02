import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { monthStatusKey } from './window.js'

describe('entry window copy', () => {
  it('uses the submit sentence on days 1 to 5', () => {
    assert.equal(monthStatusKey({ canSubmit: true, locked: false }, []), 'home.canSubmit')
  })

  it('says a rejected product can still be corrected between day 6 and the 15th', () => {
    assert.equal(monthStatusKey({ canSubmit: false, locked: false }, [{ canEdit: true }]), 'home.between')
  })

  it('is read-only when nothing can be edited and the month is still open', () => {
    assert.equal(monthStatusKey({ canSubmit: false, locked: false }, [{ canEdit: false }]), 'entry.readOnlyHint')
  })

  it('is locked after the 15th', () => {
    assert.equal(monthStatusKey({ canSubmit: false, locked: true }, [{ canEdit: true }]), 'home.locked')
  })
})
