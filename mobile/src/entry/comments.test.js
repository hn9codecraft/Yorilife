import assert from 'node:assert/strict'
import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { describe, it } from 'node:test'
import { fileURLToPath } from 'node:url'

const ROOT = fileURLToPath(new URL('../../', import.meta.url))

function appSources(dir = ROOT, out = []) {
  for (const name of readdirSync(dir)) {
    if (name === 'node_modules' || name.startsWith('.')) continue
    const path = join(dir, name)
    if (statSync(path).isDirectory()) appSources(path, out)
    else if (name.endsWith('.js') && !name.endsWith('.test.js')) out.push({ path, text: readFileSync(path, 'utf8') })
  }
  return out
}

describe('comments are removed from the app', () => {
  it('no app code calls the comments API or uses the comment helpers', () => {
    for (const { path, text } of appSources()) {
      // src/entry/comments.js is left on disk unused (no file is deleted).
      if (path.replace(/\\/g, '/').endsWith('/src/entry/comments.js')) continue
      assert.doesNotMatch(text, /\/comments\b/, path)
      assert.doesNotMatch(text, /\b(fetchComments|addComment|cardComments|entry\/comments\.js)\b/, path)
    }
  })

  it('Entry and the team member page show no comments section', () => {
    for (const file of ['app/(tabs)/entry.js', 'app/(tabs)/team/[id].js']) {
      const source = readFileSync(join(ROOT, file), 'utf8')
      assert.doesNotMatch(source, /comments|entry\.comments|rejectReason/, file)
    }
  })
})
