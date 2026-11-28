import { readFileSync } from 'node:fs'
import { api, expect, reseed, signIn, test, USERS } from './helpers.js'
import { RATE_TODAY, seedRateScenario } from './rate-fixtures.js'

// Product Rate History: Super Admin adds a rate from a month; Bonus Calc uses the
// rate in force for each month; completed months lock rates. Entries stay open
// until the 15th of the next month, then the month is locked for everyone.
test.use({ testToday: RATE_TODAY })
test.beforeEach(() => reseed())

test('super admin adds a rate from December; months use their own rate and past months are locked', async ({ page }) => {
  await signIn(page, USERS.owner)
  await expect(page).toHaveURL('/dashboard')
  const { employee, acvio } = await seedRateScenario(page)

  // Product list → Rate History.
  await page.goto('/products/list')
  await page.getByRole('link', { name: 'ACVIO P TABLET: open rate history' }).click()
  await expect(page).toHaveURL(`/products/list/${acvio.id}`)
  await expect(page.locator('h1.page-header__title')).toContainText('ACVIO P TABLET')
  const current = page.locator('#rate-current')
  await expect(current.locator('.stat-card__label')).toHaveText(['MRP', 'PTR', 'PTS', 'Scheme', 'Net Rate'])
  await expect(current.locator('.stat-card__number')).toHaveText(['₹ 48.00', '₹ 38.40', '₹ 32.91', '20+10', '₹ 6.00'])
  await expect(current).toContainText('In force since Apr 2026')
  await expect(current).toContainText('applies to Nov 2026')
  const history = page.getByRole('table', { name: 'Rate History' })
  await expect(history.locator('thead th')).toHaveText(['Effective from', 'Status', 'MRP', 'PTR', 'PTS', 'Scheme', 'Net Rate', 'Changed'])
  await expect(history.locator('tbody tr')).toHaveCount(1)
  await expect(history.locator('tbody tr').first()).toContainText('Current')
  await expect(history.locator('tbody tr').first()).toContainText('Opening rate')

  // Add new rate: only November 2026 or later can be chosen; reason is required.
  await page.getByRole('button', { name: 'Add new rate' }).click()
  const modal = page.locator('.modal.show')
  const monthBox = modal.getByRole('combobox', { name: /^Effective from month/ })
  await monthBox.click()
  const listId = await monthBox.getAttribute('aria-controls')
  const monthList = page.locator(`[id="${listId}"]`)
  await expect(monthList.getByRole('option')).toHaveText(['November', 'December'])
  await monthList.getByRole('option', { name: 'December', exact: true }).click()
  await modal.getByLabel('Net Rate').fill('5')
  await modal.getByRole('button', { name: 'Save new rate' }).click()
  await expect(modal.getByText('Enter the reason for this rate change.')).toBeVisible()
  await modal.getByLabel('Reason').fill('Company price revision from December')
  const preview = modal.getByRole('region', { name: 'Preview of this rate change' })
  await expect(preview).toContainText('Dec 2026 onwards')
  await expect(preview.locator('.change-value')).toHaveText(['₹ 6.00 changed to ₹ 5.00'])
  await expect(preview).toContainText('No saved Bonus Calc lines change.')
  await modal.getByRole('button', { name: 'Save new rate' }).click()
  await expect(page.locator('.modal.show')).toHaveCount(0)
  await expect(page.getByRole('status').filter({ hasText: 'New rate saved from Dec 2026.' })).toBeVisible()
  await expect(history.locator('tbody tr')).toHaveCount(2)
  const upcoming = history.locator('tbody tr').first()
  await expect(upcoming).toContainText('Dec 2026')
  await expect(upcoming).toContainText('Upcoming')
  await expect(upcoming).toContainText('Company price revision from December')
  await expect(upcoming.locator('.rate-value--changed')).toHaveText(['₹ 5.00 (changed)'])
  await expect(history.locator('tbody tr').nth(1)).toContainText('until Nov 2026')
  // November is still the current rate.
  await expect(current.locator('.stat-card__number').last()).toHaveText('₹ 6.00')
  await expect(current).toContainText('From Dec 2026: Net Rate ₹ 5.00')

  // December uses the new rate; November keeps the opening rate.
  await page.goto(`/sales/bonus-calc/2026-27/${employee.id}/12`)
  await expect(page.getByRole('status').filter({ hasText: 'New rates from Dec 2026: ACVIO P TABLET (Net rate).' })).toBeVisible()
  let row = page.getByRole('table', { name: 'Products for all stockists' }).locator('tbody tr', { hasText: 'ACVIO P TABLET' })
  await expect(row).toContainText('Dec 2026')
  await expect(row).toContainText('₹ 5.00')
  await page.goto(`/sales/bonus-calc/2026-27/${employee.id}/11`)
  row = page.getByRole('table', { name: 'Products for all stockists' }).locator('tbody tr', { hasText: 'ACVIO P TABLET' })
  await expect(row).toContainText('Apr 2026')
  await expect(row).toContainText('₹ 6.00')

  // Today is 15 Nov: June's entries closed on 15 Jul, so it is locked for Super Admin too (read-only, no correction path).
  await page.goto(`/sales/bonus-calc/2026-27/${employee.id}/6`)
  await expect(page.locator('h1.page-header__title')).toContainText('Locked')
  await expect(page.getByRole('status').filter({ hasText: 'June is locked: entries closed after 15 Jul 2026.' })).toBeVisible()
  await page.getByRole('tab', { name: 'Ambica Medical' }).click()
  await expect(page.getByRole('button', { name: 'Save correction' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Save', exact: true })).toHaveCount(0)
  await expect(page.locator('input.bonus-qty')).toHaveCount(0)
  // Rates stay on the June snapshot (opening net rate), not the later December rate.
  const juneRow = page.getByRole('table', { name: 'Ambica Medical products' }).locator('tbody tr', { hasText: 'ACVIO P TABLET' })
  await expect(juneRow).toContainText('₹ 6.00')
  const locked = await api(page, 'PUT', `/api/bonus-calc/2026-27/${employee.id}/6`, { lines: [] }).catch((error) => error)
  expect(String(locked.message ?? locked)).toContain('locked')

  // October ended but is open until 15 Nov (today, inclusive): Super Admin can still enter quantities, at the saved rate.
  await page.goto(`/sales/bonus-calc/2026-27/${employee.id}/10`)
  await expect(page.locator('h1.page-header__title')).toContainText('Entry open till 15 Nov 2026')
  await expect(page.locator('h1.page-header__title')).not.toContainText('Locked')
  await page.getByRole('tab', { name: 'Ambica Medical' }).click()
  await page.getByLabel('Sec. Qty for ACVIO P TABLET at Ambica Medical').fill('35')
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(page.getByRole('status').filter({ hasText: 'Saved.' })).toBeVisible()
  await expect(page.getByLabel('Sec. Qty for ACVIO P TABLET at Ambica Medical')).toHaveValue('35.00')

  // Bonus list: lock icons only on entry-locked months (Apr–Sep), an open marker on October, the rate periods used, and the CSV column.
  await page.goto('/sales/bonus-calc?year=2026-27')
  const legend = page.getByLabel('Product rates used')
  await expect(legend).toContainText('Rates used')
  await expect(legend).toContainText('Apr–Nov 2026 rate')
  await expect(legend).toContainText('From Dec 2026 rate')
  await expect(legend).toContainText('Dec 2026: ACVIO P TABLET (Net rate)')
  const table = page.getByRole('table', { name: 'Financial Year 2026-27' })
  const monthHeads = await table.locator('thead th').evaluateAll((cells) => {
    const names = ['Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar']
    return cells.map((cell) => {
      const text = (cell.textContent || '').replace(/\s+/g, ' ').trim()
      const match = text.match(/\b(Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec|Jan|Feb|Mar)\s+(20\d{2})\b/i)
      if (!match) return null
      const short = match[1].slice(0, 1).toUpperCase() + match[1].slice(1).toLowerCase()
      return names.includes(short) ? `${short} ${match[2]}` : null
    }).filter(Boolean)
  })
  expect(monthHeads.map((text) => text.slice(0, 3))).toEqual(['Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'])
  expect(monthHeads[0]).toBe('Apr 2026')
  expect(monthHeads.at(-3)).toBe('Jan 2027')
  await expect(table.locator('thead th', { hasText: 'Jun 2026' })).toContainText('(locked)')
  await expect(table.locator('thead th .bonus-month-head__lock')).toHaveCount(6)
  await expect(table.locator('thead th', { hasText: 'Sep 2026' }).locator('.bonus-month-head__lock')).toHaveCount(1)
  await expect(table.locator('thead th', { hasText: 'Oct 2026' }).locator('.bonus-month-head__lock')).toHaveCount(0)
  await expect(table.locator('thead th', { hasText: 'Oct 2026' })).toContainText('(entry open till 15 nov 2026)')
  await expect(table.locator('thead th', { hasText: /^\s*Nov 2026/ }).locator('.bonus-month-head__lock, .bonus-month-head__open')).toHaveCount(0)
  await expect(legend).toContainText('Locked months: entries closed')
  await expect(legend).toContainText('October 2026: Entry open till 15 Nov 2026')
  await expect(table.locator('thead th', { hasText: 'Dec 2026' })).toContainText('(new rates from Dec 2026)')
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Export CSV' }).click(),
  ])
  const csv = readFileSync(await download.path(), 'utf8')
  expect(csv).toContain('Rate periods')
  expect(csv).toContain('Apr–Nov 2026 rate; From Dec 2026 rate')
})

test('a rate from the open month moves its saved lines; admins can view but not change rates', async ({ page }) => {
  await signIn(page, USERS.owner)
  await expect(page).toHaveURL('/dashboard')
  const { employee, acvio } = await seedRateScenario(page)

  await page.goto(`/products/list/${acvio.id}`)
  await page.getByRole('button', { name: 'Add new rate' }).click()
  const modal = page.locator('.modal.show')
  await modal.getByLabel('Net Rate').fill('5.50')
  await modal.getByLabel('Reason').fill('November correction')
  const preview = modal.getByRole('region', { name: 'Preview of this rate change' })
  await expect(preview).toContainText('1 saved Bonus Calc line in Nov 2026 (open months) will use this rate.')
  await modal.getByRole('button', { name: 'Save new rate' }).click()
  await expect(page.locator('.modal.show')).toHaveCount(0)
  await expect(page.locator('#rate-current .stat-card__number').last()).toHaveText('₹ 5.50')

  // November's saved line now uses 5.50 (25 × 5.50 = 137.50); June keeps 6.00.
  await page.goto(`/sales/bonus-calc/2026-27/${employee.id}/11`)
  const row = page.getByRole('table', { name: 'Products for all stockists' }).locator('tbody tr', { hasText: 'ACVIO P TABLET' })
  await expect(row).toContainText('Nov 2026')
  await expect(row).toContainText('₹ 5.50')
  await page.goto(`/sales/bonus-calc/2026-27/${employee.id}/6`)
  const june = page.getByRole('table', { name: 'Products for all stockists' }).locator('tbody tr', { hasText: 'ACVIO P TABLET' })
  await expect(june).toContainText('₹ 6.00')
  await expect(june).toContainText('Apr 2026')

  // The product edit keeps rates read-only and points to Rate History.
  await page.goto('/products/list')
  await page.getByRole('button', { name: 'Edit ACVIO P TABLET' }).click()
  const edit = page.locator('.modal.show')
  await expect(edit.getByLabel('Net Rate')).toHaveAttribute('readonly', '')
  await expect(edit.getByRole('link', { name: 'Open Rate History' })).toBeVisible()
  await edit.getByRole('button', { name: 'Cancel' }).click()

  // Admin: can read the history, cannot add a rate. Locked months stay read-only; an open past month can be edited.
  await page.context().clearCookies()
  await signIn(page, USERS.admin)
  await expect(page).toHaveURL('/dashboard')
  await page.goto(`/products/list/${acvio.id}`)
  await expect(page.getByRole('table', { name: 'Rate History' }).locator('tbody tr')).toHaveCount(2)
  await expect(page.getByRole('button', { name: 'Add new rate' })).toHaveCount(0)
  await page.goto(`/sales/bonus-calc/2026-27/${employee.id}/6`)
  await expect(page.locator('h1.page-header__title')).toContainText('Locked')
  await expect(page.getByRole('status').filter({ hasText: 'June is locked: entries closed after 15 Jul 2026.' })).toBeVisible()
  await page.getByRole('tab', { name: 'Ambica Medical' }).click()
  await expect(page.getByRole('button', { name: 'Save correction' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Save' })).toHaveCount(0)
  await expect(page.locator('input.bonus-qty')).toHaveCount(0)
  await page.goto(`/sales/bonus-calc/2026-27/${employee.id}/10`)
  await page.getByRole('tab', { name: 'Ambica Medical' }).click()
  await expect(page.getByRole('button', { name: 'Save', exact: true })).toBeVisible()
  await expect(page.locator('input.bonus-qty')).not.toHaveCount(0)
})

test('Rate Changes lists every product change and opens Rate History', async ({ page }) => {
  await signIn(page, USERS.owner)
  await expect(page).toHaveURL('/dashboard')
  const { acvio } = await seedRateScenario(page)
  await api(page, 'POST', `/api/products/${acvio.id}/rates`, {
    effectiveFrom: '2026-12', mrp: '48.00', ptr: '38.40', pts: '32.91', scheme: '20+10', netRate: '5.00',
    reason: 'Company price revision from December',
  })
  // net 6 -> 5 is a change; wait seed opening is 6.00 and we set 5.00

  await page.goto('/products/rate-changes')
  await expect(page.locator('h1.page-header__title')).toContainText('Rate Changes')
  await expect(page.getByRole('link', { name: 'Rate Changes' })).toBeVisible()
  const table = page.getByRole('table', { name: 'Rate changes' })
  await expect(table.locator('tbody tr')).toHaveCount(1)
  await expect(table).toContainText('ACVIO P TABLET')
  await expect(table).toContainText('Upcoming')
  await expect(table).toContainText('Dec 2026')
  await table.locator('tbody tr').first().click()
  await expect(page).toHaveURL(`/products/list/${acvio.id}`)
  await expect(page.locator('h1.page-header__title')).toContainText('ACVIO P TABLET')
})
