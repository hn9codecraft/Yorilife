import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { autoOpenStockistId, focusedStockistId, initialOpenStockistId, nextOpenStockistId } from './accordion.js'

const stockists = [
  { id: 1, products: [{ id: 10, entry: { id: 100 } }, { id: 11, entry: null }] },
  { id: 2, products: [{ id: 20, entry: { id: 200 } }] },
  { id: '3', products: [{ id: 30, entry: { id: 300 } }] },
]

describe('single-open stockist accordion', () => {
  it('tapping a closed stockist opens it and closes the one that was open', () => {
    assert.equal(nextOpenStockistId(1, 2), 2)
    assert.equal(nextOpenStockistId('1', 2), 2)
    assert.equal(nextOpenStockistId(null, 2), 2)
    assert.equal(nextOpenStockistId(undefined, '3'), '3')
  })

  it('tapping the open stockist closes all', () => {
    assert.equal(nextOpenStockistId(1, 1), null)
    assert.equal(nextOpenStockistId('2', 2), null)
    assert.equal(nextOpenStockistId(3, '3'), null)
  })

  it('ignores an empty tap and leaves the current stockist as it is', () => {
    assert.equal(nextOpenStockistId(1, null), 1)
    assert.equal(nextOpenStockistId(1, ''), 1)
    assert.equal(nextOpenStockistId(null, null), null)
  })

  it('opens the stockist named in a notification focus', () => {
    assert.equal(focusedStockistId(stockists, { productId: '20', stockistId: '2', entryId: '' }), 2)
    assert.equal(focusedStockistId(stockists, { productId: '', stockistId: '', entryId: '100' }), 1)
    assert.equal(focusedStockistId(stockists, { productId: '11', stockistId: '1', entryId: '' }), 1)
    assert.equal(focusedStockistId(stockists, { productId: '', stockistId: '3', entryId: '' }), '3')
    assert.equal(focusedStockistId(stockists, { productId: '', stockistId: '', entryId: '' }), null)
    assert.equal(focusedStockistId(stockists, null), null)
  })

  it('starts on the focused stockist, otherwise the first', () => {
    assert.equal(initialOpenStockistId(stockists, { productId: '20', stockistId: '2' }), 2)
    assert.equal(initialOpenStockistId(stockists, {}), 1)
    assert.equal(initialOpenStockistId([], {}), null)
  })
})

describe('auto-open never undoes closing every stockist', () => {
  const list = [{ id: 1, products: [{ id: 10, entry: { id: 100 } }] }, { id: 2, products: [{ id: 20 }] }]
  it('opens the first stockist on the first load only', () => {
    const memo = {}
    assert.equal(autoOpenStockistId(memo, list, {}, '||'), 1)
    assert.equal(autoOpenStockistId(memo, list, {}, '||'), undefined)
    assert.equal(autoOpenStockistId(memo, list, {}, '||'), undefined)
  })
  it('waits for stockists before opening anything', () => {
    const memo = {}
    assert.equal(autoOpenStockistId(memo, [], {}, '||'), undefined)
    assert.equal(autoOpenStockistId(memo, list, {}, '||'), 1)
  })
  it('opens a notification focus once, then leaves the user in charge', () => {
    const memo = {}
    const focus = { stockistId: '2', productId: '20', entryId: '' }
    assert.equal(autoOpenStockistId(memo, list, focus, '2|20|'), 2)
    assert.equal(autoOpenStockistId(memo, list, focus, '2|20|'), undefined)
    const next = { stockistId: '1', productId: '10', entryId: '' }
    assert.equal(autoOpenStockistId(memo, list, next, '1|10|'), 1)
  })
  it('tapping the open stockist closes it and a refresh keeps all closed', () => {
    const memo = {}
    let open = autoOpenStockistId(memo, list, {}, '||')
    open = nextOpenStockistId(open, 1)
    assert.equal(open, null)
    const auto = autoOpenStockistId(memo, list, {}, '||')
    if (auto !== undefined) open = auto
    assert.equal(open, null)
  })
})
