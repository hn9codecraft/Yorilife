import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { formatQty, homeTotals, normalizeBonusSummary, normalizeEmployeeMonths, sortEmployees, toNumber } from './figures.js'

describe('bonus figures', () => {
  it('turns API strings into numbers and empty values into 0', () => {
    assert.equal(toNumber('15.00'), 15)
    assert.equal(toNumber(null), 0)
    assert.equal(toNumber(undefined), 0)
    assert.equal(toNumber(''), 0)
    assert.equal(toNumber('abc'), 0)
  })

  it('drops .00 for whole quantities and groups the Indian way', () => {
    assert.equal(formatQty('15.00'), '15')
    assert.equal(formatQty('15.50'), '15.5')
    assert.equal(formatQty(0), '0')
    assert.equal(formatQty('1234567.25'), '12,34,567.25')
    assert.equal(formatQty(null), '0')
  })

  it('reads an employee summary and has no team block', () => {
    const data = normalizeBonusSummary({
      months: [{ month: '2026-04', monthStart: '2026-04-01', label: 'April 2026', secQty: '10.00', closingStock: '5.50' }],
      totals: { secQty: '10.00', closingStock: '5.50' },
      isManager: false,
    })
    assert.equal(data.isManager, false)
    assert.equal(data.team, null)
    assert.deepEqual(data.months[0], { month: '2026-04', monthStart: '2026-04-01', label: 'April 2026', secQty: 10, closingStock: 5.5 })
    assert.deepEqual(homeTotals(data), { secQty: 10, closingStock: 5.5 })
  })

  it('reads a manager summary, puts the manager first, and uses team totals for Home', () => {
    const data = normalizeBonusSummary({
      months: [],
      totals: { secQty: '1.00', closingStock: '2.00' },
      isManager: true,
      team: {
        totals: { secQty: '30.00', closingStock: '20.00' },
        employees: [
          { employeeId: 2, name: 'Ravi', code: 'E2', designation: 'Executive', isSelf: false, secQty: '10.00', closingStock: '5.00' },
          { employeeId: 1, name: 'Boss', code: 'M1', designation: 'Manager', isSelf: true, secQty: '20.00', closingStock: '15.00' },
        ],
      },
    })
    assert.deepEqual(data.team.employees.map((row) => row.employeeId), [1, 2])
    assert.equal(data.team.employees[0].isSelf, true)
    assert.deepEqual(homeTotals(data), { secQty: 30, closingStock: 20 })
  })

  it('keeps a manager without a team block safe', () => {
    const data = normalizeBonusSummary({ isManager: true, totals: { secQty: '3', closingStock: '4' } })
    assert.deepEqual(data.team, { totals: { secQty: 0, closingStock: 0 }, employees: [] })
    assert.deepEqual(homeTotals(data), { secQty: 0, closingStock: 0 })
  })

  it('falls back to zero when nothing loaded', () => {
    assert.deepEqual(homeTotals(null), { secQty: 0, closingStock: 0 })
    assert.deepEqual(normalizeBonusSummary(null).months, [])
    assert.deepEqual(sortEmployees(null), [])
  })

  it('reads one employee\'s months', () => {
    const data = normalizeEmployeeMonths({
      employee: { employeeId: 7, name: 'Ravi', code: 'E7', designation: 'Executive' },
      months: [{ month: '2026-05', monthStart: '2026-05-01', label: 'May 2026', secQty: '8.00', closingStock: '0.00' }],
      totals: { secQty: '8.00', closingStock: '0.00' },
    })
    assert.equal(data.employee.employeeId, 7)
    assert.equal(data.employee.name, 'Ravi')
    assert.deepEqual(data.totals, { secQty: 8, closingStock: 0 })
    assert.equal(data.months.length, 1)
    assert.equal(normalizeEmployeeMonths({}).employee, null)
  })
})
