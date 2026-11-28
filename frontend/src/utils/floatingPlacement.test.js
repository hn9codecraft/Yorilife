import { test } from 'node:test'
import assert from 'node:assert/strict'
import { placeFloating, floatingContainer } from './floatingPlacement.js'

const viewport = { width: 1200, height: 800 }
const at = (top, height = 38, left = 100, width = 300) => ({ top, bottom: top + height, left, width })

test('opens below when the menu fits', () => {
  const place = placeFloating({ trigger: at(100), viewport, contentHeight: 200, maxHeight: 288 })
  assert.equal(place.placement, 'bottom')
  assert.equal(place.top, 142)
  assert.equal(place.left, 100)
  assert.equal(place.width, 300)
  assert.equal(place.maxHeight, 288)
})

test('flips up near the bottom of the viewport when there is more room above', () => {
  const place = placeFloating({ trigger: at(700), viewport, contentHeight: 200, maxHeight: 288 })
  assert.equal(place.placement, 'top')
  assert.equal(place.bottom, 800 - 700 + 4)
  assert.equal(place.maxHeight, 288)
  assert.equal(place.top, undefined)
})

test('stays below when it fits there even if there is more room above', () => {
  const place = placeFloating({ trigger: at(560), viewport, contentHeight: 120, maxHeight: 288 })
  assert.equal(place.placement, 'bottom')
})

test('caps the height to the room available on the chosen side', () => {
  const place = placeFloating({ trigger: at(120), viewport: { width: 1200, height: 400 }, contentHeight: 500, maxHeight: 288 })
  assert.equal(place.placement, 'bottom')
  assert.equal(place.maxHeight, 400 - 158 - 4 - 8)
})

test('keeps the menu inside the viewport horizontally', () => {
  const place = placeFloating({ trigger: at(100, 38, 1000, 300), viewport, contentHeight: 100, maxHeight: 288 })
  assert.equal(place.left, 1200 - 300 - 8)
})

test('container is the enclosing modal, else document.body', () => {
  const modal = { id: 'modal' }
  assert.equal(floatingContainer({ closest: (selector) => (selector === '.modal' ? modal : null) }), modal)
  globalThis.document = { body: { id: 'body' } }
  assert.equal(floatingContainer({ closest: () => null }).id, 'body')
  delete globalThis.document
})
