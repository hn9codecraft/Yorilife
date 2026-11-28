import { test } from 'node:test'
import assert from 'node:assert/strict'
import { isAllSelected, multiSelectLabel, nextMultiSelectValues } from './multiSelect.js'

const ids = ['1', '2', '3']

test('All selects every option and stays all when clicked again', () => {
  assert.deepEqual(nextMultiSelectValues(['1'], 'all', ids, { allOption: true }), ['1', '2', '3'])
  assert.deepEqual(nextMultiSelectValues(['1', '2', '3'], 'all', ids, { allOption: true }), ['1', '2', '3'])
})

test('from All, clicking a name keeps only that option; later clicks toggle; last uncheck snaps back to All', () => {
  assert.deepEqual(nextMultiSelectValues(['1', '2', '3'], '2', ids, { allOption: true }), ['2'])
  assert.deepEqual(nextMultiSelectValues(['2'], '1', ids, { allOption: true }), ['2', '1'])
  assert.deepEqual(nextMultiSelectValues(['1', '3'], '3', ids, { allOption: true }), ['1'])
  assert.deepEqual(nextMultiSelectValues(['1'], '1', ids, { allOption: true }), ['1', '2', '3'])
  assert.deepEqual(nextMultiSelectValues(['1'], '1', ids, { allOption: false }), [])
})

test('isAllSelected and the closed-control label', () => {
  const options = [
    { value: 1, label: 'Ambica Medical' },
    { value: 2, label: 'Shree Pharma' },
  ]
  assert.equal(isAllSelected(['1', '2'], [1, 2]), true)
  assert.equal(isAllSelected(['1'], [1, 2]), false)
  assert.equal(isAllSelected([], [1, 2]), false)
  assert.equal(
    multiSelectLabel(['1', '2'], options, { allOption: true, allLabel: 'All stockists' }),
    'All stockists',
  )
  assert.equal(multiSelectLabel(['1'], options, { allOption: true, allLabel: 'All stockists' }), 'Ambica Medical')
  assert.equal(
    multiSelectLabel(['1', '2'], options, { allOption: false, countLabel: (count) => `${count} stockists` }),
    '2 stockists',
  )
  assert.equal(multiSelectLabel([], options, { allOption: false }), '')
})
