import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { DEFAULT_THEME_PREFERENCE, THEME_STORAGE_KEY, readThemePreference, resolveTheme } from './theme.js'

test('a missing or unknown preference opens in dark mode', () => {
  assert.equal(DEFAULT_THEME_PREFERENCE, 'dark')
  assert.equal(readThemePreference(null), 'dark')
  assert.equal(readThemePreference(undefined), 'dark')
  assert.equal(readThemePreference(''), 'dark')
  assert.equal(readThemePreference('blue'), 'dark')
  // Dark by default even on a device set to light.
  assert.equal(resolveTheme(readThemePreference(null), false), 'dark')
})

test('a saved choice is kept, including light and system', () => {
  assert.equal(readThemePreference('light'), 'light')
  assert.equal(readThemePreference('dark'), 'dark')
  assert.equal(readThemePreference('system'), 'system')
  assert.equal(resolveTheme('light', true), 'light')
  assert.equal(resolveTheme('dark', false), 'dark')
  assert.equal(resolveTheme('system', true), 'dark')
  assert.equal(resolveTheme('system', false), 'light')
})

test('the first-paint script in index.html uses the same key and default', () => {
  const html = readFileSync(new URL('../../index.html', import.meta.url), 'utf8')
  assert.match(html, /<html lang="en" data-bs-theme="dark"/)
  assert.ok(html.includes(`localStorage.getItem('${THEME_STORAGE_KEY}')`))
  assert.ok(html.includes(`? stored : '${DEFAULT_THEME_PREFERENCE}'`))
})
