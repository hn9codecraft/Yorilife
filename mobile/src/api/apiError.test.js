import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { ApiError } from './apiError.js'

describe('ApiError', () => {
  it('keeps the server sentence on message so a banner can show it', () => {
    const error = new ApiError({
      code: 'invalid_credentials',
      message: 'The email or password is incorrect.',
      status: 401,
    })
    assert.equal(error.message, 'The email or password is incorrect.')
    assert.equal(error.code, 'invalid_credentials')
    assert.equal(error.status, 401)
    assert.equal(error instanceof Error, true)
  })

  it('uses a fallback sentence when the server sends none', () => {
    const error = new ApiError({ code: 'http_error', message: '', status: 500 })
    assert.equal(error.message, 'Something went wrong.')
  })
})
