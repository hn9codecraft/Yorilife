import { Platform } from 'react-native'
import * as Device from 'expo-device'
import { request } from './client.js'

function deviceName() {
  const name = Device.deviceName || Device.modelName
  if (name) return String(name).slice(0, 80)
  return Platform.OS === 'web' ? 'Yorilife Team (web)' : 'Yorilife Team'
}

export function login({ email, password }) {
  return request('/api/mobile/v1/auth/login', {
    method: 'POST',
    body: { email, password, deviceName: deviceName() },
  })
}

export function logout(token) {
  return request('/api/mobile/v1/auth/logout', { method: 'POST', token })
}

export function fetchDevices(token) {
  return request('/api/mobile/v1/auth/devices', { token }).then((data) => data.devices ?? [])
}

export function logoutDevice(token, tokenId) {
  return request('/api/mobile/v1/auth/logout-device', {
    method: 'POST',
    token,
    body: { tokenId },
  })
}

export function fetchMe(token) {
  return request('/api/mobile/v1/auth/me', { token }).then((data) => data.user ?? data)
}

export function changePassword(token, { currentPassword, newPassword }) {
  return request('/api/mobile/v1/auth/change-password', {
    method: 'POST',
    token,
    body: { currentPassword, newPassword },
  })
}

export function forgotPassword(email) {
  return request('/api/mobile/v1/auth/forgot-password', {
    method: 'POST',
    body: { email },
  })
}
