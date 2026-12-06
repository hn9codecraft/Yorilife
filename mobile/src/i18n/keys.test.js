import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import en from './en.js'
import gu from './gu.js'
import hi from './hi.js'

function paths(tree, prefix = '') {
  const out = []
  for (const [key, value] of Object.entries(tree)) {
    const next = prefix ? `${prefix}.${key}` : key
    if (value && typeof value === 'object') out.push(...paths(value, next))
    else out.push(next)
  }
  return out.sort()
}

describe('mobile copy', () => {
  it('keeps English, Gujarati and Hindi on the same keys', () => {
    const english = paths(en)
    assert.deepEqual(paths(gu), english)
    assert.deepEqual(paths(hi), english)
    assert.ok(english.includes('home.goToEntry'))
    assert.ok(english.includes('home.deadlineSubmit'))
    assert.ok(english.includes('notify.entry_edited_by_admin_detail'))
    for (const removed of ['home.between', 'team.approve', 'team.reject', 'team.rejectReason', 'team.historyTitle', 'entry.comments', 'status.approved', 'status.rejected']) {
      assert.equal(english.includes(removed), false, removed)
    }
    assert.ok(english.includes('profile.photoType'))
    assert.ok(english.includes('profile.photoSize'))
  })
})
