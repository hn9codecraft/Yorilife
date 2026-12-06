import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { titleCase } from './titleCase.js'

describe('button title case', () => {
  it('capitalises each Latin word and leaves other scripts', () => {
    assert.equal(titleCase('Open entry'), 'Open Entry')
    assert.equal(titleCase('Go to entries'), 'Go To Entries')
    assert.equal(titleCase('Try again'), 'Try Again')
    assert.equal(titleCase('એન્ટ્રી પર જાઓ'), 'એન્ટ્રી પર જાઓ')
    assert.equal(titleCase('एंट्री पर जाएँ'), 'एंट्री पर जाएँ')
  })
})
