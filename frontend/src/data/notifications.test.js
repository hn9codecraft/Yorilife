import assert from 'node:assert/strict'
import test from 'node:test'
import { notificationHref, notificationText, unreadBadge } from './notifications.js'

test('office notices name the screen they open', () => {
  const entry = {
    type: 'entry_submitted',
    payload: { financialYear: '2026-27', salesEmployeeId: 12, month: 11 },
  }
  assert.equal(notificationHref(entry), '/app-administration/approvals/2026-27/12/11')
  assert.equal(notificationHref({ type: 'entry_escalated', payload: {} }), '/app-administration/approvals')
  assert.equal(notificationHref({ type: 'missed_submit', payload: { financialYear: '2026-27', salesEmployeeId: 4, month: 11 } }), '/app-administration/approvals/2026-27/4/11')
  assert.equal(notificationHref({ type: 'profile_change_requested', payload: { requestId: 3 } }), '/app-administration/profile-requests')
  assert.equal(notificationHref({ type: 'password_reset_requested', payload: { requestId: 8 } }), '/app-administration/password-resets')
  assert.equal(notificationHref({ type: 'month_locked', payload: { locked: true } }), '/app-administration/approvals')
})

test('the bell stays in English and the badge caps at nine', () => {
  assert.equal(notificationText({ type: 'entry_submitted' }), 'A new submission is waiting for approval.')
  assert.match(notificationText({ type: 'month_locked', payload: { locked: false } }), /last day/i)
  assert.match(notificationText({ type: 'month_locked', payload: { locked: true } }), /locked/i)
  assert.equal(unreadBadge(0), '')
  assert.equal(unreadBadge(4), '4')
  assert.equal(unreadBadge(12), '9+')
})
