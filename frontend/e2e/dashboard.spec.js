import { api, chooseOption, expect, reseed, signIn, test, USERS } from './helpers.js'

test.beforeEach(() => reseed())

/** April–March label for today, e.g. 2026-27. */
function currentFinancialYear(now = new Date()) {
  const start = now.getMonth() + 1 >= 4 ? now.getFullYear() : now.getFullYear() - 1
  return `${start}-${String((start + 1) % 100).padStart(2, '0')}`
}

function card(page, label) {
  return page.getByRole('listitem').filter({ has: page.locator('.stat-card__label', { hasText: new RegExp(`^${label}$`) }) })
}

test('dashboard shows live figures, follows edits and deletes, and filters', async ({ page }) => {
  await signIn(page, USERS.admin)
  await expect(page).toHaveURL('/dashboard')
  await expect(page.locator('h1.page-header__title')).toHaveText('Dashboard')
  await expect(page.getByRole('heading', { name: 'Sales performance' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Records' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Alerts' })).toBeVisible()
  // Administration, Unassigned Stockists, Missing Bonus Entries and the Missing Bonus Months card were removed.
  await expect(page.getByRole('heading', { name: 'Administration' })).toHaveCount(0)
  await expect(page.getByText('Unassigned Stockists')).toHaveCount(0)
  await expect(page.getByText('Missing Bonus Entries')).toHaveCount(0)
  await expect(card(page, 'Missing Bonus Months')).toHaveCount(0)
  await expect(page.getByText(/Last updated/)).toBeVisible()
  await expect(card(page, 'Total Sales Qty').locator('.stat-card__number')).toHaveText('0')
  await expect(card(page, 'Total Sales Value').locator('.stat-card__number')).toHaveText('₹ 0.00')
  await expect(card(page, 'Active Stockists').locator('.stat-card__number')).toHaveText('0')
  await expect(page.getByRole('list', { name: 'Sales figures' }).locator('.stat-card')).toHaveCount(5)
  await expect(card(page, 'Products').locator('.stat-card__number')).toHaveText('0')

  const year = currentFinancialYear()
  const employee = (await api(page, 'POST', '/api/sales-employees', { firstName: 'Asha', lastName: 'Rao', employeeCode: 'EMP-1' })).employee
  const cap = (await api(page, 'POST', '/api/products', { name: 'Yori Cap', mrp: '120.00', netRate: '80.00' })).product
  const tab = (await api(page, 'POST', '/api/products', { name: 'Yori Tab', mrp: '40.00', netRate: '10.00' })).product
  const stockist = (await api(page, 'POST', '/api/stockists', { name: 'Ambica Medical', code: 'STK-1', assignedEmployeeId: employee.id })).stockist
  await api(page, 'POST', '/api/stockists', { name: 'Spare Store', code: 'STK-2' })
  await api(page, 'POST', '/api/bonus-calc/rows', { financialYear: year, employeeIds: [employee.id] })
  await api(page, 'PUT', `/api/bonus-calc/${year}/${employee.id}/4`, {
    lines: [
      { stockistId: stockist.id, productId: cap.id, openingQty: '10', newPurchaseQty: '5', productSalesQty: '4' },
      { stockistId: stockist.id, productId: tab.id, openingQty: '2', newPurchaseQty: '0', productSalesQty: '6' },
    ],
  })

  // Manual refresh picks up the new rows straight away.
  await page.getByRole('button', { name: 'Refresh' }).click()
  await expect(card(page, 'Total Sales Qty').locator('.stat-card__number')).toHaveText('10')
  await expect(card(page, 'Total Bonus').locator('.stat-card__number')).toHaveText('₹ 380.00')
  // Sales value = product sales × MRP: 4 × 120 + 6 × 40.
  await expect(card(page, 'Total Sales Value').locator('.stat-card__number')).toHaveText('₹ 720.00')
  await expect(card(page, 'Active Stockists').locator('.stat-card__number')).toHaveText('1')
  await expect(card(page, 'Products').locator('.stat-card__number')).toHaveText('2')
  await expect(card(page, 'Stockists').locator('.stat-card__number')).toHaveText('2')
  await expect(page.getByRole('table', { name: 'Top 10 products by sales quantity' }).getByText('Yori Tab')).toBeVisible()

  // A delete elsewhere shows when the tab gets focus again (no reload, no cache).
  await api(page, 'POST', `/api/products/${tab.id}/delete`, {})
  await page.waitForTimeout(5200)
  await page.evaluate(() => window.dispatchEvent(new Event('focus')))
  await expect(card(page, 'Products').locator('.stat-card__number')).toHaveText('1')
  await expect(card(page, 'Total Sales Qty').locator('.stat-card__number')).toHaveText('4')
  await expect(card(page, 'Total Sales Value').locator('.stat-card__number')).toHaveText('₹ 480.00')
  await expect(page.getByRole('table', { name: 'Top 10 products by sales quantity' }).getByText('Yori Tab')).toHaveCount(0)

  // Month filter is kept in the URL and compares with the month before.
  await chooseOption(page, 'Month', 'April')
  await expect(page).toHaveURL(/month=4/)
  await expect(page.getByText('Month: April')).toBeVisible()
  await expect(card(page, 'Total Sales Qty').locator('.stat-card__number')).toHaveText('4')
  await expect(card(page, 'Total Sales Qty')).toContainText(/vs Mar/)
  await page.getByRole('button', { name: 'Clear all' }).click()
  await expect(page).not.toHaveURL(/month=/)

  // Cards drill down to the page the figure comes from.
  await card(page, 'Stockists').click()
  await expect(page).toHaveURL('/sales-office/stockists')
})

test('sales user sees the same sections as an admin', async ({ page }) => {
  await signIn(page, USERS.sales)
  await expect(page).toHaveURL('/dashboard')
  await expect(page.getByRole('heading', { name: 'Sales performance' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Alerts' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Administration' })).toHaveCount(0)
  const data = await api(page, 'GET', '/api/dashboard')
  expect(Object.keys(data.sections)).toEqual(['sales', 'counts', 'alerts'])
  expect(Object.keys(data.sections.alerts)).toEqual(['licences'])
  expect(data.sections.sales.missingEntries).toBeUndefined()
})
