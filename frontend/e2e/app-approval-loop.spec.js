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

test('approving a submitted product updates the status on the detail screen', async ({ page }) => {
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
  await page.getByText('Neha Desai').click()
  await expect(page).toHaveURL(/\/app-administration\/approvals\/2026-27\/\d+\/11/)
  await expect(page.getByRole('columnheader', { name: 'Status' }).first()).toBeVisible()
  await expect(page.getByRole('columnheader', { name: 'Sec. sales' })).toHaveCount(0)
  await expect(page.locator('.status-badge', { hasText: 'Submitted' })).toHaveCount(1)

  await page.getByRole('checkbox', { name: 'Select Yori Tablet', disabled: false }).check()
  await page.getByRole('button', { name: 'Approve selected' }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByText('Approved figures are written to Bonus Calc.')).toBeVisible()
  await page.screenshot({ path: `${SHOTS}/approvals-confirm-1280-light.png` })
  await dialog.getByRole('button', { name: 'Approve' }).click()

  await expect(page.locator('.status-badge', { hasText: 'Submitted' })).toHaveCount(0)
  await expect(page.locator('.status-badge', { hasText: 'Approved' })).toHaveCount(2)
  await expect(page.locator('.status-badge', { hasText: 'Rejected' })).toHaveCount(1)
  await page.screenshot({ path: `${SHOTS}/approvals-detail-approved-1280-light.png` })
  await setTheme(page, 'dark')
  await page.screenshot({ path: `${SHOTS}/approvals-detail-approved-1280-dark.png` })
  await page.setViewportSize({ width: 1024, height: 900 })
  await setTheme(page, 'light')
  await page.screenshot({ path: `${SHOTS}/approvals-detail-approved-1024-light.png` })
  await setTheme(page, 'dark')
  await page.screenshot({ path: `${SHOTS}/approvals-detail-approved-1024-dark.png` })
})
