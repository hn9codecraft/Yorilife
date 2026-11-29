import AsyncStorage from '@react-native-async-storage/async-storage'

const LANGUAGE_KEY = 'ylt_language'

export async function loadLanguage() {
  try {
    return await AsyncStorage.getItem(LANGUAGE_KEY)
  } catch {
    return null
  }
}

export async function saveLanguage(code) {
  await AsyncStorage.setItem(LANGUAGE_KEY, code)
}
