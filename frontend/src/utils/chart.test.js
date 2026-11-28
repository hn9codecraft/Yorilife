import { test } from 'node:test'
import assert from 'node:assert/strict'
import { chartScale, formatCompact } from './chart.js'

test('chart scale rounds up to a nice maximum', () => {
  assert.deepEqual(chartScale([]), { max: 1, ticks: [0, 0.25, 0.5, 0.75, 1] })
  assert.deepEqual(chartScale(['0.00', '0']), { max: 1, ticks: [0, 0.25, 0.5, 0.75, 1] })
  assert.deepEqual(chartScale(['10', '3']), { max: 10, ticks: [0, 2.5, 5, 7.5, 10] })
  assert.deepEqual(chartScale([860]), { max: 1000, ticks: [0, 250, 500, 750, 1000] })
  assert.ok(chartScale([1234567]).max >= 1234567)
  assert.deepEqual(chartScale(['abc', null]), { max: 1, ticks: [0, 0.25, 0.5, 0.75, 1] })
})

test('compact axis labels', () => {
  assert.equal(formatCompact(null), '0')
  assert.equal(formatCompact(0), '0')
  assert.equal(formatCompact(250), '250')
})
