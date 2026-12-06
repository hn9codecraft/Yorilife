import { mkdirSync } from 'node:fs'
import { USERS, expect, reseed, signIn, test } from './helpers.js'
import { execFileSync } from 'node:child_process'
import { resolve } from 'node:path'

const SHOTS = '/opt/cursor/artifacts/phase2'

function seedAppAdmin() {
  execFileSync(process.env.PHP_BIN ?? 'php', [resolve(import.meta.dirname, '../../backend/tests/e2e-seed-app-admin.php')], {
    env: process.env,
    stdio: 'pipe',
  })
}

async function setTheme(page, theme) {
  await page.evaluate((value) => {
    localStorage.setItem('yorilife.theme', value)
    document.documentElement.setAttribute('data-bs-theme', value)
    document.documentElement.setAttribute('data-theme-preference', value)
    document.documentElement.style.colorScheme = value
  }, theme)
}

test.use({ testToday: '2026-12-08' })
test.beforeAll(() => {
  mkdirSync(SHOTS, { recursive: true })
  reseed()
  seedAppAdmin()
})

test('the detail screen shows Pending or Submitted with no approve or reject', async ({ page }) => {
  await page.addInitScript(() => {
    localStorage.setItem('yorilife.sidebarCollapsed', 'false')
    localStorage.setItem('yorilife.theme', 'light')
  })
  await signIn(page, USERS.owner)
  await expect(page).toHaveURL('/dashboard')
  await page.goto('/app-administration/approvals')
  await expect(page.locator('h1.page-header__title')).toHaveText('App Approvals')
  await expect(page.getByText('Neha Desai')).toBeVisible()
  await page.setViewportSize({ width: 1280, height: 900 })
  await setTheme(page, 'light')
  await page.screenshot({ path: `${SHOTS}/approvals-queue-1280-light.png` })
  await setTheme(page, 'dark')
  await page.screenshot({ path: `${SHOTS}/approvals-queue-1280-dark.png` })
  await page.setViewportSize({ width: 1024, height: 900 })
  await setTheme(page, 'light')
  await page.screenshot({ path: `${SHOTS}/approvals-queue-1024-light.png` })
  await setTheme(page, 'dark')
  await page.screenshot({ path: `${SHOTS}/approvals-queue-1024-dark.png` })

  await setTheme(page, 'light')
  await page.setViewportSize({ width: 1280, height: 900 })
  await page.getByRole('button', { name: /^View Neha Desai/ }).click()
  await expect(page).toHaveURL('/app-administration/approvals')
  const dialog = page.locator('.modal.show')
  await expect(dialog.getByRole('columnheader', { name: 'Status' }).first()).toBeVisible()
  await expect(dialog.getByRole('columnheader', { name: 'Sec. sales' })).toHaveCount(0)
  // Older approved and rejected rows also read as Submitted; only two badges exist.
  await expect(dialog.locator('.status-badge', { hasText: 'Submitted' }).first()).toBeVisible()
  await expect(dialog.locator('.status-badge', { hasText: 'Approved' })).toHaveCount(0)
  await expect(dialog.locator('.status-badge', { hasText: 'Rejected' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Approve', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Reject', exact: true })).toHaveCount(0)
  await page.screenshot({ path: `${SHOTS}/approvals-detail-1280-light.png` })
  await setTheme(page, 'dark')
  await page.screenshot({ path: `${SHOTS}/approvals-detail-1280-dark.png` })
})
