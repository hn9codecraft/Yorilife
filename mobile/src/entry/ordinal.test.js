import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { dayWords, ordinal } from './ordinal.js'
import en from '../i18n/en.js'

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

  it('uses "of the month" wording, not "by day N"', () => {
    assert.equal(en.home.timelineSubmit.replace('{{ordinal}}', '5th'), 'Employees submit by 5th of the month')
    assert.equal(en.home.timelineApprove.replace('{{ordinal}}', '10th'), 'Managers approve by 10th of the month')
    assert.equal(en.home.timelineOffice.replace('{{ordinal}}', '15th'), 'Office closes by 15th of the month')
    assert.equal(en.home.submitLead, undefined)
  })
})
