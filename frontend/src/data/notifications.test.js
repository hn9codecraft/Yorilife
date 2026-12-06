import assert from 'node:assert/strict'
import test from 'node:test'
import { notificationHref, notificationText, unreadBadge } from './notifications.js'

test('office notices name the screen they open', () => {
  const entry = {
    type: 'entry_submitted',
    payload: { financialYear: '2026-27', salesEmployeeId: 12, month: 11 },
  }
  assert.equal(notificationHref(entry), '/app-administration/approvals?financialYear=2026-27&employeeId=12&month=11')
  assert.equal(notificationHref({ type: 'entry_submitted', payload: {} }), '/app-administration/approvals')
  assert.equal(notificationHref({ type: 'profile_change_requested', payload: { requestId: 3 } }), '/app-administration/requests')
  assert.equal(notificationHref({ type: 'password_reset_requested', payload: { requestId: 8 } }), '/app-administration/requests?type=password')
})

test('the bell stays in English and the badge caps at nine', () => {
  assert.equal(notificationText({ type: 'entry_submitted' }), 'An employee submitted new figures.')
  assert.equal(unreadBadge(0), '')
  assert.equal(unreadBadge(4), '4')
  assert.equal(unreadBadge(12), '9+')
})

test('a Super Admin edit notice names the employee and product and opens that month', () => {
  const edit = {
    type: 'entry_edited_by_admin',
    payload: { financialYear: '2026-27', salesEmployeeId: 7, month: 10, employeeName: 'Neha Desai', productName: 'Rosuyor 10' },
  }
  assert.equal(notificationText(edit), 'Super Admin changed submitted figures: Neha Desai · Rosuyor 10.')
  assert.equal(notificationText({ type: 'entry_edited_by_admin' }), 'Super Admin changed submitted figures.')
  assert.equal(notificationHref(edit), '/app-administration/approvals?financialYear=2026-27&employeeId=7&month=10')
  assert.equal(notificationHref({ ...edit, payload: { ...edit.payload, stockistId: 4 } }), '/app-administration/approvals?financialYear=2026-27&employeeId=7&month=10&stockistId=4')
})
