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

const DEFAULT_TIMEOUT_MS = 20000

function delay(ms) {
  return new Promise((resolve) => {
    setTimeout(resolve, ms)
  })
}

export async function request(path, options = {}) {
  try {
    return await requestOnce(path, options)
  } catch (error) {
    const method = options.method || 'GET'
    const retryable = error instanceof ApiError && (error.code === 'network' || error.code === 'timeout')
    if (method === 'GET' && retryable && !options.retried) {
      await delay(400)
      return request(path, { ...options, retried: true })
    }
    throw error
  }
}

async function requestOnce(path, { method = 'GET', token, body, formData, headers, timeoutMs } = {}) {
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

  const controller = new AbortController()
  const timer = setTimeout(() => controller.abort(), timeoutMs || DEFAULT_TIMEOUT_MS)
  init.signal = controller.signal

  let response
  try {
    response = await fetch(url, init)
  } catch (error) {
    const aborted = error?.name === 'AbortError'
    throw new ApiError({
      code: aborted ? 'timeout' : 'network',
      message: aborted
        ? 'The office server took too long to answer. Check your connection and try again.'
        : 'Cannot reach the office server. Check your connection and try again.',
      status: 0,
    })
  } finally {
    clearTimeout(timer)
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
