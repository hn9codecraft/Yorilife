/**
 * Captures Yorilife Team (Expo web) and the matching ERP screens from the
 * shared test database. Run only after e2e-seed.php and e2e-seed-mobile.php.
 *
 *   QA_SCREENSHOTS=1 E2E_PASSWORD=… node scripts/capture-paired-screens.mjs
 *
 * Passwords are read from the environment or the existing seed file and are
 * never printed.
 */
import { readFileSync } from 'node:fs'
import { mkdir } from 'node:fs/promises'
import { chromium } from '@playwright/test'

const APP = process.env.QA_APP_URL || 'http://127.0.0.1:8081'
const ERP = process.env.QA_ERP_URL || 'http://127.0.0.1:5173'
const OUT = process.env.QA_SHOTS || '/opt/cursor/artifacts/qa-pairs'
const TODAY = '2026-11-03'

const seed = readFileSync(new URL('../../backend/tests/e2e-seed-mobile.php', import.meta.url), 'utf8')
const constant = (name) => {
  const match = seed.match(new RegExp(`const ${name} = '([^']+)'`))
  if (!match) throw new Error(`Missing ${name} in the mobile seed.`)
  return match[1]
}
const FIRST = constant('YE26_PASSWORD')
const NEXT = constant('YE26_NEW_PASSWORD')
const OWNER = process.env.E2E_PASSWORD
if (!OWNER) throw new Error('Set E2E_PASSWORD.')

await mkdir(OUT, { recursive: true })

const browser = await chromium.launch({ channel: 'chrome', headless: true })

async function mobileContext(theme, { lockTheme = true } = {}) {
  const context = await browser.newContext({
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 2,
    extraHTTPHeaders: { 'X-Test-Today': TODAY },
  })
  await context.addInitScript(({ mode, lock }) => {
    localStorage.setItem('ylt_language', 'en')
    if (lock) localStorage.setItem('ylt_theme', mode)
  }, { mode: theme, lock: lockTheme })
  return context
}

async function erpContext(theme) {
  const context = await browser.newContext({
    viewport: { width: 1280, height: 900 },
    deviceScaleFactor: 1,
    extraHTTPHeaders: { 'X-Test-Today': TODAY },
  })
  await context.addInitScript((mode) => {
    localStorage.setItem('yorilife.theme', mode)
    localStorage.setItem('yorilife.sidebarCollapsed', 'false')
    document.documentElement.setAttribute('data-bs-theme', mode)
  }, theme)
  return context
}

async function save(page, name, { fullPage = true } = {}) {
  await page.screenshot({ path: `${OUT}/${name}.png`, fullPage })
  console.log(name)
}

async function fill(page, testId, value) {
  const field = page.getByTestId(testId)
  await field.fill(value)
}

const phone = {}

async function openApp(theme, path) {
  const context = await mobileContext(theme)
  const page = await context.newPage()
  await page.goto(`${APP}${path}`, { waitUntil: 'networkidle', timeout: 60000 })
  return { context, page }
}

// Language, login, forgot password — no session yet.
for (const theme of ['light', 'dark']) {
  const language = await openApp(theme, '/language')
  await language.page.getByTestId('language-en').first().waitFor({ timeout: 30000 })
  await save(language.page, `app-language-${theme}`)
  await language.context.close()

  const login = await openApp(theme, '/login')
  await login.page.getByTestId('login-email').waitFor()
  await fill(login.page, 'login-email', 'ye26.mobile@example.test')
  await save(login.page, `app-login-${theme}`)
  await fill(login.page, 'login-password', 'not-the-password')
  await login.page.getByTestId('login-submit').click()
  await login.page.getByTestId('error-banner').getByText('The email or password is incorrect.').waitFor({ timeout: 20000 })
  await save(login.page, `app-login-error-${theme}`)
  await login.context.close()

  const forgot = await openApp(theme, '/forgot-password')
  await forgot.page.getByTestId('forgot-submit').waitFor()
  const email = forgot.page.locator('input').first()
  await email.fill('ye26.mobile@example.test')
  await save(forgot.page, `app-forgot-password-${theme}`)
  await forgot.context.close()
}

// Forced password change in both themes, then the signed-in employee screens.
{
  const context = await mobileContext('light', { lockTheme: false })
  const page = await context.newPage()
  await page.goto(`${APP}/login`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.evaluate(() => localStorage.setItem('ylt_theme', 'light'))
  await page.reload({ waitUntil: 'networkidle' })
  await fill(page, 'login-email', 'ye26.mobile@example.test')
  await fill(page, 'login-password', FIRST)
  await page.getByTestId('login-submit').click()
  const onPassword = await page.getByTestId('password-current').waitFor({ timeout: 8000 }).then(() => true).catch(() => false)
  if (!onPassword) {
    await fill(page, 'login-password', NEXT)
    await page.getByTestId('login-submit').click()
    await page.getByTestId('tab-home').waitFor({ timeout: 20000 })
  } else {
  await fill(page, 'password-current', FIRST)
  await save(page, 'app-new-password-light')
  await page.evaluate(() => localStorage.setItem('ylt_theme', 'dark'))
  await page.reload({ waitUntil: 'networkidle' })
  await page.getByTestId('password-current').waitFor()
  await fill(page, 'password-current', FIRST)
  await save(page, 'app-new-password-dark')
  await page.evaluate(() => localStorage.setItem('ylt_theme', 'light'))
  await page.reload({ waitUntil: 'networkidle' })
  await fill(page, 'password-current', FIRST)
  await fill(page, 'password-new', NEXT)
  await fill(page, 'password-confirm', NEXT)
  await page.getByTestId('password-submit').click()
  await page.getByTestId('tab-home').waitFor({ timeout: 20000 })
  }

  for (const theme of ['light', 'dark']) {
    await page.evaluate((mode) => localStorage.setItem('ylt_theme', mode), theme)
    await page.goto(`${APP}/`, { waitUntil: 'networkidle' })
    await page.getByText('Meera Shah').first().waitFor()
    await page.getByText('(BO)').first().waitFor()
    await page.getByTestId('home-box-stockists').waitFor()
    await page.getByTestId('home-box-notifications').waitFor()
    await page.getByText('You submit entries by day 5').waitFor()
    await save(page, `app-home-${theme}`)

  await page.getByTestId('tab-entry').click()
  await page.getByTestId('screen-header').waitFor()
  const headerShot = page.getByTestId('screen-header')
  await headerShot.screenshot({ path: `${OUT}/app-header-entry-${theme}.png` })
  console.log(`app-header-entry-${theme}`)
  await page.getByTestId('stockist-YE26-STK1').waitFor()
  await page.getByTestId('entry-card-YE26-STK1-YE26-SYR').getByText('Please check the closing stock once more.').waitFor({ timeout: 20000 })
  await save(page, `app-entry-${theme}`)
  for (const [id, file] of [
    ['entry-card-YE26-STK1-YE26-TAB', 'draft'],
    ['entry-card-YE26-STK1-YE26-SYR', 'submitted'],
    ['entry-card-YE26-STK1-YE26-CAP', 'approved'],
    ['entry-card-YE26-STK2-YE26-TAB', 'rejected'],
  ]) {
    const card = page.getByTestId(id)
    await card.scrollIntoViewIfNeeded()
    await card.screenshot({ path: `${OUT}/app-entry-${file}-${theme}.png` })
    console.log(`app-entry-${file}-${theme}`)
  }

  await page.goto(`${APP}/notifications`, { waitUntil: 'networkidle' })
  await page.getByText('Notifications').first().waitFor()
  await page.getByText('Kiran Patel commented on Yori Syrup: Please check the closing stock once more.').waitFor({ timeout: 20000 })
  await save(page, `app-notifications-${theme}`)
  await page.goBack()

  await page.getByTestId('tab-announcement').click()
  await page.getByText('YE26 Submit October figures by 5 November').first().waitFor()
  await save(page, `app-announcements-${theme}`)
  await page.locator('[data-testid^="announcement-"]').first().click()
  const detail = page.getByTestId('announcement-detail')
  await detail.waitFor({ timeout: 20000 })
  await detail.getByText('Pinned', { exact: true }).waitFor()
  await detail.getByText('Please enter Sec. Qty and Closing Stock for October').waitFor()
  await save(page, `app-announcement-detail-${theme}`)
  await page.goBack()

  await page.getByTestId('tab-profile').click()
  await page.getByText('Meera Shah').first().waitFor()
  await page.getByText('BO-YE26').first().waitFor()
  await save(page, `app-profile-${theme}`)
  await page.getByText('Appearance').scrollIntoViewIfNeeded()
  await save(page, `app-appearance-${theme}`)
  await page.getByText('Office tablet').scrollIntoViewIfNeeded()
  await save(page, `app-devices-${theme}`)
  await page.getByText('Push notifications').scrollIntoViewIfNeeded()
  await save(page, `app-push-mute-${theme}`)
  }
  await context.close()
}

// Manager team, same October figures.
for (const theme of ['light', 'dark']) {
  const context = await mobileContext(theme)
  const page = await context.newPage()
  await page.goto(`${APP}/login`, { waitUntil: 'networkidle', timeout: 60000 })
  await fill(page, 'login-email', 'ye26.manager@example.test')
  await fill(page, 'login-password', FIRST)
  await page.getByTestId('login-submit').click()
  await page.getByTestId('tab-home').waitFor({ timeout: 20000 })
  await page.getByTestId('tab-home').click()
  await page.getByText('Kiran Patel').first().waitFor()
  await page.getByText('(ABM)').first().waitFor()
  await page.getByText('You approve your team by day 10').waitFor()
  await page.getByTestId('home-box-employees').waitFor()
  await page.getByTestId('home-box-teamStockists').waitFor()
  await page.getByTestId('home-box-myStockists').waitFor()
  await save(page, `app-home-manager-${theme}`)
  await page.getByTestId('tab-team').click()
  await page.getByTestId('team-member-BO-YE26').waitFor()
  await save(page, `app-team-${theme}`)
  await page.getByTestId('team-member-BO-YE26').click()
  await page.getByText('Approved', { exact: true }).waitFor()
  await save(page, `app-team-detail-${theme}`)
  await context.close()
}

// ERP, same database.
for (const theme of ['light', 'dark']) {
  const context = await erpContext(theme)
  const page = await context.newPage()
  await page.goto(`${ERP}/login`)
  await page.getByLabel('Email address').fill('e2e-owner@example.test')
  await page.getByLabel('Password', { exact: true }).fill(OWNER)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await page.waitForURL('**/dashboard')
  await page.getByRole('link', { name: 'Dashboard', exact: true }).waitFor()

  await page.goto(`${ERP}/dashboard?fy=2026-27&month=10&employee=`)
  // Employee id is filled after the options load.
  await page.getByRole('heading', { name: 'Dashboard' }).waitFor()
  const employeeBox = page.getByRole('combobox', { name: 'Employee' })
  await employeeBox.click()
  await employeeBox.fill('Meera')
  await page.getByRole('option', { name: /Meera Shah/ }).click()
  await page.getByText('Meera Shah').first().waitFor({ timeout: 15000 })
  await page.getByRole('link', { name: 'Dashboard', exact: true }).waitFor()
  await save(page, `erp-dashboard-${theme}`, { fullPage: false })

  await page.goto(`${ERP}/app-administration/approvals`)
  await page.getByText('Meera Shah').first().click()
  await page.getByText('Yori Capsule').first().waitFor()
  const approvedQty = page.getByText('5.00').first()
  await approvedQty.waitFor()
  await approvedQty.scrollIntoViewIfNeeded()
  await save(page, `erp-approvals-${theme}`, { fullPage: false })

  const bonusUrl = page.url().replace('/app-administration/approvals/', '/sales/bonus-calc/')
  await page.goto(bonusUrl)
  await page.getByText('Yori Capsule').first().waitFor()
  await page.getByText('5.00').first().waitFor()
  await page.getByText('2.00').first().waitFor()
  await save(page, `erp-bonus-calc-${theme}`, { fullPage: false })

  await page.goto(`${ERP}/announcements/list`)
  await page.getByText('YE26 Submit October figures by 5 November').first().click()
  await page.getByText('Please enter Sec. Qty and Closing Stock for October').first().waitFor()
  await save(page, `erp-announcement-${theme}`, { fullPage: false })

  await page.goto(`${ERP}/app-administration/app-users`)
  await page.getByText('ye26.mobile@example.test').waitFor()
  await save(page, `erp-app-users-${theme}`, { fullPage: false })

  await page.goto(`${ERP}/app-administration/profile-requests`)
  await page.getByText('9876543210').waitFor()
  await page.getByText('Meera Shah').first().waitFor()
  await save(page, `erp-profile-requests-${theme}`, { fullPage: false })
  await context.close()
}

await browser.close()
console.log(`Saved screenshots in ${OUT}`)
