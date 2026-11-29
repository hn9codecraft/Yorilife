import { Platform } from 'react-native'
import * as SecureStore from 'expo-secure-store'

const TOKEN_KEY = 'ylt_token'

function webStore() {
  try {
    return globalThis.localStorage ?? null
  } catch {
    return null
  }
}

export async function loadToken() {
  if (Platform.OS === 'web') {
    return webStore()?.getItem(TOKEN_KEY) ?? null
  }
  return SecureStore.getItemAsync(TOKEN_KEY)
}

export async function saveToken(token) {
  if (Platform.OS === 'web') {
    const store = webStore()
    if (token) store?.setItem(TOKEN_KEY, token)
    else store?.removeItem(TOKEN_KEY)
    return
  }
  if (token) {
    await SecureStore.setItemAsync(TOKEN_KEY, token)
  } else {
    await SecureStore.deleteItemAsync(TOKEN_KEY)
  }
}

export async function clearToken() {
  await saveToken(null)
}
