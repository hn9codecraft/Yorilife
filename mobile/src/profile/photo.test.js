import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { PHOTO_MAX_BYTES, photoRejection } from './photo.js'

describe('profile photo', () => {
  it('accepts a JPEG under 5 MB', () => {
    assert.equal(photoRejection({ mimeType: 'image/jpeg', fileSize: 1200 }), null)
    assert.equal(photoRejection({ mimeType: 'image/png', fileName: 'face.png', fileSize: PHOTO_MAX_BYTES }), null)
  })

  it('rejects other types and files over 5 MB before upload', () => {
    assert.equal(photoRejection({ mimeType: 'image/gif', fileName: 'face.gif', fileSize: 100 }), 'type')
    assert.equal(photoRejection({ mimeType: 'image/jpeg', fileSize: PHOTO_MAX_BYTES + 1 }), 'size')
    assert.equal(photoRejection({ fileName: 'notes.pdf' }), 'type')
  })
})
