import { api } from './helpers.js'

/**
 * Product rate scenario shared by product-rates.spec.js and the local visual check.
 * ACVIO P TABLET is added in April 2026 (opening rate from Apr 2026), Harsh Desai
 * has saved June 2026 figures, and "today" is 15 Nov 2026 (the spec's testToday),
 * so April–October 2026 have ended (rates locked). Entries are locked for April–September;
 * October is still open for entries until 15 Nov (today, inclusive).
 */
export const RATE_TODAY = '2026-11-15'

export async function seedRateScenario(page) {
  const april = { 'X-Test-Today': '2026-04-01' }
  const employee = (await api(page, 'POST', '/api/sales-employees', { firstName: 'Harsh', lastName: 'Desai', employeeCode: 'T-BO-05' })).employee
  const acvio = (await api(page, 'POST', '/api/products', {
    name: 'ACVIO P TABLET', packagingUnit: '10 x 10', mrp: '48.00', ptr: '38.40', pts: '32.91', scheme: '20+10', netRate: '6.00',
  }, april)).product
  const cap = (await api(page, 'POST', '/api/products', {
    name: 'Yori Cap', packagingUnit: '10 x 10', mrp: '120.00', ptr: '96.00', pts: '86.00', scheme: '10+1', netRate: '80.00',
  }, april)).product
  const stockist = (await api(page, 'POST', '/api/stockists', { name: 'Ambica Medical', code: 'STK-1', assignedEmployeeId: employee.id })).stockist
  await api(page, 'POST', '/api/bonus-calc/rows', { financialYear: '2026-27', employeeIds: [employee.id] }, april)
  await api(page, 'PUT', `/api/bonus-calc/2026-27/${employee.id}/6`, {
    lines: [
      { stockistId: stockist.id, productId: acvio.id, openingQty: '30', newPurchaseQty: '60', productSalesQty: '40', secQty: '30', extraQty: '6', closingStock: '20' },
      { stockistId: stockist.id, productId: cap.id, openingQty: '10', newPurchaseQty: '5', productSalesQty: '4', secQty: '11', extraQty: '1', closingStock: '3' },
    ],
  }, { 'X-Test-Today': '2026-06-10' })
  // November is the open month: saved lines here move to a rate that starts in November.
  await api(page, 'PUT', `/api/bonus-calc/2026-27/${employee.id}/11`, {
    lines: [
      { stockistId: stockist.id, productId: acvio.id, openingQty: '20', newPurchaseQty: '30', productSalesQty: '25', secQty: '30', extraQty: '3', closingStock: '10' },
    ],
  })
  return { employee, acvio, cap, stockist }
}
