import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { announcementId } from './route.js'

describe('announcement route id', () => {
  it('keeps a numeric id and unwraps the one-item list Expo sometimes passes', () => {
    assert.equal(announcementId('12'), '12')
    assert.equal(announcementId(['12']), '12')
  })

  it('is empty when the detail route has no id, so the screen can stop spinning', () => {
    assert.equal(announcementId(undefined), '')
    assert.equal(announcementId(''), '')
    assert.equal(announcementId('notice'), '')
    assert.equal(announcementId([]), '')
  })
})
