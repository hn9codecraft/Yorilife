import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { normalizeBonusSummary } from '../bonus/figures.js'
import { homeBoxes } from './homeSummary.js'

describe('home summary', () => {
  it('shows Sec. Qty, Closing Stock, stockists and notifications for an employee', () => {
    const boxes = homeBoxes({ managesTeam: false, ownStockists: 2, hasOwnSales: true }, 3)
    assert.deepEqual(boxes.map((box) => box.key), ['secQty', 'closingStock', 'stockists', 'notifications'])
    assert.deepEqual(boxes.slice(2), [
      { key: 'stockists', labelKey: 'home.stockists', value: 2, icon: 'stockists' },
      { key: 'notifications', labelKey: 'home.notifications', value: 3, icon: 'notifications' },
    ])
  })

  it('shows 0 in the two new boxes until the figures load, and keeps the other boxes', () => {
    const boxes = homeBoxes({ managesTeam: false, ownStockists: 2 }, 0, null)
    assert.deepEqual(boxes.slice(0, 2).map((box) => box.value), ['0', '0'])
    assert.equal(boxes.length, 4)
  })

  it('fills the new boxes from the totals and opens the bonus screen', () => {
    const bonus = normalizeBonusSummary({ isManager: false, totals: { secQty: '1234.00', closingStock: '56.50' } })
    const [secQty, closing] = homeBoxes({ managesTeam: false }, 0, bonus)
    assert.deepEqual(secQty, { key: 'secQty', labelKey: 'home.secQty', value: '1,234', icon: 'secQty', route: '/(tabs)/bonus' })
    assert.deepEqual(closing, { key: 'closingStock', labelKey: 'home.closingStock', value: '56.5', icon: 'closingStock', route: '/(tabs)/bonus' })
  })

  it('adds the team boxes, and My Stockists only when the manager has their own sales', () => {
    const manager = { managesTeam: true, teamEmployees: 4, teamStockists: 6, ownStockists: 0, hasOwnSales: false }
    assert.deepEqual(homeBoxes(manager, 1).map((box) => box.key), ['secQty', 'closingStock', 'notifications', 'employees', 'teamStockists'])
    assert.deepEqual(
      homeBoxes({ ...manager, ownStockists: 1, hasOwnSales: true }, 1).map((box) => box.key),
      ['secQty', 'closingStock', 'notifications', 'employees', 'teamStockists', 'myStockists'],
    )
  })

  it('shows the team totals (manager included) in a manager\'s new boxes', () => {
    const bonus = normalizeBonusSummary({
      isManager: true,
      totals: { secQty: '1.00', closingStock: '2.00' },
      team: { totals: { secQty: '30.00', closingStock: '20.00' }, employees: [] },
    })
    const boxes = homeBoxes({ managesTeam: true }, 0, bonus)
    assert.deepEqual(boxes.slice(0, 2).map((box) => box.value), ['30', '20'])
  })
})
