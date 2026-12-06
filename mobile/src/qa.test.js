import assert from 'node:assert/strict'
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { describe, it } from 'node:test'
import { fileURLToPath } from 'node:url'

const ROOT = fileURLToPath(new URL('../', import.meta.url))

function files(dir = ROOT, out = []) {
  for (const name of readdirSync(dir)) {
    if (name === 'node_modules' || name.startsWith('.')) continue
    const path = join(dir, name)
    if (statSync(path).isDirectory()) files(path, out)
    else if (name.endsWith('.js')) {
      out.push({ path, rel: path.slice(ROOT.length).replace(/\\/g, '/'), text: readFileSync(path, 'utf8') })
    }
  }
  return out
}

const ALL = files()
const APP = ALL.filter((file) => !file.rel.endsWith('.test.js'))
const text = (rel) => APP.find((file) => file.rel === rel)?.text ?? ''
const SCREENS = APP.filter((file) => file.rel.startsWith('app/') && !file.rel.endsWith('_layout.js') && !file.rel.endsWith('+html.js'))

describe('final QA: code review rules', () => {
  it('every relative import points at a file that exists', () => {
    for (const file of ALL) {
      for (const match of file.text.matchAll(/(?:from|import)\s*\(?\s*['"](\.{1,2}\/[^'"]+)['"]/g)) {
        const target = resolve(dirname(file.path), match[1])
        const found = existsSync(target) || existsSync(`${target}.js`) || existsSync(`${target}.json`)
        assert.ok(found, `${file.rel} imports ${match[1]}`)
      }
    }
  })

  it('calls none of the removed API endpoints or comment, approval and draft helpers', () => {
    for (const file of APP) {
      if (/^src\/(team\/(approval|history)|entry\/comments)\.js$/.test(file.rel)) continue
      assert.doesNotMatch(file.text, /\/comments\b|\/approve\b|\/reject\b|bulk-approve|\/history\b/, file.rel)
      assert.doesNotMatch(file.text, /\b(saveDraft|fetchComments|addComment|approveEntry|rejectEntry|bulkApproveEntries|canApprove|canReject|disabledCode|disabledReason|approveWindow)\b/, file.rel)
      assert.doesNotMatch(file.text, /entry\.comments|\.comments\b|product\.comments/, file.rel)
    }
  })

  it('only the endpoints Database confirmed are called', () => {
    const api = text('src/api/app.js') + text('src/api/auth.js')
    const calls = [...api.matchAll(/request\(\s*[`'"]([^`'"?$]*)/g)].map((m) => m[1].replace(/\/$/, ''))
    for (const path of calls) assert.match(path, /^\/api\/mobile\/v1\//, path)
    assert.match(api, /'\/api\/mobile\/v1\/entries\/submit', \{ method: 'POST'/)
    assert.doesNotMatch(api, /\/api\/mobile\/v1\/entries'/)
  })

  it('no screen turns err.message into the banner without going through errorText', () => {
    for (const file of SCREENS) {
      assert.doesNotMatch(file.text, /\.message \|\| t\('common\.network'\)/, file.rel)
    }
  })

  it('every screen that loads data signs the user out on an ended session', () => {
    for (const rel of [
      'app/(tabs)/index.js', 'app/(tabs)/entry.js', 'app/(tabs)/notifications.js', 'app/(tabs)/profile.js',
      'app/(tabs)/team/index.js', 'app/(tabs)/team/[id].js', 'app/(tabs)/bonus/index.js', 'app/(tabs)/bonus/[employeeId].js',
      'app/(tabs)/announcement/index.js', 'app/(tabs)/announcement/[id].js',
    ]) {
      assert.match(text(rel), /isAuthFailure\(/, rel)
      assert.match(text(rel), /expireAndHold\(null\)/, rel)
    }
  })

  it('has no English words in the UI outside the dictionaries', () => {
    for (const file of SCREENS.concat(APP.filter((f) => f.rel.startsWith('src/components/')))) {
      assert.doesNotMatch(file.text, />\s*[A-Z][a-z]+(?: [A-Za-z]+)*\s*</, file.rel)
      assert.doesNotMatch(file.text, /\b(?:title|label|placeholder|message)="[A-Za-z]/, file.rel)
    }
    assert.doesNotMatch(text('src/context/SessionContext.js'), /Save failed/)
  })

  it('the session-expired replay only submits, and passes the failure to the Entry card to translate', () => {
    const session = text('src/context/SessionContext.js')
    assert.match(session, /retry\.type === 'submit'\) return submitEntry\(token, retry\.body\)/)
    assert.doesNotMatch(session, /saveDraft|retry\.type === 'save'/)
    assert.equal((session.match(/failure: error/g) || []).length, 2)
    assert.match(text('app/(tabs)/entry.js'), /held\?\.failure \? entryErrorText\(held\.failure, t\)/)
    assert.match(text('app/(tabs)/entry.js'), /retry: \{ type, key: draftKey, body \}/)
  })

  it('Entry: Submit needs both values and reads canEdit and month.locked; errors are translated', () => {
    const entry = text('app/(tabs)/entry.js')
    assert.match(entry, /const canEdit = Boolean\(product\.canEdit\) && !monthLocked/)
    assert.match(entry, /submitBlockReason\(secQty, closingStock\)/)
    assert.match(entry, /setError\(entryErrorText\(err, t\)\)/)
    assert.doesNotMatch(entry, /product\.secQty|product\.closingStock/)
  })

  it('the team pages read figures only from product.entry and show only the two badges', () => {
    const summary = text('src/team/summary.js')
    assert.doesNotMatch(summary, /product\??\.secQty|product\??\.closingStock/)
    assert.doesNotMatch(text('app/(tabs)/team/index.js') + text('app/(tabs)/team/[id].js'), /approved|rejected|countApproved|countRejected/)
  })

  it('a notification tap passes who is signed in, so a manager and an employee land on different screens', () => {
    const context = text('src/context/NotificationsContext.js')
    assert.match(context, /notificationRoute\(item, \{ employeeId: viewerEmployeeId\(user\), managesTeam: Boolean\(user\?\.managesTeam\) \}\)/)
    assert.match(text('app/(tabs)/team/[id].js'), /entryFocusFromParams\(params\)/)
    assert.match(text('app/(tabs)/team/[id].js'), /productMatchesFocus\(product, stockist\.id, focus\)/)
  })

  it('the Bonus tab keeps a real href so it is not sent back to Home, and has no tab button', () => {
    assert.match(text('app/(tabs)/_layout.js'), /name="bonus"[\s\S]*?href: '\/\(tabs\)\/bonus'/)
    assert.match(text('src/components/AppTabBar.js'), /route\.name === 'bonus'/)
  })
})
