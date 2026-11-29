import { Platform } from 'react-native'
import Constants from 'expo-constants'

export class ApiError extends Error {
  constructor({ code, message, details, status }) {
    super(message || 'Something went wrong.')
    this.name = 'ApiError'
    this.code = code || 'unknown'
    this.details = details || {}
    this.status = status || 0
  }
}

function expoLanOrigin() {
  const hostUri = Constants.expoConfig?.hostUri
    || Constants.linkingUri
    || Constants.experienceUrl
    || ''
  const match = String(hostUri).match(/(\d+\.\d+\.\d+\.\d+)/)
  return match ? `http://${match[1]}:8000` : null
}

export function apiOrigin() {
  const fromEnv = process.env.EXPO_PUBLIC_API_URL
  if (fromEnv && String(fromEnv).trim()) {
    return String(fromEnv).trim().replace(/\/$/, '')
  }
  const extra = Constants.expoConfig?.extra?.apiUrl
  if (extra && String(extra).trim()) {
    return String(extra).trim().replace(/\/$/, '')
  }
  if (Platform.OS === 'web') {
    return ''
  }
  return expoLanOrigin() || (Platform.OS === 'android' ? 'http://10.0.2.2:8000' : 'http://127.0.0.1:8000')
}

async function parseBody(response) {
  const text = await response.text()
  if (!text) return null
  try {
    return JSON.parse(text)
  } catch {
    return null
  }
}

export async function request(path, { method = 'GET', token, body, formData, headers } = {}) {
  const url = `${apiOrigin()}${path}`
  const nextHeaders = {
    Accept: 'application/json',
    ...(headers || {}),
  }
  if (token) {
    nextHeaders.Authorization = `Bearer ${token}`
  }
  const testToday = process.env.EXPO_PUBLIC_TEST_TODAY
  if (testToday && String(testToday).trim()) {
    nextHeaders['X-Test-Today'] = String(testToday).trim()
  }

  const init = { method, headers: nextHeaders }
  if (formData) {
    init.body = formData
  } else if (body !== undefined) {
    nextHeaders['Content-Type'] = 'application/json'
    init.body = JSON.stringify(body)
  }

  let response
  try {
    response = await fetch(url, init)
  } catch {
    throw new ApiError({
      code: 'network',
      message: 'Cannot reach the office server. Check your connection and try again.',
      status: 0,
    })
  }

  const payload = await parseBody(response)
  if (response.ok && payload?.success !== false) {
    return payload?.data ?? payload
  }

  const error = payload?.error || {}
  throw new ApiError({
    code: error.code || 'http_error',
    message: error.message || `Request failed (${response.status}).`,
    details: error.details || {},
    status: response.status,
  })
}
