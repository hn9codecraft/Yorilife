import { api, expect, reseed, signIn, test, USERS } from './helpers.js'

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
      { stockistId: ambica.stockist.id, productId: product.product.id, openingQty: '10', newPurchaseQty: '5.50', productSalesQty: '4', secQty: '11', extraQty: '2', closingStock: '3' },
      { stockistId: shree.stockist.id, productId: product.product.id, openingQty: '1', newPurchaseQty: '0', productSalesQty: '2', secQty: '22', extraQty: '4', closingStock: '1' },
    ],
  })

  const table = page.getByRole('table', { name: 'Financial Year 2026-27' })
  await expect(table.getByText('Asha Rao')).toBeVisible()
  await expect(table.getByText('EMP-1')).toBeVisible()
  await table.getByRole('button', { name: /Open April 2026 for Asha Rao/ }).click()

  await expect(page).toHaveURL(/\/sales\/bonus-calc\/2026-27\/\d+\/4$/)
  await expect(page.locator('h1.page-header__title')).toHaveText('Asha Rao (EMP-1)')
  const crumbs = page.getByRole('navigation', { name: 'Breadcrumb' })
  await expect(crumbs.getByRole('link', { name: 'Dashboard' })).toHaveAttribute('href', '/dashboard')
  await expect(crumbs.getByRole('link', { name: 'Bonus Calc' })).toHaveAttribute('href', '/sales/bonus-calc')
  await expect(crumbs).toContainText('Sales Management')
  await expect(crumbs).toContainText('Asha Rao - April')
  await expect(page.getByRole('heading', { name: 'Grand total' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Products (1)' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Ambica Medical', exact: true })).toHaveCount(0)
  // The tabs are All stockists + one per stockist; there is no separate stockist list under the name.
  await expect(page.getByRole('list', { name: 'Assigned stockists' })).toHaveCount(0)
  const tabs = page.getByRole('tablist', { name: 'Stockists' })
  await expect(tabs.getByRole('tab')).toHaveText(['All stockists', 'Ambica Medical', 'Shree Pharma'])
  await expect(tabs.getByRole('tab', { name: 'All stockists' })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByRole('table', { name: 'Products for all stockists' })).toBeVisible()
  await expect(page.getByRole('cell', { name: 'Yori Cap' })).toHaveCount(1)
  await expect(page.getByRole('cell', { name: '10 x 10' })).toBeVisible()
  await expect(page.getByRole('cell', { name: '₹ 80.00' })).toBeVisible()
  await expect(page.getByText('Figures are the total of all stockists. Open a stockist tab to enter values.')).toBeVisible()
  // All stockists is read-only: no inputs and no Save button.
  await expect(page.getByLabel('Sec. Qty for Yori Cap at Ambica Medical')).toHaveCount(0)
  await expect(page.locator('.bonus-sheet input')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Save', exact: true })).toHaveCount(0)

  const grand = page.getByRole('list', { name: 'Grand total' })
  // Sec. Total Value - Extra Value = Sec. Sales Value, then Closing Stock Value (PTS 86.00, scheme 10+1).
  await expect(grand.getByRole('listitem')).toHaveCount(4)
  await expect(grand.locator('.stat-card__label')).toHaveText(['Sec. Total Value', 'Extra Value', 'Sec. Sales Value', 'Closing Stock Value'])
  await expect(grand.locator('.stat-card__number')).toHaveText(['₹ 2,580.00', '₹ 516.00', '₹ 2,064.00', '₹ 344.00'])
  await expect(grand.locator('.stat-card-operator')).toHaveText(['−', '='])
  await expect(grand).toContainText('2 stockists · 1 product')

  // A stockist tab is editable, has Save, and its totals follow the tab.
  await tabs.getByRole('tab', { name: 'Ambica Medical' }).click()
  await expect(tabs.getByRole('tab', { name: 'Ambica Medical' })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByRole('table', { name: 'Ambica Medical products' })).toBeVisible()
  await expect(page.getByText('Enter figures for Ambica Medical.')).toHaveCount(0)
  await expect(page.getByText('Rates are kept from the first save of each product')).toHaveCount(0)
  await expect(page.getByLabel('Sec. Qty for Yori Cap at Ambica Medical')).toBeEditable()
  await expect(page.getByRole('button', { name: 'Save', exact: true })).toBeVisible()
  await expect(grand.locator('.stat-card__number')).toHaveText(['₹ 860.00', '₹ 172.00', '₹ 688.00', '₹ 258.00'])
  await expect(grand).toContainText('1 stockist · 1 product')
  await expect(page.getByRole('heading', { name: 'Grand total · Ambica Medical' })).toBeVisible()
  await page.getByLabel('Sec. Qty for Yori Cap at Ambica Medical').fill('22')
  await expect(grand.locator('.stat-card__number')).toHaveText(['₹ 1,720.00', '₹ 172.00', '₹ 1,548.00', '₹ 258.00'])

  // Leaving a tab with unsaved figures asks first; Stay keeps them, Discard drops them.
  await tabs.getByRole('tab', { name: 'All stockists' }).click()
  await expect(page.getByRole('dialog', { name: 'Unsaved changes' })).toBeVisible()
  await page.getByRole('dialog').getByRole('button', { name: 'Stay' }).click()
  await expect(page.getByLabel('Sec. Qty for Yori Cap at Ambica Medical')).toHaveValue('22')
  await tabs.getByRole('tab', { name: 'All stockists' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Discard and switch' }).click()
  await expect(page.getByRole('table', { name: 'Products for all stockists' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Save', exact: true })).toHaveCount(0)
  await expect(grand.locator('.stat-card__number')).toHaveText(['₹ 2,580.00', '₹ 516.00', '₹ 2,064.00', '₹ 344.00'])
  await expect(grand).toContainText('2 stockists · 1 product')

  // Keyboard: arrow keys move between tabs, Enter selects.
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await tabs.getByRole('tab', { name: 'All stockists' }).click()
  await expect(tabs.getByRole('tab', { name: 'All stockists' })).toBeFocused()
  await page.keyboard.press('ArrowRight')
  await expect(tabs.getByRole('tab', { name: 'Ambica Medical' })).toBeFocused()
  await page.keyboard.press('Enter')
  await expect(page.getByRole('table', { name: 'Ambica Medical products' })).toBeVisible()
  await tabs.getByRole('tab', { name: 'All stockists' }).click()
  await page.getByRole('link', { name: 'Back' }).click()
  await expect(page).toHaveURL(/\/sales\/bonus-calc\?year=2026-27$/)
  const row = table.locator('tbody tr').first()
  // The list shows Sec. Sales Value (the All stockists Grand total), for the month and the year total.
  await expect(row.getByRole('button', { name: 'Open April 2026 for Asha Rao' })).toContainText('₹ 2,064.00')
  await expect(row.locator('td[data-label="Total"]')).toContainText('₹ 2,064.00')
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

test('values saved on each stockist tab add up on the read-only All stockists tab', async ({ page }) => {
  await signIn(page, USERS.admin)
  await expect(page).toHaveURL('/dashboard')
  const employee = await api(page, 'POST', '/api/sales-employees', { firstName: 'Asha', lastName: 'Rao', employeeCode: 'EMP-1' })
  await api(page, 'POST', '/api/products', { name: 'ACVIO P TABLET', pts: '32.91', scheme: '20+10', netRate: '30.00' })
  await api(page, 'POST', '/api/stockists', { name: 'Ambica Medical', code: 'STK-1', assignedEmployeeId: employee.employee.id })
  await api(page, 'POST', '/api/stockists', { name: 'Shree Pharma', code: 'STK-2', assignedEmployeeId: employee.employee.id })
  await api(page, 'POST', '/api/bonus-calc/rows', { financialYear: '2026-27', employeeIds: [employee.employee.id] })
  await page.goto(`/sales/bonus-calc/2026-27/${employee.employee.id}/4`)
  const tabs = page.getByRole('tablist', { name: 'Stockists' })
  const grand = page.getByRole('list', { name: 'Grand total' })
  const numbers = grand.locator('.stat-card__number')

  const enter = async (stockist, secQty, extraQty, closingStock) => {
    await tabs.getByRole('tab', { name: stockist }).click()
    await page.getByLabel(`Sec. Qty for ACVIO P TABLET at ${stockist}`).fill(secQty)
    await page.getByLabel(`Extra Qty for ACVIO P TABLET at ${stockist}`).fill(extraQty)
    await page.getByLabel(`Closing Stock for ACVIO P TABLET at ${stockist}`).fill(closingStock)
    await page.getByRole('button', { name: 'Save', exact: true }).click()
    await expect(page.locator('.alert-success', { hasText: 'Saved.' })).toBeVisible()
  }

  await enter('Ambica Medical', '60', '10', '5')
  await expect(numbers).toHaveText(['₹ 1,316.40', '₹ 329.10', '₹ 987.30', '₹ 164.55'])
  await enter('Shree Pharma', '30', '5', '2')
  await expect(numbers).toHaveText(['₹ 658.20', '₹ 164.55', '₹ 493.65', '₹ 65.82'])

  await tabs.getByRole('tab', { name: 'All stockists' }).click()
  await expect(page.getByRole('table', { name: 'Products for all stockists' })).toBeVisible()
  await expect(numbers).toHaveText(['₹ 1,974.60', '₹ 493.65', '₹ 1,480.95', '₹ 230.37'])
  await expect(page.locator('.bonus-sheet input')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Save', exact: true })).toHaveCount(0)
  const row = page.getByRole('row', { name: /ACVIO P TABLET/ })
  await expect(row).toContainText('90.00')
  await expect(row).toContainText('15.00')

  await page.reload()
  await expect(numbers).toHaveText(['₹ 1,974.60', '₹ 493.65', '₹ 1,480.95', '₹ 230.37'])
  await tabs.getByRole('tab', { name: 'Shree Pharma' }).click()
  await expect(page.getByLabel('Sec. Qty for ACVIO P TABLET at Shree Pharma')).toHaveValue('30.00')

  // The Bonus Calc list month cell and Total equal the All stockists Sec. Sales Value; empty months show a dash.
  await page.goto('/sales/bonus-calc?year=2026-27')
  const listRow = page.getByRole('table', { name: 'Financial Year 2026-27' }).locator('tbody tr').first()
  await expect(listRow.getByRole('button', { name: 'Open April 2026 for Asha Rao' })).toContainText('₹ 1,480.95')
  await expect(listRow.locator('td[data-label="Total"]')).toContainText('₹ 1,480.95')
  await expect(listRow.getByRole('button', { name: 'Open May 2026 for Asha Rao, no figures yet' })).toContainText('–')
})
