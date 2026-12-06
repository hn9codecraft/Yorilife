import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { entryFocusFromParams, entryFocusQuery, focusQuery, productMatchesFocus, teamFocusQuery } from './focus.js'

describe('entry focus', () => {
  it('opens the Entry tab on the product named in a notice', () => {
    assert.equal(
      entryFocusQuery({ entryId: 9, stockistId: 3, productId: 7, productName: 'Yori Syrup' }),
      '/(tabs)/entry?productId=7&stockistId=3&entryId=9',
    )
    assert.equal(entryFocusQuery({ productName: 'Yori Syrup' }), '/(tabs)/entry')
  })

  it('builds the same query for the team member page', () => {
    assert.equal(
      teamFocusQuery(12, { entryId: 41, stockistId: 3, productId: 7, salesEmployeeId: 12 }),
      '/(tabs)/team/12?productId=7&stockistId=3&entryId=41',
    )
    assert.equal(teamFocusQuery('12', {}), '/(tabs)/team/12')
    assert.equal(focusQuery('/x', { productId: ' ', stockistId: null, entryId: 0 }), '/x?entryId=0')
    assert.equal(focusQuery('/x'), '/x')
  })

  it('reads the route params and matches that product', () => {
    const focus = entryFocusFromParams({ productId: ['7'], stockistId: '3', entryId: '9' })
    assert.equal(productMatchesFocus({ id: 7, entry: { id: 9 } }, 3, focus), true)
    assert.equal(productMatchesFocus({ id: 8, entry: { id: 2 } }, 3, focus), false)
    assert.equal(productMatchesFocus({ id: 7, entry: { id: 9 } }, 4, { productId: '7', stockistId: '3', entryId: '' }), false)
    // A pending product on the team page has entry: null; it is still found by stockist + product.
    assert.equal(productMatchesFocus({ id: 7, entry: null }, 3, focus), true)
    assert.equal(productMatchesFocus({ id: 7 }, 3, { productId: '', stockistId: '', entryId: '' }), false)
  })
})
