import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import en from '../i18n/en.js'
import gu from '../i18n/gu.js'
import hi from '../i18n/hi.js'
import { badgeLabel, notificationCopy, notificationRoute, presentNotification } from './copy.js'

const REQUIRED = [
  'entry_approved',
  'entry_rejected',
  'entry_rejected_until',
  'entry_comment',
  'entry_comment_detail',
  'announcement_published',
  'password_reset_completed',
  'month_locked',
  'month_lock_due',
  'reminder_day3',
  'reminder_day5',
  'missed_submit',
  'profile_change_approved',
  'profile_change_rejected',
  'centre',
  'markAll',
  'empty',
]

describe('notification centre', () => {
  it('opens the entry, the notice, or the profile', () => {
    assert.equal(notificationRoute({ type: 'entry_approved', payload: { entryId: 4, productId: 7, stockistId: 3 } }), '/(tabs)/entry?productId=7&stockistId=3&entryId=4')
    assert.equal(notificationRoute({ type: 'entry_rejected', payload: { resubmitUntil: '2026-12-09' } }), '/(tabs)/entry')
    assert.equal(notificationRoute({ type: 'entry_comment', payload: { entryId: 9, productId: 7, stockistId: 3, authorName: 'Kiran Patel', productName: 'Yori Syrup', snippet: 'Check the closing stock' } }), '/(tabs)/entry?productId=7&stockistId=3&entryId=9')
    assert.equal(notificationRoute({ type: 'announcement_published', payload: { announcementId: 12 } }), '/(tabs)/announcement/12')
    assert.equal(notificationRoute({ type: 'profile_change_rejected', payload: { requestId: 3 } }), '/(tabs)/profile')
    assert.equal(notificationRoute({ type: 'password_reset_completed', payload: {} }), '/(tabs)/profile')
    assert.equal(notificationRoute({ type: 'entry_submitted', payload: { salesEmployeeId: 9 } }), '/(tabs)/team/9')
    assert.equal(notificationRoute({ type: 'month_locked', payload: { locked: true } }), '/(tabs)/entry')
  })

  it('keeps the resubmit date and the announcement title in the sentence', () => {
    assert.deepEqual(notificationCopy({ type: 'entry_rejected', payload: { resubmitUntil: '2026-12-09' } }), {
      key: 'notify.entry_rejected_until',
      values: { date: '2026-12-09' },
    })
    assert.equal(notificationCopy({ type: 'month_locked', payload: { locked: false } }).key, 'notify.month_lock_due')
    assert.equal(notificationCopy({ type: 'announcement_published', payload: { title: 'Collection' } }).values.title, 'Collection')
    assert.deepEqual(notificationCopy({
      type: 'entry_comment',
      payload: { authorName: 'Kiran Patel', productName: 'Yori Syrup', snippet: 'Check the closing stock' },
    }), {
      key: 'notify.entry_comment_detail',
      values: { name: 'Kiran Patel', product: 'Yori Syrup', snippet: 'Check the closing stock' },
    })
    assert.equal(notificationCopy({ type: 'entry_comment', payload: { entryId: 9 } }).key, 'notify.entry_comment')
  })

  it('shows the resubmit date as a localised calendar date', () => {
    const shown = presentNotification({ type: 'entry_rejected', payload: { resubmitUntil: '2026-12-09' } }, 'en')
    assert.equal(shown.key, 'notify.entry_rejected_until')
    assert.equal(shown.values.date, '9 Dec 2026')
    const gujarati = presentNotification({ type: 'entry_rejected', payload: { resubmitUntil: '2026-12-09' } }, 'gu')
    assert.notEqual(gujarati.values.date, '2026-12-09')
    const hindi = presentNotification({ type: 'entry_rejected', payload: { resubmitUntil: '2026-12-09' } }, 'hi')
    assert.notEqual(hindi.values.date, '2026-12-09')
  })

  it('has the same notice sentences in English, Gujarati and Hindi', () => {
    for (const dict of [en, gu, hi]) {
      for (const key of REQUIRED) {
        assert.equal(typeof dict.notify[key], 'string', key)
        assert.ok(dict.notify[key].length > 0, key)
      }
      for (const category of ['pushEntries', 'pushAnnouncements', 'pushProfile', 'pushAccount', 'pushDeadlines']) {
        assert.equal(typeof dict.profile[category], 'string', category)
      }
    }
  })

  it('caps the unread badge', () => {
    assert.equal(badgeLabel(0), '')
    assert.equal(badgeLabel(3), '3')
    assert.equal(badgeLabel(15), '9+')
  })
})
