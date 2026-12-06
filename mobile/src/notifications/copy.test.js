import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import en from '../i18n/en.js'
import gu from '../i18n/gu.js'
import hi from '../i18n/hi.js'
import { KNOWN_TYPES, badgeLabel, notificationCopy, notificationRoute, presentNotification, viewerEmployeeId } from './copy.js'

const REQUIRED = [
  'entry_edited_by_admin',
  'entry_edited_by_admin_detail',
  'generic',
  'announcement_published',
  'password_reset_completed',
  'profile_change_approved',
  'profile_change_rejected',
  'centre',
  'markAll',
  'empty',
]

const OBSOLETE = [
  'entry_submitted',
  'month_locked',
  'month_lock_due',
  'entry_approved',
  'entry_rejected',
  'entry_rejected_until',
  'entry_comment',
  'entry_comment_detail',
  'office_edit',
  'reminder_day3',
  'reminder_day5',
  'missed_submit',
  'entry_escalated',
  'entry_escalated_manager',
]

const adminEdit = {
  type: 'entry_edited_by_admin',
  payload: {
    entryId: 41,
    stockistId: 3,
    productId: 7,
    salesEmployeeId: 12,
    employeeName: 'Harsh Patel',
    stockistName: 'Shree Medical',
    productName: 'Yori Syrup',
    monthLabel: 'November 2026',
    old: { secQty: '1200.00', closingStock: '40.00' },
    new: { secQty: '1250.50', closingStock: '35.00' },
  },
}

describe('notification centre', () => {
  it('opens the entry, the notice, or the profile', () => {
    assert.equal(notificationRoute({ type: 'entry_edited_by_admin', payload: { entryId: 4, productId: 7, stockistId: 3 } }), '/(tabs)/entry?productId=7&stockistId=3&entryId=4')
    assert.equal(notificationRoute({ type: 'announcement_published', payload: { announcementId: 12 } }), '/(tabs)/announcement/12')
    assert.equal(notificationRoute({ type: 'profile_change_rejected', payload: { requestId: 3 } }), '/(tabs)/profile')
    assert.equal(notificationRoute({ type: 'password_reset_completed', payload: {} }), '/(tabs)/profile')
    assert.equal(notificationRoute({ type: 'entry_submitted', payload: { salesEmployeeId: 9 } }), '/(tabs)/entry')
    assert.equal(notificationRoute({ type: 'month_locked', payload: { locked: true } }), '/(tabs)/entry')
    assert.equal(notificationRoute(null), '/(tabs)/entry')
    assert.equal(notificationRoute({}), '/(tabs)/entry')
  })

  describe('Super Admin edit deep link', () => {
    const employee = { employeeId: '12', managesTeam: false }
    const manager = { employeeId: '5', managesTeam: true }

    it('opens the employee on Entry, on that stockist and product', () => {
      assert.equal(notificationRoute(adminEdit, employee), '/(tabs)/entry?productId=7&stockistId=3&entryId=41')
      assert.equal(notificationRoute(adminEdit), '/(tabs)/entry?productId=7&stockistId=3&entryId=41')
    })

    it('opens the manager on the read-only team page of that employee, on that stockist and product', () => {
      assert.equal(notificationRoute(adminEdit, manager), '/(tabs)/team/12?productId=7&stockistId=3&entryId=41')
    })

    it('keeps a manager who owns the edited entry on Entry', () => {
      assert.equal(notificationRoute(adminEdit, { employeeId: '12', managesTeam: true }), '/(tabs)/entry?productId=7&stockistId=3&entryId=41')
      assert.equal(notificationRoute(adminEdit, { employeeId: 12, managesTeam: true }), '/(tabs)/entry?productId=7&stockistId=3&entryId=41')
    })

    it('a person who manages nobody never goes to the team page', () => {
      assert.equal(notificationRoute(adminEdit, { employeeId: '5', managesTeam: false }), '/(tabs)/entry?productId=7&stockistId=3&entryId=41')
    })

    it('falls back when ids are missing', () => {
      const bare = { type: 'entry_edited_by_admin', payload: {} }
      assert.equal(notificationRoute(bare, employee), '/(tabs)/entry')
      assert.equal(notificationRoute(bare, manager), '/(tabs)/entry')
      assert.equal(notificationRoute({ type: 'entry_edited_by_admin' }, manager), '/(tabs)/entry')
      const noOwner = { type: 'entry_edited_by_admin', payload: { productId: 7, stockistId: 3 } }
      assert.equal(notificationRoute(noOwner, manager), '/(tabs)/entry?productId=7&stockistId=3')
      const noProduct = { type: 'entry_edited_by_admin', payload: { salesEmployeeId: 12 } }
      assert.equal(notificationRoute(noProduct, manager), '/(tabs)/team/12')
    })

    it('reads the signed-in employee id from /auth/me when it is there', () => {
      assert.equal(viewerEmployeeId({ employee: { id: 12 } }), '12')
      assert.equal(viewerEmployeeId({ employee: { employeeId: '7' } }), '7')
      assert.equal(viewerEmployeeId({ name: 'x' }), null)
      assert.equal(viewerEmployeeId(null), null)
    })
  })

  it('routes every other type', () => {
    for (const [type, route] of [
      ['announcement_published', '/(tabs)/announcement'],
      ['profile_change_approved', '/(tabs)/profile'],
      ['profile_change_rejected', '/(tabs)/profile'],
      ['password_reset_completed', '/(tabs)/profile'],
      ['password_reset_requested', '/(tabs)/entry'],
      ['login_closed', '/(tabs)/entry'],
      ['something_new', '/(tabs)/entry'],
    ]) {
      assert.equal(notificationRoute({ type, payload: {} }), route, type)
    }
  })

  it('shows Super Admin edits with old → new figures', () => {
    const copy = notificationCopy(adminEdit)
    assert.equal(copy.key, 'notify.entry_edited_by_admin_detail')
    assert.deepEqual(copy.values, {
      employee: 'Harsh Patel',
      product: 'Yori Syrup',
      stockist: 'Shree Medical',
      month: 'November 2026',
      oldSecQty: '1,200',
      newSecQty: '1,250.5',
      oldClosingStock: '40',
      newClosingStock: '35',
    })
    let sentence = en.notify.entry_edited_by_admin_detail
    for (const [name, value] of Object.entries(copy.values)) sentence = sentence.replace(`{{${name}}}`, value)
    assert.equal(sentence, 'Super Admin corrected Yori Syrup (Shree Medical, November 2026) for Harsh Patel: Sec. Qty 1,200 → 1,250.5, Closing Stock 40 → 35.')
  })

  it('uses dashes for missing parts and a plain sentence when nothing is sent', () => {
    const partial = notificationCopy({ type: 'entry_edited_by_admin', payload: { productName: 'Yori Syrup', new: { secQty: 5 } } })
    assert.equal(partial.values.oldSecQty, '—')
    assert.equal(partial.values.newSecQty, '5')
    assert.equal(partial.values.stockist, '—')
    assert.deepEqual(notificationCopy({ type: 'entry_edited_by_admin', payload: {} }), { key: 'notify.entry_edited_by_admin', values: {} })
  })

  it('still renders old approval, comment, escalation and reminder notices with a generic sentence', () => {
    for (const type of OBSOLETE) {
      assert.equal(KNOWN_TYPES.has(type), false, type)
      assert.deepEqual(notificationCopy({ type, payload: { resubmitUntil: '2026-12-09' } }), { key: 'notify.generic', values: {} }, type)
    }
    assert.equal(notificationCopy({}).key, 'notify.generic')
    assert.equal(notificationRoute({ type: 'entry_approved', payload: { entryId: 4 } }), '/(tabs)/entry')
  })

  it('keeps the existing sentences', () => {
    assert.equal(notificationCopy({ type: 'announcement_published', payload: { title: 'Collection' } }).values.title, 'Collection')
    assert.equal(notificationCopy({ type: 'profile_change_approved' }).key, 'notify.profile_change_approved')
    assert.equal(presentNotification({ type: 'password_reset_completed' }, 'gu').key, 'notify.password_reset_completed')
  })

  it('has the same notice sentences in English, Gujarati and Hindi', () => {
    for (const dict of [en, gu, hi]) {
      for (const key of REQUIRED) {
        assert.equal(typeof dict.notify[key], 'string', key)
        assert.ok(dict.notify[key].length > 0, key)
      }
      for (const type of KNOWN_TYPES) {
        assert.equal(typeof dict.notify[type], 'string', type)
      }
      for (const key of OBSOLETE) {
        assert.equal(dict.notify[key], undefined, key)
      }
      for (const name of ['employee', 'product', 'stockist', 'month', 'oldSecQty', 'newSecQty', 'oldClosingStock', 'newClosingStock']) {
        assert.ok(dict.notify.entry_edited_by_admin_detail.includes(`{{${name}}}`), name)
      }
      for (const category of ['pushEntries', 'pushAnnouncements', 'pushProfile', 'pushAccount']) {
        assert.equal(typeof dict.profile[category], 'string', category)
      }
      assert.equal(dict.profile.pushDeadlines, undefined, 'Reminders toggle removed')
    }
  })

  it('caps the unread badge', () => {
    assert.equal(badgeLabel(0), '')
    assert.equal(badgeLabel(3), '3')
    assert.equal(badgeLabel(15), '9+')
  })
})
