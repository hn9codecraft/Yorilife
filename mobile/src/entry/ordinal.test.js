import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { dayWords, ordinal } from './ordinal.js'
import en from '../i18n/en.js'
import gu from '../i18n/gu.js'
import hi from '../i18n/hi.js'

describe('deadline day wording', () => {
  it('writes month days as ordinals', () => {
    assert.equal(ordinal(5), '5th')
    assert.equal(ordinal(10), '10th')
    assert.equal(ordinal(15), '15th')
    assert.equal(ordinal(1), '1st')
    assert.equal(ordinal(2), '2nd')
    assert.equal(ordinal(3), '3rd')
    assert.equal(ordinal(11), '11th')
    assert.equal(ordinal(22), '22nd')
    assert.deepEqual(dayWords(5), { day: 5, ordinal: '5th' })
  })

  it('has one submit-deadline sentence and no approve or office-close timeline', () => {
    assert.equal(en.home.deadlineSubmit.replace('{{ordinal}}', '3rd'), 'Submit by 3rd of the month')
    assert.match(gu.home.deadlineSubmit, /\{\{day\}\}/)
    assert.match(hi.home.deadlineSubmit, /\{\{day\}\}/)
    for (const dict of [en, gu, hi]) {
      for (const key of ['timelineSubmit', 'timelineApprove', 'timelineOffice', 'submitBy', 'approveBy', 'lockBy', 'between', 'submitLead']) {
        assert.equal(dict.home[key], undefined, key)
      }
    }
  })
})
