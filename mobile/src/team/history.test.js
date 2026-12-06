import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import en from '../i18n/en.js'
import gu from '../i18n/gu.js'
import hi from '../i18n/hi.js'

const read = (file) => readFileSync(new URL(`../../${file}`, import.meta.url), 'utf8')

describe('status history pop-up is removed', () => {
  it('the team member page has no history sheet and badges cannot be pressed', () => {
    const source = read('app/(tabs)/team/[id].js')
    assert.doesNotMatch(source, /history|HistorySheet|Modal|team\/history\.js/i)
    const layout = read('src/components/entryLayout.js')
    assert.doesNotMatch(layout, /history|BadgeSegment\(\{[^}]*onPress|StatusBar\(\{[^}]*onPress/)
  })

  it('history copy is gone in all three languages', () => {
    for (const dict of [en, gu, hi]) {
      for (const key of Object.keys(dict.team)) {
        assert.doesNotMatch(key, /^history/, key)
      }
    }
  })
})
