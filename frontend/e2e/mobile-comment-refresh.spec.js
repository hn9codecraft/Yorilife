import { USERS, api, expect, reseed, signIn, test } from './helpers.js'

test.use({ testToday: '2026-04-03' })

test.beforeAll(() => {
  reseed()
})

async function mobile(page, method, path, token, body) {
  const headers = {
    Accept: 'application/json',
    'X-Test-Today': '2026-05-03',
  }
  if (token) headers.Authorization = `Bearer ${token}`
  if (body !== undefined) headers['Content-Type'] = 'application/json'
  const response = await page.request.fetch(path, { method, headers, data: body })
  const payload = await response.json()
  expect(response.ok(), `${method} ${path} ${response.status()} ${JSON.stringify(payload)}`).toBeTruthy()
  return payload.data
}

test('a manager comment is on the employee products refetch without a status change', async ({ page }) => {
  await signIn(page, USERS.owner)
  await expect(page).toHaveURL('/dashboard')

  const manager = (await api(page, 'POST', '/api/sales-employees', {
    firstName: 'Kiran',
    lastName: 'Patel',
    email: 'qa-cmt-manager@example.test',
    employeeCode: 'ABM-CMT',
    designation: 'ABM',
  })).employee
  const employee = (await api(page, 'POST', '/api/sales-employees', {
    firstName: 'Neha',
    lastName: 'Desai',
    email: 'qa-cmt-employee@example.test',
    employeeCode: 'BO-CMT',
    designation: 'BO',
    managers: { ABM: manager.id },
  })).employee
  const stockist = (await api(page, 'POST', '/api/stockists', {
    name: 'Comment Medico',
    code: 'CMT-1',
    assignedEmployeeId: employee.id,
  })).stockist
  const createdProduct = (await api(page, 'POST', '/api/products', {
    name: 'Yori Tablet',
    sku: 'CMT-TAB',
    packagingUnit: '10x10',
    mrp: '100.00',
    ptr: '80.00',
    pts: '70.00',
    netRate: '70.00',
    scheme: '1+0',
  })).product

  const employeeLogin = await mobile(page, 'POST', '/api/mobile/v1/auth/login', '', {
    email: 'qa-cmt-employee@example.test',
    password: employee.oneTimePassword,
    deviceName: 'Employee phone',
  })
  await mobile(page, 'POST', '/api/mobile/v1/auth/change-password', employeeLogin.token, {
    currentPassword: employee.oneTimePassword,
    newPassword: 'Comment-Staff-Pass-26',
  })
  const products = await mobile(page, 'GET', `/api/mobile/v1/stockists/${stockist.id}/products`, employeeLogin.token)
  const product = (products.products || []).find((row) => Number(row.id) === Number(createdProduct.id))
  expect(product, 'the open month includes the April product').toBeTruthy()
  const submitted = await mobile(page, 'POST', '/api/mobile/v1/entries/submit', employeeLogin.token, {
    stockistId: stockist.id,
    productId: product.id,
    secQty: '6',
    closingStock: '1',
  })
  expect(submitted.entry.status).toBe('submitted')

  const managerLogin = await mobile(page, 'POST', '/api/mobile/v1/auth/login', '', {
    email: 'qa-cmt-manager@example.test',
    password: manager.oneTimePassword,
    deviceName: 'Manager phone',
  })
  await mobile(page, 'POST', '/api/mobile/v1/auth/change-password', managerLogin.token, {
    currentPassword: manager.oneTimePassword,
    newPassword: 'Comment-Manager-Pass-26',
  })
  await mobile(page, 'POST', `/api/mobile/v1/entries/${submitted.entry.id}/comments`, managerLogin.token, {
    body: 'Please check the closing stock once more.',
  })

  const again = await mobile(page, 'GET', `/api/mobile/v1/stockists/${stockist.id}/products`, employeeLogin.token)
  const refreshed = again.products.find((row) => row.id === product.id)
  expect(refreshed.entry.status).toBe('submitted')
  expect(refreshed.entry.id).toBe(submitted.entry.id)
  expect(refreshed.comments[0].body).toBe('Please check the closing stock once more.')
  expect(refreshed.comments[0].authorName).toContain('Kiran')

  const notes = await mobile(page, 'GET', '/api/mobile/v1/notifications', employeeLogin.token)
  const notice = notes.notifications.find((row) => row.type === 'entry_comment')
  expect(notice.payload.authorName).toBe('Kiran Patel')
  expect(notice.payload.productName).toBe(product.name)
  expect(notice.payload.snippet).toBe('Please check the closing stock once more.')
  expect(notice.payload.productId).toBe(product.id)
  expect(notice.payload.entryId).toBe(submitted.entry.id)
})
