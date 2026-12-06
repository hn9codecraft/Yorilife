import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import en from '../i18n/en.js'
import gu from '../i18n/gu.js'
import hi from '../i18n/hi.js'

const read = (file) => readFileSync(new URL(`../../${file}`, import.meta.url), 'utf8')

describe('employee entry: 2 inputs + 1 Submit', () => {
  const source = read('app/(tabs)/entry.js')

  it('has a single Submit action on the same row as the two inputs, and no Edit or Save step', () => {
    assert.match(source, /styles\.entryRow/)
    assert.match(source, /<CompactSubmit/)
    assert.match(source, /testID=\{`entry-submit-\$\{testKey\}`\}/)
    assert.doesNotMatch(source, /ActionBar|ActionSegment|BadgeSegment|StatusBar|entry-edit-|entry-save-|entry\.edit|entry\.save|saveDraft|setEditing/)
  })

  it('keeps Submit disabled until both values are filled, and shows no hint under the row', () => {
    assert.match(source, /disabled=\{busy \|\| needsBoth\}/)
    assert.doesNotMatch(source, /entry\.bothRequired|entry-both-|entry\.submittedDone|entry-done-|setMessage/)
  })

  it('stays editable after submit so Submit again corrects the figures', () => {
    assert.doesNotMatch(source, /canEdit: false/)
    assert.match(source, /editable=\{canEdit && !busy\}/)
    assert.match(source, /submitEntry\(token, body\)/)
    assert.doesNotMatch(source, /resubmitUntil|resubmitBy|rejectReason/)
  })

  it('puts the Pending/Submitted badge on the packaging-unit line, not in a separate bar', () => {
    assert.match(source, /<ProductTitle[\s\S]*status=\{status\}[\s\S]*statusTestID=\{`entry-status-\$\{testKey\}`\}/)
  })

  it('shows no windows, deadlines or countdowns on Home or Entry', () => {
    const home = read('app/(tabs)/index.js')
    for (const text of [home, source]) {
      assert.doesNotMatch(text, /timelineSubmit|timelineApprove|timelineOffice|monthWindows|approveDeadline|entryLockDate|home\.between|canSubmit/)
    }
    assert.match(home, /submitDeadline\(month\)/)
    assert.match(home, /\{deadline \? \(/)
  })

  it('has no success or both-required copy, and no window copy', () => {
    for (const dict of [en, gu, hi]) {
      for (const key of ['submittedDone', 'bothRequired', 'resubmitBy', 'resubmitClosed', 'alreadyApproved', 'edit', 'save', 'saved']) {
        assert.equal(dict.entry[key], undefined, key)
      }
      assert.deepEqual(Object.keys(dict.status).sort(), ['pending', 'submitted'])
    }
  })

  it('keeps only a compact server-error line under the row after a failed submit', () => {
    assert.match(source, /setError\(entryErrorText\(err, t\)\)/)
    assert.match(source, /testID=\{`entry-error-\$\{testKey\}`\}/)
    assert.match(source, /size="xs" color=\{colors\.dangerText\}/)
  })
})
