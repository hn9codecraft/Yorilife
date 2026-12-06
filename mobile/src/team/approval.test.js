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

describe('approve / reject is removed from the app', () => {
  it('the API module has no approval, comment or draft-save calls', () => {
    const api = readFileSync(join(ROOT, 'src/api/app.js'), 'utf8')
    for (const name of ['approveEntry', 'rejectEntry', 'bulkApproveEntries', 'addComment', 'fetchComments', 'saveDraft']) {
      assert.doesNotMatch(api, new RegExp(`\\b${name}\\b`), name)
    }
    assert.match(api, /export function submitEntry\(/)
    assert.match(api, /export function fetchTeamMember\(/)
  })

  it('no app code calls the approve, reject or bulk-approve endpoints or reads the removed fields', () => {
    for (const { path, text } of appSources()) {
      if (path.replace(/\\/g, '/').endsWith('/src/team/approval.js')) continue
      assert.doesNotMatch(text, /\/approve\b|\/reject\b|bulk-approve/, path)
      assert.doesNotMatch(text, /\b(canApprove|canReject|disabledCode|disabledReason|approveWindow|approvalView|approvableEntryIds|rejectReasonValid|team\/approval\.js)\b/, path)
    }
  })

  it('the team member page is read-only: no buttons, reason box or Approve All', () => {
    const source = readFileSync(join(ROOT, 'app/(tabs)/team/[id].js'), 'utf8')
    assert.doesNotMatch(source, /ActionBar|ActionSegment|AppButton|team\.approve|team\.reject|Alert|StatusBar/)
    assert.match(source, /status=\{view\.status\}/)
    assert.match(source, /statusTestID=\{`team-status-\$\{key\}`\}/)
  })
})
