import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { fileURLToPath } from 'node:url'
import { ICON_LABEL_GAP, iconFirstLineOffset, lineHeight, PACKAGING_FONT_SIZE } from './align.js'
import { fontSize } from './tokens.js'
import { iconSize } from './iconMap.js'

const read = (file) => readFileSync(fileURLToPath(new URL(file, import.meta.url)), 'utf8')

describe('icon and label alignment', () => {
  it('parks an icon on the first line of a multi-line label', () => {
    assert.equal(iconFirstLineOffset(18, 20), 1)
    assert.equal(iconFirstLineOffset(16, 16), 0)
    assert.equal(iconFirstLineOffset(22, 16), 0)
    assert.equal(iconFirstLineOffset(0, 20), 0)
    assert.equal(iconFirstLineOffset(18, null), 0)
  })

  it('uses a 6–8 dp gap between a Home box icon and its label', () => {
    assert.ok(ICON_LABEL_GAP >= 6 && ICON_LABEL_GAP <= 8)
    const home = read('../../app/(tabs)/index.js')
    assert.match(home, /statLabel: \{ flexDirection: 'row', alignItems: 'center', gap: ICON_LABEL_GAP/)
  })

  it('gives the compact badge the same fontSize as the packaging-unit text', () => {
    assert.equal(PACKAGING_FONT_SIZE, fontSize.xs)
    const layout = read('../components/entryLayout.js')
    assert.match(layout, /text: \{ fontSize: PACKAGING_FONT_SIZE/)
    assert.match(layout, /badgeText: \{ fontSize: PACKAGING_FONT_SIZE/)
    assert.equal((layout.match(/fontSize: PACKAGING_FONT_SIZE/g) || []).length >= 2, true)
    const ui = read('../components/ui.js')
    assert.match(ui, /fontSize: PACKAGING_FONT_SIZE/)
    assert.match(ui, /styles\.badgeCompact/)
  })

  it('AppText and the header share a line-height table, with no includeFontPadding', () => {
    const ui = read('../components/ui.js')
    assert.match(ui, /lineHeight: lineHeight\[size\] \|\| lineHeight\.base/)
    assert.match(ui, /includeFontPadding: false/)
    const chrome = read('./chrome.js')
    assert.match(chrome, /lineHeight: lineHeight\.lg/)
    assert.match(chrome, /includeFontPadding: false/)
    assert.equal(lineHeight.lg, 22)
    assert.ok(iconSize.toolbar <= lineHeight.lg)
  })
})
