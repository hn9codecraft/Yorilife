import { execFileSync } from 'node:child_process'
import { resolve } from 'node:path'
import { USERS, expect, reseed, signIn, test } from './helpers.js'

const SHOTS = 'C:/Users/shubh/yorilife-shots'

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
    document.querySelectorAll('.dropdown-menu.show').forEach((menu) => menu.classList.remove('show'))
  }, theme)
}

async function expandSidebar(page) {
  await page.evaluate(() => localStorage.setItem('yorilife.sidebarCollapsed', 'false'))
  const expand = page.getByRole('button', { name: 'Expand sidebar' })
  if (await expand.count() && await expand.isVisible()) {
    await expand.click()
  }
}

/**
 * Capture the current page without Playwright fullPage stitching, which drops a
 * `position: fixed` sidebar on tall pages and can paint the brand over the search field.
 * The viewport is grown to the document height so one shot covers the page.
 */
async function shot(page, name, width, theme) {
  await page.setViewportSize({ width, height: 900 })
  if (width >= 992) await expandSidebar(page)
  await setTheme(page, theme)
  const height = await page.evaluate(() => Math.ceil(Math.max(
    document.documentElement.scrollHeight,
    document.body.scrollHeight,
    document.documentElement.offsetHeight,
    900,
  )))
  await page.setViewportSize({ width, height: Math.min(Math.max(height, 900), 5000) })
  await page.waitForTimeout(250)
  await page.screenshot({ path: `${SHOTS}/${name}`, fullPage: false })
}

test.use({ testToday: '2026-12-08' })
test.beforeAll(() => {
  reseed()
  seedAppAdmin()
})

async function prepare(page, email) {
  await page.addInitScript(() => {
    localStorage.setItem('yorilife.sidebarCollapsed', 'false')
  })
  await signIn(page, email)
  await expect(page).toHaveURL('/dashboard')
}

test.describe('office screens as admin', () => {
test.beforeEach(async ({ page }) => {
  await prepare(page, USERS.admin)
})

test('App Administration group lists the three office screens and redirects to approvals', async ({ page }) => {
  await expect(page).toHaveURL('/dashboard')
  const appAdmin = page.locator('.sidebar-nav > li', { has: page.locator(':scope > button .sidebar-group__label', { hasText: 'App Administration' }) })
  await appAdmin.locator(':scope > button').click()
  await expect(appAdmin.locator('.sidebar-link')).toHaveText(['App Approvals', 'App Requests', 'App Users'])
  await page.goto('/app-administration')
  await expect(page).toHaveURL('/app-administration/approvals')
  await expect(page.locator('h1.page-header__title')).toHaveText('App Approvals')
})

test('approval queue, detail, profile requests, resets and app users show realistic data', async ({ page }) => {
  await page.goto('/app-administration/approvals')
  await expect(page.locator('h1.page-header__title')).toHaveText('App Approvals')
  await expect(page.getByText('Neha Desai')).toBeVisible()
  // One screen: no count cards; Submitted and Pending product counts are columns on each row.
  await expect(page.locator('.stat-card')).toHaveCount(0)
  await expect(page.getByRole('columnheader', { name: 'Submitted' })).toBeVisible()
  await expect(page.getByRole('columnheader', { name: 'Pending' })).toBeVisible()
  await expect(page.getByRole('columnheader', { name: 'Progress' })).toHaveCount(0)
  await expect(page.getByRole('columnheader', { name: 'Manager' })).toHaveCount(0)
  await expect(page.getByRole('columnheader', { name: 'Stockists' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: /^View Neha Desai/ })).toBeVisible()
  await shot(page, 'ye25c-approvals-1280-light.png', 1280, 'light')
  await shot(page, 'ye25b-approvals-1280-dark.png', 1280, 'dark')
  await shot(page, 'ye25b-approvals-1024-light.png', 1024, 'light')
  await shot(page, 'ye25b-approvals-1024-dark.png', 1024, 'dark')

  await page.getByRole('button', { name: /^View Neha Desai/ }).click()
  // The detail opens in a large pop-up (stockist tabs when there are several); the page does not change.
  await expect(page).toHaveURL('/app-administration/approvals')
  const dialog = page.locator('.modal.show')
  await expect(dialog.locator('.modal-title')).toContainText('Neha Desai')
  await expect(dialog.getByText('Jay Medico').first()).toBeVisible()
  await expect(dialog.getByText('Yori Tablet').first()).toBeVisible()
  await expect(dialog.getByRole('columnheader', { name: 'Sec. Qty' }).first()).toBeVisible()
  await expect(dialog.getByRole('columnheader', { name: 'Closing' }).first()).toBeVisible()
  await expect(dialog.getByRole('columnheader', { name: 'Status' }).first()).toBeVisible()
  await expect(dialog.getByRole('columnheader', { name: 'Sec. sales' })).toHaveCount(0)
  await expect(dialog.getByRole('columnheader', { name: 'Cl. value' })).toHaveCount(0)
  await expect(dialog.locator('.stat-card')).toHaveCount(0)
  // No approve, reject or history: the status is a plain badge.
  await expect(page.getByRole('button', { name: 'Approve', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Reject', exact: true })).toHaveCount(0)
  await expect(page.locator('td button', { hasText: 'Submitted' })).toHaveCount(0)
  await expect(page.locator('td').filter({ hasText: /\d\.\.\d/ })).toHaveCount(0)
  const appAdmin = page.locator('.sidebar-nav > li', { has: page.locator(':scope > button .sidebar-group__label', { hasText: 'App Administration' }) })
  await expect(appAdmin).toHaveClass(/is-open/)
  await expect(appAdmin).toHaveClass(/is-active/)
  await expect(appAdmin.getByRole('link', { name: 'App Approvals' })).toHaveClass(/active/)
  await shot(page, 'ye25c-detail-1280-light.png', 1280, 'light')
  await shot(page, 'ye25c-detail-1280-dark.png', 1280, 'dark')
  await shot(page, 'ye25c-detail-1024-light.png', 1024, 'light')
  await shot(page, 'ye25c-detail-1024-dark.png', 1024, 'dark')

  await page.goto('/app-administration/profile-requests')
  await expect(page).toHaveURL('/app-administration/requests')
  await expect(page.locator('h1.page-header__title')).toHaveText('App Requests')
  await expect(page.getByRole('radio', { name: /Profile Requests/ })).toBeChecked()
  await expect(page.getByText('Neha Desai')).toBeVisible()
  await expect(page.getByText('9876543210')).toBeVisible()
  await shot(page, 'ye25b-profile-1280-light.png', 1280, 'light')
  await shot(page, 'ye25b-profile-1280-dark.png', 1280, 'dark')
  await shot(page, 'ye25b-profile-1024-light.png', 1024, 'light')
  await shot(page, 'ye25b-profile-1024-dark.png', 1024, 'dark')
  await page.setViewportSize({ width: 1280, height: 900 })
  await expandSidebar(page)
  await setTheme(page, 'light')
  await page.getByRole('combobox', { name: 'Status' }).click()
  await expect(page.getByRole('listbox')).toBeVisible()
  await shot(page, 'ye25b-profile-1280-light-filters.png', 1280, 'light')
  await page.keyboard.press('Escape')

  await page.goto('/app-administration/password-resets')
  await expect(page).toHaveURL('/app-administration/requests?type=password')
  await expect(page.locator('h1.page-header__title')).toHaveText('App Requests')
  await expect(page.getByRole('radio', { name: /Password Resets/ })).toBeChecked()
  await expect(page.getByText('amit.shah@example.test')).toBeVisible()
  await shot(page, 'ye25b-resets-1280-light.png', 1280, 'light')
  await shot(page, 'ye25b-resets-1280-dark.png', 1280, 'dark')
  await shot(page, 'ye25b-resets-1024-light.png', 1024, 'light')
  await shot(page, 'ye25b-resets-1024-dark.png', 1024, 'dark')

  await page.goto('/app-administration/app-users')
  await expect(page.locator('h1.page-header__title')).toHaveText('App Users')
  await expect(page.getByText('Neha Desai')).toBeVisible()
  await expect(page.getByText('Must change password').first()).toBeVisible()
  await expect(page.getByText('Stored').first()).toBeVisible()
  await shot(page, 'ye25b-users-1280-light.png', 1280, 'light')
  await shot(page, 'ye25b-users-1280-dark.png', 1280, 'dark')
  await shot(page, 'ye25b-users-1024-light.png', 1024, 'light')
  await shot(page, 'ye25b-users-1024-dark.png', 1024, 'dark')
})

}) // office screens as admin

test.describe('super admin one-time password', () => {
test.beforeEach(async ({ page }) => {
  await prepare(page, USERS.owner)
})

test('super admin can reveal a stored one-time password', async ({ page }) => {
  await page.goto('/app-administration/app-users')
  await expect(page.locator('h1.page-header__title')).toHaveText('App Users')
  const reveal = page.getByRole('button', { name: /Reveal one-time password/ }).first()
  await expect(reveal).toBeVisible()
  await expect(page.getByLabel('One-time password').first()).toHaveText(/^[•]+$/)
  await shot(page, 'ye25b-users-otp-masked-1280-light.png', 1280, 'light')
  await shot(page, 'ye25b-users-otp-masked-1280-dark.png', 1280, 'dark')
  await reveal.click()
  await expect(page.getByRole('button', { name: /Hide one-time password/ }).first()).toBeVisible()
  await expect(page.getByRole('button', { name: /Copy one-time password/ }).first()).toBeVisible()
  await expect(page.getByLabel('One-time password').first()).not.toHaveText(/^[•]+$/)
  await shot(page, 'ye25b-users-otp-revealed-1280-light.png', 1280, 'light')
  await shot(page, 'ye25b-users-otp-revealed-1280-dark.png', 1280, 'dark')
})
}) // super admin one-time password
