import { expect, reseed, signIn, test, USERS } from './helpers.js'

test.beforeEach(() => reseed())

const STORAGE_KEY = 'yorilife.theme'

function themeOf(page) {
  return page.evaluate(() => document.documentElement.getAttribute('data-bs-theme'))
}

function savedTheme(page) {
  return page.evaluate((key) => localStorage.getItem(key), STORAGE_KEY)
}

async function pickTheme(page, current, next) {
  const toggle = page.getByRole('button', { name: new RegExp(`^Colour theme: ${current}`) }).first()
  const item = page.getByRole('button', { name: next, exact: true })
  // The menu opens once the dropdown script is ready; retry the click until it does.
  await expect(async () => {
    if (!(await item.isVisible())) await toggle.click()
    await expect(item).toBeVisible({ timeout: 1000 })
  }).toPass()
  await item.click()
}

test('first visit opens in dark mode, even on a light device, before React loads', async ({ page }) => {
  await page.emulateMedia({ colorScheme: 'light' })
  // The served HTML is already dark, so the very first paint is dark.
  const html = await (await page.request.get('/login')).text()
  expect(html).toMatch(/<html lang="en" data-bs-theme="dark"/)

  await page.goto('/login')
  expect(await savedTheme(page)).toBeNull()
  expect(await themeOf(page)).toBe('dark')
  await expect(page.locator('html')).toHaveAttribute('data-theme-preference', 'dark')
  await expect(page.getByRole('button', { name: /^Colour theme: Dark/ }).first()).toBeVisible()
})

test('the header choice is remembered and used on every later visit', async ({ page }) => {
  await page.emulateMedia({ colorScheme: 'light' })
  await page.goto('/login')
  await pickTheme(page, 'Dark', 'Light')
  expect(await themeOf(page)).toBe('light')
  expect(await savedTheme(page)).toBe('light')
  await page.reload()
  expect(await themeOf(page)).toBe('light')

  await signIn(page, USERS.admin)
  await expect(page).toHaveURL('/dashboard')
  expect(await themeOf(page)).toBe('light')

  await pickTheme(page, 'Light', 'Dark')
  expect(await themeOf(page)).toBe('dark')
  expect(await savedTheme(page)).toBe('dark')
  await page.reload()
  expect(await themeOf(page)).toBe('dark')

  // "System" is still offered and follows the device.
  await pickTheme(page, 'Dark', 'System')
  expect(await savedTheme(page)).toBe('system')
  expect(await themeOf(page)).toBe('light')
})
