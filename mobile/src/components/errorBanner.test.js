import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { errorBannerModel } from './errorBanner.js'

describe('ErrorBanner', () => {
  it('renders the message in a row so the text keeps its height', () => {
    const model = errorBannerModel('The email or password is incorrect.')
    assert.equal(model.message, 'The email or password is incorrect.')
    assert.equal(model.containerStyle.flexDirection, 'row')
    assert.equal(model.textStyle.flexGrow, 1)
    assert.equal(model.textStyle.flex, undefined)
    assert.equal(errorBannerModel(''), null)
    assert.equal(errorBannerModel(null), null)
  })

  it('paints that message inside ErrorBanner', () => {
    const source = readFileSync(new URL('./ui.js', import.meta.url), 'utf8')
    assert.match(source, /errorBannerModel\(message\)/)
    assert.match(source, /\{model\.message\}/)
    assert.doesNotMatch(source, /style=\{\{ flex: 1 \}\}/)
  })
})
