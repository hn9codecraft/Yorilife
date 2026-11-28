import { api, chooseOption, clearOption, expect, reseed, signIn, test, USERS } from './helpers.js'

// "Introduced in": a new product is a new product. It is listed and counted in the
// financial year (April to March) of the month it is introduced in, and Bonus Calc
// offers it only from that month.
test.use({ testToday: '2026-11-15' })
test.beforeEach(() => reseed())

const product = (name) => ({ name, packagingUnit: '10 x 10', mrp: '48.00', ptr: '38.40', pts: '32.91', scheme: '20+10', netRate: '6.00' })

async function seed(page) {
  // Added in August 2025 (FY 2025-26), April 2026 (FY 2026-27), today (FY 2026-27) and for April 2027 (FY 2027-28).
  const old = (await api(page, 'POST', '/api/products', product('Old Tablet'), { 'X-Test-Today': '2025-08-10' })).product
  const april = (await api(page, 'POST', '/api/products', product('April Capsule'), { 'X-Test-Today': '2026-04-01' })).product
  const today = (await api(page, 'POST', '/api/products', product('Nov Syrup'))).product
  const next = (await api(page, 'POST', '/api/products', { ...product('Next Year Drops'), introducedFrom: '2027-04' })).product
  return { old, april, today, next }
}

test('the product list counts and filters products by the financial year they were introduced in', async ({ page }) => {
  await signIn(page, USERS.owner)
  await expect(page).toHaveURL('/dashboard')
  await seed(page)
  await page.goto('/products/list')

  const overview = page.getByRole('list', { name: 'Product figures' })
  await expect(overview.locator('.stat-card__label')).toHaveText(['Total products', 'New in FY 2026-27', 'Starting later'])
  await expect(overview.locator('.stat-card__number')).toHaveText(['4', '2', '1'])
  await expect(overview.locator('.stat-card__hint')).toHaveText(['Across all financial years', 'Apr 2026 – Mar 2027', 'Introduced in a future month'])

  const table = page.getByRole('table', { name: 'Products' })
  await expect(table.locator('thead th')).toContainText(['Product', 'Introduced In'])
  const row = (name) => table.locator('tbody tr', { hasText: name })
  await expect(row('Old Tablet')).toContainText('Aug 2025')
  await expect(row('Old Tablet')).toContainText('FY 2025-26')
  await expect(row('April Capsule')).toContainText('Apr 2026')
  await expect(row('Nov Syrup')).toContainText('Nov 2026')
  await expect(row('Nov Syrup')).not.toContainText('Starts later')
  await expect(row('Next Year Drops')).toContainText('Apr 2027')
  await expect(row('Next Year Drops')).toContainText('FY 2027-28')
  await expect(row('Next Year Drops')).toContainText('Starts later')

  // Filter by financial year: the list, the chip and the "New in" card follow it.
  const filters = page.getByRole('search', { name: 'Filter products' })
  await chooseOption(filters, 'Introduced in financial year', 'FY 2025-26')
  await expect(table.locator('tbody tr')).toHaveCount(1)
  await expect(row('Old Tablet')).toBeVisible()
  await expect(page).toHaveURL(/fy=2025-26/)
  await expect(filters.getByText('Introduced in: FY 2025-26')).toBeVisible()
  await expect(overview.locator('.stat-card__label').nth(1)).toHaveText('New in FY 2025-26')
  await expect(overview.locator('.stat-card__number').nth(1)).toHaveText('1')
  await chooseOption(filters, 'Introduced in financial year', 'FY 2026-27')
  await expect(table.locator('tbody tr')).toHaveCount(2)
  await chooseOption(filters, 'Introduced in financial year', 'FY 2027-28')
  await expect(table.locator('tbody tr')).toHaveCount(1)
  await expect(row('Next Year Drops')).toBeVisible()
  await clearOption(filters, 'Introduced in financial year')
  await expect(table.locator('tbody tr')).toHaveCount(4)
})

test('add a product for a later month, and edit the month only while it has not started', async ({ page }) => {
  await signIn(page, USERS.owner)
  await expect(page).toHaveURL('/dashboard')
  await seed(page)
  await page.goto('/products/list')
  await expect(page.getByRole('table', { name: 'Products' }).locator('tbody tr')).toHaveCount(4)

  await page.getByRole('button', { name: /Add product/ }).first().click()
  let modal = page.locator('.modal.show')
  const introduced = modal.getByRole('combobox', { name: 'Introduced In' })
  await expect(introduced).toHaveValue('Nov 2026 · FY 2026-27')
  await expect(modal.getByText('Counts in FY 2026-27.')).toBeVisible()
  await modal.getByLabel('Product Name').fill('Spring Gel')
  await chooseOption(modal, 'Introduced In', 'Mar 2027 · FY 2026-27')
  await expect(modal.getByText('Counts in FY 2026-27.')).toBeVisible()
  await chooseOption(modal, 'Introduced In', 'Apr 2027 · FY 2027-28')
  await expect(modal.getByText('Counts in FY 2027-28.')).toBeVisible()
  await modal.getByRole('button', { name: 'Save' }).click()
  await expect(page.locator('.modal.show')).toHaveCount(0)
  const table = page.getByRole('table', { name: 'Products' })
  await expect(table.locator('tbody tr', { hasText: 'Spring Gel' })).toContainText('Apr 2027')
  await expect(page.getByRole('list', { name: 'Product figures' }).locator('.stat-card__number')).toHaveText(['5', '2', '2'])

  // A product that has started: the month is fixed.
  await page.getByRole('button', { name: 'Edit April Capsule' }).click()
  modal = page.locator('.modal.show')
  await expect(modal.getByRole('combobox', { name: 'Introduced In' })).toBeDisabled()
  await expect(modal.getByText('Fixed: Apr 2026 has started. It counts in FY 2026-27.')).toBeVisible()
  await modal.getByRole('button', { name: 'Cancel' }).click()

  // A scheduled product can move to another month; the opening rate follows.
  await page.getByRole('button', { name: 'Edit Spring Gel' }).click()
  modal = page.locator('.modal.show')
  await expect(modal.getByRole('combobox', { name: 'Introduced In' })).toBeEnabled()
  await chooseOption(modal, 'Introduced In', 'Jan 2027 · FY 2026-27')
  await modal.getByRole('button', { name: 'Save' }).click()
  await expect(page.locator('.modal.show')).toHaveCount(0)
  await expect(table.locator('tbody tr', { hasText: 'Spring Gel' })).toContainText('Jan 2027')
  await expect(page.getByRole('list', { name: 'Product figures' }).locator('.stat-card__number')).toHaveText(['5', '3', '2'])
  await page.getByRole('link', { name: 'Spring Gel: open rate history' }).click()
  const history = page.getByRole('table', { name: 'Rate History' })
  await expect(history.locator('tbody tr')).toHaveCount(1)
  await expect(history.locator('tbody tr').first()).toContainText('Jan 2027')
  await expect(history.locator('tbody tr').first()).toContainText('Opening rate')
})

test('Bonus Calc offers a product only from the month it is introduced in', async ({ page }) => {
  await signIn(page, USERS.owner)
  await expect(page).toHaveURL('/dashboard')
  const winter = (await api(page, 'POST', '/api/products', { ...product('Winter Tonic'), introducedFrom: '2027-01' })).product
  await api(page, 'POST', '/api/products', product('Always Tab'))
  const employee = (await api(page, 'POST', '/api/sales-employees', { firstName: 'Harsh', lastName: 'Desai', employeeCode: 'T-BO-05' })).employee
  await api(page, 'POST', '/api/stockists', { name: 'Ambica Medical', code: 'STK-1', assignedEmployeeId: employee.id })
  await api(page, 'POST', '/api/bonus-calc/rows', { financialYear: '2026-27', employeeIds: [employee.id] })

  await page.goto(`/sales/bonus-calc/2026-27/${employee.id}/12`)
  const december = page.getByRole('table', { name: 'Products for all stockists' })
  await expect(december.getByText('Always Tab')).toBeVisible()
  await expect(december.getByText('Winter Tonic')).toHaveCount(0)

  await page.goto(`/sales/bonus-calc/2026-27/${employee.id}/1`)
  const january = page.getByRole('table', { name: 'Products for all stockists' })
  await expect(january.getByText('Always Tab')).toBeVisible()
  await expect(january.getByText('Winter Tonic')).toBeVisible()

  // The server refuses a line for it before its month.
  const early = await page.request.fetch(`/api/bonus-calc/2026-27/${employee.id}/12`, {
    method: 'PUT',
    headers: { 'X-CSRF-Token': (await (await page.request.get('/api/auth/me')).json()).data.csrfToken, 'X-Test-Today': '2026-11-15' },
    data: { lines: [{ stockistId: (await api(page, 'GET', '/api/stockists')).stockists[0].id, productId: winter.id, openingQty: '1', newPurchaseQty: '0', productSalesQty: '1' }] },
  })
  expect(early.status()).toBe(422)
})

test('the dashboard counts products by financial year', async ({ page }) => {
  await signIn(page, USERS.owner)
  await expect(page).toHaveURL('/dashboard')
  await seed(page)

  const card = (label) => page.getByRole('listitem').filter({ has: page.locator('.stat-card__label', { hasText: new RegExp(`^${label}$`) }) })
  await page.goto('/dashboard?fy=2026-27')
  await expect(card('Total Product').locator('.stat-card__number')).toHaveText('3')
  await expect(card('Total Product').locator('.stat-card__hint')).toHaveCount(0)
  await page.goto('/dashboard?fy=2025-26')
  await expect(card('Total Product').locator('.stat-card__number')).toHaveText('1')
  await page.goto('/dashboard?fy=2027-28')
  await expect(card('Total Product').locator('.stat-card__number')).toHaveText('4')
})
