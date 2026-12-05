import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { cardComments } from './comments.js'

describe('ProductCard comments', () => {
  it('shows a new manager comment when the products refresh keeps the same status', () => {
    const before = {
      id: 7,
      entry: { id: 9, status: 'submitted' },
      comments: [],
    }
    const after = {
      id: 7,
      entry: { id: 9, status: 'submitted' },
      comments: [{ id: 4, authorName: 'Kiran Patel', body: 'Please check the closing stock once more.' }],
    }
    assert.equal(before.entry.id, after.entry.id)
    assert.equal(before.entry.status, after.entry.status)
    assert.deepEqual(cardComments(before), [])
    assert.equal(cardComments(after)[0].body, 'Please check the closing stock once more.')
    assert.equal(cardComments(after)[0].authorName, 'Kiran Patel')
  })

  it('ProductCard renders the payload comments instead of waiting for a status change', () => {
    const source = readFileSync(new URL('../../app/(tabs)/entry.js', import.meta.url), 'utf8')
    assert.match(source, /cardComments\(product/)
    assert.doesNotMatch(source, /loadComments\(entry\?\.id\)[\s\S]{0,80}\}, \[entry\?\.id, entry\?\.status/)
  })
})
