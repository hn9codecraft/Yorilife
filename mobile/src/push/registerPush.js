import Constants from 'expo-constants'
import * as Device from 'expo-device'
import { Platform } from 'react-native'
import { forgetPushToken, registerPushToken } from '../api/app.js'

let currentPushToken = null

/** Public Expo project id. Empty means push registration is skipped. */
export function pushProjectId() {
  const fromEnv = process.env.EXPO_PUBLIC_EAS_PROJECT_ID
  if (typeof fromEnv === 'string' && fromEnv.trim() !== '') return fromEnv.trim()
  const extra = Constants.expoConfig?.extra?.eas?.projectId
  if (typeof extra === 'string' && extra.trim() !== '') return extra.trim()
  const eas = Constants.easConfig?.projectId
  if (typeof eas === 'string' && eas.trim() !== '') return eas.trim()
  return ''
}

/**
 * Ask for a push token and store it for this login. Missing project id,
 * Expo Go limits, or a denied permission leave the in-app list working.
 */
export async function registerDevicePush(authToken) {
  if (!authToken) return { registered: false, reason: 'signed_out' }
  const projectId = pushProjectId()
  if (!projectId) return { registered: false, reason: 'not_configured' }
  let Notifications
  try {
    Notifications = await import('expo-notifications')
  } catch {
    return { registered: false, reason: 'unavailable' }
  }
  try {
    if (Platform.OS === 'android' && Notifications.setNotificationChannelAsync) {
      await Notifications.setNotificationChannelAsync('default', {
        name: 'Yorilife Team',
        importance: Notifications.AndroidImportance?.DEFAULT ?? 3,
      })
    }
    const current = await Notifications.getPermissionsAsync()
    let status = current.status
    if (status !== 'granted') {
      const asked = await Notifications.requestPermissionsAsync()
      status = asked.status
    }
    if (status !== 'granted') return { registered: false, reason: 'denied' }
    const token = await Notifications.getExpoPushTokenAsync({ projectId })
    const value = token?.data
    if (!value) return { registered: false, reason: 'no_token' }
    currentPushToken = value
    const platform = Platform.OS === 'ios' || Platform.OS === 'android' ? Platform.OS : 'unknown'
    await registerPushToken(authToken, {
      token: value,
      platform,
      deviceName: Device.modelName || Device.deviceName || undefined,
    })
    return { registered: true }
  } catch {
    return { registered: false, reason: 'unavailable' }
  }
}

/** Drop this device's push token. The server also drops it when the login is revoked. */
export async function forgetDevicePush(authToken) {
  const value = currentPushToken
  currentPushToken = null
  if (!authToken || !value) return
  try {
    await forgetPushToken(authToken, value)
  } catch {
    // Sign-out still revokes the device login, which removes the stored token.
  }
}
