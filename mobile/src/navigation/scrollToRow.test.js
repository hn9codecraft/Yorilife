import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { SCROLL_DELAY_MS, scrollRowIntoView } from './scrollToRow.js'

describe('scroll a product row into view', () => {
  it('does nothing without a row', () => {
    assert.equal(scrollRowIntoView({}, null), false)
    assert.ok(SCROLL_DELAY_MS > 0)
  })

  it('uses scrollIntoView on web', () => {
    let seen = null
    assert.equal(scrollRowIntoView({}, { scrollIntoView: (options) => { seen = options } }), true)
    assert.deepEqual(seen, { block: 'center' })
  })

  it('on a phone measures the row against the scroll content and scrolls just above it', () => {
    const inner = {}
    let target = null
    const scrollView = { getInnerViewRef: () => inner, scrollTo: (options) => { target = options } }
    const node = { measureLayout: (relativeTo, ok) => { assert.equal(relativeTo, inner); ok(0, 500) } }
    assert.equal(scrollRowIntoView(scrollView, node), true)
    assert.deepEqual(target, { y: 420, animated: true })
    const near = { measureLayout: (_to, ok) => ok(0, 30) }
    scrollRowIntoView(scrollView, near)
    assert.deepEqual(target, { y: 0, animated: true })
  })

  it('never throws when the phone cannot measure', () => {
    assert.equal(scrollRowIntoView({}, { measureLayout: () => {} }), false)
    assert.equal(scrollRowIntoView({ getInnerViewRef: () => ({}), scrollTo: () => {} }, { measureLayout: () => { throw new Error('boom') } }), false)
  })
})
