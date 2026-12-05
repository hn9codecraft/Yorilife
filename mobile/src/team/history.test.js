import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { historyRows } from './history.js'
import en from '../i18n/en.js'
import gu from '../i18n/gu.js'
import hi from '../i18n/hi.js'

const lookup = (tree, path) => path.split('.').reduce((node, part) => node?.[part], tree)

describe('team history', () => {
  it('keeps the server order and labels who did what, with their role', () => {
    const rows = historyRows([
      { kind: 'submitted', at: '2026-12-03T05:00:00+00:00', actorName: 'Neha Desai', actorRole: 'employee', note: null, isResubmission: false },
      { kind: 'rejected', at: '2026-12-07T05:00:00+00:00', actorName: 'Kiran Patel', actorRole: 'manager', note: 'Please recount.' },
      { kind: 'submitted', at: '2026-12-08T05:00:00+00:00', actorName: 'Neha Desai', actorRole: 'employee', note: null, isResubmission: true },
      { kind: 'approved', at: '2026-12-09T05:00:00+00:00', actorName: 'Boss', actorRole: 'super_admin', note: null },
      { kind: 'comment', at: '2026-12-09T06:00:00+00:00', actorName: 'Kiran Patel', actorRole: 'manager', note: 'Thanks.' },
    ])
    assert.deepEqual(rows.map((row) => row.eventKey), [
      'team.historySubmitted',
      'team.historyRejected',
      'team.historyResubmitted',
      'team.historyApproved',
      'team.historyComment',
    ])
    assert.deepEqual(rows.map((row) => row.roleKey), [
      'team.historyRoleEmployee',
      'team.historyRoleManager',
      'team.historyRoleEmployee',
      'team.historyRoleSuperAdmin',
      'team.historyRoleManager',
    ])
    assert.equal(rows[1].noteIsReason, true)
    assert.equal(rows[1].note, 'Please recount.')
    assert.equal(rows[4].noteIsReason, false)
    assert.equal(new Set(rows.map((row) => row.key)).size, rows.length)
  })

  it('copes with a missing history, unknown kinds and missing names', () => {
    assert.deepEqual(historyRows(undefined), [])
    assert.deepEqual(historyRows(null), [])
    assert.deepEqual(historyRows([]), [])
    const rows = historyRows([{ kind: 'other', at: 'x' }, { kind: 'approved', at: null, actorName: null, actorRole: 'ghost' }])
    assert.equal(rows.length, 1)
    assert.equal(rows[0].actorName, '')
    assert.equal(rows[0].roleKey, null)
  })

  it('has every history string in English, Gujarati and Hindi', () => {
    const keys = [
      'historyOpen', 'historyTitle', 'historyEmpty', 'historyReadOnly', 'historySubmitted', 'historyResubmitted',
      'historyApproved', 'historyRejected', 'historyComment', 'historyReason', 'historyRoleEmployee',
      'historyRoleManager', 'historyRoleSuperAdmin', 'historyBy',
    ]
    for (const tree of [en, gu, hi]) {
      for (const key of keys) assert.equal(typeof lookup(tree, `team.${key}`), 'string', key)
    }
  })
})
