import assert from 'node:assert/strict'
import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { describe, it } from 'node:test'
import { fileURLToPath } from 'node:url'
import { palettes } from './tokens.js'

const ROOT = fileURLToPath(new URL('../../', import.meta.url))

function sources(dir = ROOT, out = []) {
  for (const name of readdirSync(dir)) {
    if (name === 'node_modules' || name.startsWith('.')) continue
    const path = join(dir, name)
    if (statSync(path).isDirectory()) sources(path, out)
    else if (name.endsWith('.js') && !name.endsWith('.test.js')) {
      out.push({ rel: path.slice(ROOT.length).replace(/\\/g, '/'), text: readFileSync(path, 'utf8') })
    }
  }
  return out
}

describe('one card colour, the same as the Home boxes', () => {
  it('the card token is the Home box colour (surface) in light and dark', () => {
    assert.equal(palettes.light.card, palettes.light.surface)
    assert.equal(palettes.dark.card, palettes.dark.surface)
    assert.equal(palettes.light.cardBorder, palettes.light.border)
    assert.equal(palettes.dark.cardBorder, palettes.dark.border)
    assert.notEqual(palettes.light.card, palettes.light.primary50)
    assert.notEqual(palettes.dark.card, palettes.dark.background)
  })

  it('the Card component uses that token, not a platform glass or a teal tint', () => {
    const ui = sources().find((file) => file.rel === 'src/components/ui.js').text
    assert.match(ui, /backgroundColor: colors\.card/)
    assert.match(ui, /borderColor: colors\.cardBorder/)
    assert.doesNotMatch(ui, /Card[\s\S]{0,200}backgroundColor: colors\.primary50/)
    assert.doesNotMatch(ui, /backgroundColor: Platform\.OS === 'web' \? colors\.glass : colors\.surface/)
  })

  it('no screen or component paints a Card a different colour', () => {
    const hits = []
    for (const { rel, text } of sources()) {
      if (!rel.startsWith('app/') && !rel.startsWith('src/components/')) continue
      // Only the Card opening tag (style prop), not a child View inside the card.
      const pattern = /<Card\b([^>]*?)>/g
      for (const match of text.matchAll(pattern)) {
        const painted = [...match[1].matchAll(/backgroundColor:\s*([^,}\n]+)/g)]
        for (const tone of painted) {
          const value = tone[1].trim()
          if (value === 'colors.card') continue
          hits.push(`${rel}: ${value}`)
        }
      }
    }
    assert.deepEqual(hits, [])
  })
})
