import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { entryFocusFromParams, entryFocusQuery, productMatchesFocus } from './focus.js'

describe('entry focus', () => {
  it('opens the Entry tab on the product named in a comment notice', () => {
    assert.equal(
      entryFocusQuery({ entryId: 9, stockistId: 3, productId: 7, authorName: 'Kiran Patel' }),
      '/(tabs)/entry?productId=7&stockistId=3&entryId=9',
    )
    assert.equal(entryFocusQuery({ resubmitUntil: '2026-12-09' }), '/(tabs)/entry')
  })

  it('reads the route params and matches that product', () => {
    const focus = entryFocusFromParams({ productId: ['7'], stockistId: '3', entryId: '9' })
    assert.equal(productMatchesFocus({ id: 7, entry: { id: 9 } }, 3, focus), true)
    assert.equal(productMatchesFocus({ id: 8, entry: { id: 2 } }, 3, focus), false)
    assert.equal(productMatchesFocus({ id: 7, entry: { id: 9 } }, 4, { productId: '7', stockistId: '3', entryId: '' }), false)
  })
})
