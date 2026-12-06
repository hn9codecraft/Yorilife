import assert from 'node:assert/strict'
import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { describe, it } from 'node:test'
import { fileURLToPath } from 'node:url'
import en from './en.js'
import gu from './gu.js'
import hi from './hi.js'
import { KNOWN_TYPES } from '../notifications/copy.js'

const ROOT = fileURLToPath(new URL('../../', import.meta.url))

function sources(dir = ROOT, out = []) {
  for (const name of readdirSync(dir)) {
    if (name === 'node_modules' || name.startsWith('.')) continue
    const path = join(dir, name)
    if (statSync(path).isDirectory()) sources(path, out)
    else if (name.endsWith('.js') && !name.endsWith('.test.js')) {
      const rel = path.slice(ROOT.length).replace(/\\/g, '/')
      // These three files are fully unused (left on disk, not deleted); their keys are already removed.
      const unusedFiles = ['src/team/approval.js', 'src/team/history.js', 'src/entry/comments.js']
      if (!rel.startsWith('src/i18n/') && !unusedFiles.includes(rel)) out.push({ rel, text: readFileSync(path, 'utf8') })
    }
  }
  return out
}

function leaves(tree, prefix = '') {
  return Object.entries(tree).flatMap(([key, value]) => {
    const path = prefix ? `${prefix}.${key}` : key
    return value && typeof value === 'object' ? leaves(value, path) : [[path, value]]
  })
}

const KEYS = leaves(en).map(([path]) => path)
const CODE = sources()
const ALL_TEXT = CODE.map((file) => file.text).join('\n')
const SECTIONS = new Set(Object.keys(en))

/** Every 'section.key' string literal in app code (static t('…') calls, ERROR_KEYS values, labelKey, route keys). */
function literalKeys() {
  const found = new Set()
  for (const match of ALL_TEXT.matchAll(/['"`]([a-zA-Z]+\.[A-Za-z_0-9]+)['"`]/g)) {
    if (SECTIONS.has(match[1].split('.')[0])) found.add(match[1])
  }
  return found
}

/** Keys reached through a template string such as t(`status.${key}`); each is checked below. */
const DYNAMIC = [
  ...['pending', 'submitted'].map((k) => `status.${k}`),
  ...['en', 'gu', 'hi'].map((k) => `language.${k}`),
  ...['nativeEn', 'nativeGu', 'nativeHi'].map((k) => `language.${k}`),
  ...['Entries', 'Announcements', 'Profile', 'Account'].map((k) => `profile.push${k}`),
  ...[...KNOWN_TYPES].map((type) => `notify.${type}`),
]

/** Present in the dictionaries but not used by any screen today; these were already dormant before the
 *  approval flow was removed (generic labels and the hidden rates line). Nothing from removed features belongs here. */
const DORMANT = [
  'common.continue', 'common.submit', 'common.loading', 'common.ok',
  'bonus.team',
  'entry.title', 'entry.ptr', 'entry.netRate',
  'profile.title', 'profile.code', 'profile.designation',
]

describe('translations match the code', () => {
  it('every key used in code exists in English, Gujarati and Hindi', () => {
    const missing = [...literalKeys(), ...DYNAMIC].filter((key) => !KEYS.includes(key))
    assert.deepEqual(missing, [])
  })

  it('no key is left over from a removed feature', () => {
    const used = new Set([...literalKeys(), ...DYNAMIC])
    const unused = KEYS.filter((key) => key !== 'appName' && !used.has(key) && !DORMANT.includes(key))
    assert.deepEqual(unused, [])
    for (const key of DORMANT) assert.ok(KEYS.includes(key), `${key} is listed as dormant but not in the dictionary`)
  })

  it('has no key from the approval, history, comment, window or escalation flows', () => {
    const banned = /approve|reject|history|comment|escalat|reminder|window|resubmit|timeline|lockBy|approveBy|submitBy|missed|office_edit|entry_submitted|month_lock/i
    const hits = KEYS.filter((key) => banned.test(key.split('.').slice(-1)[0]) || banned.test(key))
    // profile_change_approved / _rejected are about profile requests, which still exist.
    assert.deepEqual(hits.filter((key) => !key.startsWith('notify.profile_change_')), [])
  })

  it('Gujarati and Hindi have script text, not English, for every key', () => {
    const SAME_AS_ENGLISH = ['appName', 'language.nativeEn', 'language.nativeGu', 'language.nativeHi', 'entry.mrp', 'entry.ptr', 'entry.pts']
    for (const [name, dict, script] of [['gu', gu, /[\u0A80-\u0AFF]/], ['hi', hi, /[\u0900-\u097F]/]]) {
      const own = Object.fromEntries(leaves(dict))
      for (const [key, english] of leaves(en)) {
        if (SAME_AS_ENGLISH.includes(key)) continue
        assert.ok(script.test(own[key]), `${name}.${key} has no ${name} text`)
        assert.notEqual(own[key], english, `${name}.${key} is still English`)
      }
    }
  })

  it('uses the same {{placeholders}} in every language', () => {
    const names = (text) => [...String(text).matchAll(/\{\{(\w+)\}\}/g)].map((m) => m[1]).sort().join(',')
    const own = (dict) => Object.fromEntries(leaves(dict))
    for (const dict of [gu, hi]) {
      const table = own(dict)
      for (const [key, english] of leaves(en)) {
        // The deadline sentence is the one copy where English says {{ordinal}} (3rd) and gu/hi say {{day}} (3).
        if (key === 'home.deadlineSubmit') {
          assert.equal(names(english), 'ordinal')
          assert.equal(names(table[key]), 'day')
          continue
        }
        assert.equal(names(table[key]), names(english), key)
      }
    }
  })

  it('every {{placeholder}} the Super Admin edit sentence needs is filled by notificationCopy', async () => {
    const { notificationCopy } = await import('../notifications/copy.js')
    const copy = notificationCopy({ type: 'entry_edited_by_admin', payload: { productName: 'P', new: { secQty: 1 } } })
    for (const dict of [en, gu, hi]) {
      for (const [, name] of dict.notify[copy.key.replace('notify.', '')].matchAll(/\{\{(\w+)\}\}/g)) {
        assert.ok(name in copy.values, name)
      }
    }
  })
})
