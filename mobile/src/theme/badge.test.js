import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { BADGE_WEIGHT, statusTone } from './badge.js'
import { palettes } from './tokens.js'

const ALARM = ['warning', 'warningBg', 'warningText', 'danger', 'dangerBg', 'dangerText', 'success', 'info']

describe('quiet Pending / Submitted badges', () => {
  it('uses a medium weight, not bold or semibold', () => {
    assert.equal(BADGE_WEIGHT, 'medium')
    assert.notEqual(BADGE_WEIGHT, 'semibold')
    assert.notEqual(BADGE_WEIGHT, 'bold')
  })

  it('gives Pending a muted grey tint, never a warning or danger colour, in light and dark', () => {
    for (const [mode, colors] of [['light', palettes.light], ['dark', palettes.dark]]) {
      const { key, tone } = statusTone(colors, 'pending')
      assert.equal(key, 'pending', mode)
      assert.equal(tone.bg, colors.badgePendingBg)
      assert.equal(tone.fg, colors.badgePendingFg)
      assert.equal(tone.border, colors.badgePendingBorder)
      assert.equal(tone.bg, colors.surfaceMuted)
      assert.equal(tone.fg, colors.textMuted)
      for (const name of ALARM) {
        assert.notEqual(tone.bg, colors[name], `${mode} pending bg is ${name}`)
        assert.notEqual(tone.fg, colors[name], `${mode} pending fg is ${name}`)
        assert.notEqual(tone.border, colors[name], `${mode} pending border is ${name}`)
      }
    }
  })

  it('gives Submitted a soft primary tint, readable in both modes, not a strong info or success colour', () => {
    for (const [mode, colors] of [['light', palettes.light], ['dark', palettes.dark]]) {
      const { key, tone } = statusTone(colors, 'submitted')
      assert.equal(key, 'submitted', mode)
      assert.equal(tone.bg, colors.primary50)
      assert.equal(tone.fg, colors.primary)
      assert.notEqual(tone.bg, colors.infoBg)
      assert.notEqual(tone.fg, colors.infoText)
      assert.notEqual(tone.bg, colors.successBg)
    }
  })
})
