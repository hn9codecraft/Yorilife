import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { homeBoxes, monthWindows } from './homeSummary.js'

describe('home summary', () => {
  it('reads the 5, 10 and 15 deadlines from the payload', () => {
    assert.deepEqual(monthWindows({ deadlines: { submitDay: 5, approveDay: 10, officeCloseDay: 15 } }), {
      submitDay: 5,
      approveDay: 10,
      officeCloseDay: 15,
    })
    assert.deepEqual(monthWindows({}), { submitDay: 5, approveDay: 10, officeCloseDay: 15 })
  })

  it('shows stockists and notifications for an employee', () => {
    assert.deepEqual(homeBoxes({ managesTeam: false, ownStockists: 2, hasOwnSales: true }, 3), [
      { key: 'stockists', labelKey: 'home.stockists', value: 2, icon: 'stockists' },
      { key: 'notifications', labelKey: 'home.notifications', value: 3, icon: 'notifications' },
    ])
  })

  it('adds the team boxes, and My Stockists only when the manager has their own sales', () => {
    const manager = { managesTeam: true, teamEmployees: 4, teamStockists: 6, ownStockists: 0, hasOwnSales: false }
    assert.deepEqual(homeBoxes(manager, 1).map((box) => box.key), ['notifications', 'employees', 'teamStockists'])
    assert.deepEqual(
      homeBoxes({ ...manager, ownStockists: 1, hasOwnSales: true }, 1).map((box) => box.key),
      ['notifications', 'employees', 'teamStockists', 'myStockists'],
    )
  })
})
