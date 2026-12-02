import { describe, it } from 'node:test'
import assert from 'node:assert/strict'
import {
  LOGIN_STATUS_OPTIONS,
  approvalDetailPath,
  loginStatusLabel,
  maskSecret,
  productValues,
  rollupStatusLabel,
  rollupStatusVariant,
  toQuery,
} from './appAdmin.js'

describe('app admin helpers', () => {
  it('labels rollup and login statuses for the queue and directory', () => {
    assert.equal(rollupStatusLabel('submitted'), 'Submitted')
    assert.equal(rollupStatusVariant('rejected'), 'danger')
    assert.equal(loginStatusLabel('mustChangePassword'), 'Must change password')
    assert.ok(LOGIN_STATUS_OPTIONS.some((option) => option.value === 'noEmail'))
  })

  it('builds overview query strings and detail paths', () => {
    assert.equal(toQuery({ status: 'submitted', employeeId: 4, empty: '' }), '?status=submitted&employeeId=4')
    assert.equal(approvalDetailPath({ financialYear: '2026-27', employeeId: 12, month: 11 }), '/app-administration/approvals/2026-27/12/11')
  })

  it('masks secrets and computes product values from rates and quantities', () => {
    assert.equal(maskSecret('Abcd#1234'), '•••••••••')
    const values = productValues({
      extraQty: '2',
      entry: { secQty: '10', closingStock: '4' },
      product: { rates: { pts: 70, scheme: '1+0' } },
    })
    assert.equal(values.secTotalLabel, '₹ 700.00')
    assert.equal(values.closingLabel, '₹ 280.00')
    assert.equal(values.extraLabel, '₹ 140.00')
    assert.equal(values.secSalesLabel, '₹ 560.00')
    assert.doesNotMatch(values.secTotalLabel, /\.\./)
  })

  it('shows the approval-sheet formula and keeps Extra Qty out of Sec. Qty', () => {
    const values = productValues({
      extraQty: '10',
      entry: { secQty: '60', closingStock: '5' },
      product: { rates: { pts: '32.91', scheme: '20+10' } },
    })
    assert.equal(values.secTotal, '1316.40')
    assert.equal(values.extra, '329.10')
    assert.equal(values.closing, '164.55')
    assert.equal(values.secSales, '987.30')
    assert.equal(values.secTotalLabel, '₹ 1,316.40')
    assert.equal(values.secSalesLabel, '₹ 987.30')
  })
})
