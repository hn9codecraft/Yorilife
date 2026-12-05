/** Device calendar date as YYYY-MM-DD. */
export function localIsoDate(date) {
  const y = date.getFullYear()
  const m = String(date.getMonth() + 1).padStart(2, '0')
  const d = String(date.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

/**
 * The date shown on Home. A development build may set EXPO_PUBLIC_TEST_TODAY.
 * A production bundle ignores that variable and uses the device date.
 */
export function clockToday({
  now = new Date(),
  testToday = typeof process !== 'undefined' ? process.env.EXPO_PUBLIC_TEST_TODAY : '',
  dev = typeof __DEV__ === 'boolean' ? __DEV__ : process.env.NODE_ENV !== 'production',
} = {}) {
  const override = String(testToday ?? '').trim()
  if (dev && override) return override
  return localIsoDate(now)
}

/** True only in a development bundle when the test date is set. */
export function testTodayHeader(testToday = typeof process !== 'undefined' ? process.env.EXPO_PUBLIC_TEST_TODAY : '', dev = typeof __DEV__ === 'boolean' ? __DEV__ : process.env.NODE_ENV !== 'production') {
  const override = String(testToday ?? '').trim()
  return dev && override ? override : ''
}
