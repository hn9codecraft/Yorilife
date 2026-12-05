import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { clockToday, testTodayHeader } from './clock.js'

describe('home clock', () => {
  const device = new Date(2026, 11, 5)

  it('uses the device date when the test variable is unset', () => {
    assert.equal(clockToday({ now: device, testToday: '', dev: true }), '2026-12-05')
    assert.equal(clockToday({ now: device, testToday: '   ', dev: true }), '2026-12-05')
  })

  it('uses EXPO_PUBLIC_TEST_TODAY only in a development bundle', () => {
    assert.equal(clockToday({ now: device, testToday: '2026-11-03', dev: true }), '2026-11-03')
    assert.equal(clockToday({ now: device, testToday: '2026-11-03', dev: false }), '2026-12-05')
    assert.equal(testTodayHeader('2026-11-03', true), '2026-11-03')
    assert.equal(testTodayHeader('2026-11-03', false), '')
  })
})
