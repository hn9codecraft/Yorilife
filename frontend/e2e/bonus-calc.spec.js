import { api, expect, reseed, signIn, test, toggleOption, USERS } from './helpers.js'

test.beforeEach(() => reseed())

test('add employees, open a month, filter stockists and see combined totals', async ({ page }) => {
  await signIn(page, USERS.admin)
  await expect(page).toHaveURL('/dashboard')

  const employee = await api(page, 'POST', '/api/sales-employees', {
    firstName: 'Asha',
    lastName: 'Rao',
    employeeCode: 'EMP-1',
  })
  const product = await api(page, 'POST', '/api/products', {
    name: 'Yori Cap',
    packagingUnit: '10 x 10',
    mrp: '120.00',
    ptr: '96.00',
    pts: '86.00',
    scheme: '10+1',
    netRate: '80.00',
  })
  const ambica = await api(page, 'POST', '/api/stockists', {
    name: 'Ambica Medical',
    code: 'STK-1',
    assignedEmployeeId: employee.employee.id,
  })
  const shree = await api(page, 'POST', '/api/stockists', {
    name: 'Shree Pharma',
    code: 'STK-2',
    assignedEmployeeId: employee.employee.id,
  })

  await page.goto('/sales/bonus-calc')
  await expect(page.locator('h1.page-header__title')).toHaveText('Bonus Calc')
  await expect(page.getByRole('heading', { name: /Financial Year 2026-27/ })).toBeVisible()

  await page.getByRole('button', { name: 'Add Employee' }).first().click()
  const modal = page.locator('.modal.show')
  await modal.getByRole('checkbox', { name: 'Asha Rao (EMP-1)' }).check()
  await modal.getByRole('button', { name: 'Add' }).click()
  await expect(page.locator('.modal.show')).toHaveCount(0)

  await api(page, 'PUT', `/api/bonus-calc/2026-27/${employee.employee.id}/4`, {
    lines: [
      { stockistId: ambica.stockist.id, productId: product.product.id, openingQty: '10', newPurchaseQty: '5.50', productSalesQty: '4' },
      { stockistId: shree.stockist.id, productId: product.product.id, openingQty: '1', newPurchaseQty: '0', productSalesQty: '2' },
    ],
  })

  const table = page.getByRole('table', { name: 'Financial Year 2026-27' })
  await expect(table.getByText('Asha Rao')).toBeVisible()
  await expect(table.getByText('EMP-1')).toBeVisible()
  await table.getByRole('button', { name: /Open April for Asha Rao/ }).click()

  await expect(page).toHaveURL(/\/sales\/bonus-calc\/2026-27\/\d+\/4$/)
  await expect(page.locator('h1.page-header__title')).toHaveText('Asha Rao')
  const crumbs = page.getByRole('navigation', { name: 'Breadcrumb' })
  await expect(crumbs.getByRole('link', { name: 'Dashboard' })).toHaveAttribute('href', '/dashboard')
  await expect(crumbs.getByRole('link', { name: 'Bonus Calc' })).toHaveAttribute('href', '/sales/bonus-calc')
  await expect(crumbs).toContainText('Sales Management')
  await expect(crumbs).toContainText('Asha Rao - April')
  await expect(page.getByRole('heading', { name: 'Grand total' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Products (1)' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Ambica Medical', exact: true })).toHaveCount(0)
  await expect(page.getByRole('combobox', { name: 'Stockists' })).toHaveValue('All stockists')
  await expect(page.getByRole('table', { name: 'Products for all stockists' })).toBeVisible()
  await expect(page.getByRole('cell', { name: 'Yori Cap' })).toHaveCount(1)
  await expect(page.getByRole('cell', { name: '10 x 10' })).toBeVisible()
  await expect(page.getByRole('cell', { name: '₹ 80.00' })).toBeVisible()
  await expect(page.getByText('Figures are the total of the selected stockists. Select one stockist to enter values.')).toBeVisible()
  await expect(page.getByLabel('Sec. Qty for Yori Cap at Ambica Medical')).toHaveCount(0)

  const grand = page.getByRole('list', { name: 'Grand total' })
  await expect(grand).toContainText('11.00')
  await expect(grand).toContainText('5.50')
  await expect(grand).toContainText('16.50')
  await expect(grand).toContainText('6.00')
  await expect(grand).toContainText('₹ 480.00')
  await expect(grand).toContainText('2 stockists · 1 product')

  await toggleOption(page, 'Stockists', 'Ambica Medical')
  await page.keyboard.press('Escape')
  await expect(page.getByRole('combobox', { name: 'Stockists' })).toHaveValue('Ambica Medical')
  await expect(page.getByRole('table', { name: 'Ambica Medical products' })).toBeVisible()
  await expect(page.getByText('Enter figures for Ambica Medical.')).toBeVisible()
  await expect(page.getByLabel('Sec. Qty for Yori Cap at Ambica Medical')).toBeEditable()
  await expect(grand).toContainText('10.00')
  await expect(grand).toContainText('15.50')
  await expect(grand).toContainText('4.00')
  await expect(grand).toContainText('₹ 320.00')
  await expect(grand).toContainText('1 stockist · 1 product')

  await toggleOption(page, 'Stockists', 'Shree Pharma')
  await page.keyboard.press('Escape')
  await expect(page.getByRole('combobox', { name: 'Stockists' })).toHaveValue('All stockists')
  await expect(page.getByRole('table', { name: 'Products for all stockists' })).toBeVisible()
  await expect(page.getByLabel('Sec. Qty for Yori Cap at Ambica Medical')).toHaveCount(0)
  await expect(grand).toContainText('₹ 480.00')
  await expect(grand).toContainText('2 stockists · 1 product')

  await page.getByRole('link', { name: 'Back' }).click()
  await expect(page).toHaveURL(/\/sales\/bonus-calc\?year=2026-27$/)
  const row = table.locator('tbody tr').first()
  await expect(row.getByRole('button', { name: 'Open April for Asha Rao' })).toContainText('480.00')
  await expect(row).toContainText('480.00')
})

test('selected employees are removed from the year together', async ({ page }) => {
  await signIn(page, USERS.admin)
  await expect(page).toHaveURL('/dashboard')
  const asha = await api(page, 'POST', '/api/sales-employees', { firstName: 'Asha', lastName: 'Rao', employeeCode: 'EMP-1' })
  const bina = await api(page, 'POST', '/api/sales-employees', { firstName: 'Bina', lastName: 'Shah', employeeCode: 'EMP-2' })
  await api(page, 'POST', '/api/bonus-calc/rows', {
    financialYear: '2026-27',
    employeeIds: [asha.employee.id, bina.employee.id],
  })
  await page.goto('/sales/bonus-calc')
  const table = page.getByRole('table', { name: 'Financial Year 2026-27' })
  await expect(table.getByRole('checkbox', { name: 'Select all' })).toBeVisible()
  await table.getByRole('checkbox', { name: 'Select all' }).check()
  await page.getByRole('button', { name: 'Delete selected' }).click()
  await page.locator('.modal.show').getByRole('button', { name: 'Delete selected' }).click()
  await expect(page.getByText('No employees in Financial Year 2026-27')).toBeVisible()
  await expect(table.getByText('Asha Rao')).toHaveCount(0)
  await expect(table.getByText('Bina Shah')).toHaveCount(0)
})
