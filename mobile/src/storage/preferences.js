import AsyncStorage from '@react-native-async-storage/async-storage'

const LANGUAGE_KEY = 'ylt_language'
const THEME_KEY = 'ylt_theme'

const THEMES = new Set(['light', 'dark', 'system'])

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

export async function loadTheme() {
  try {
    const value = await AsyncStorage.getItem(THEME_KEY)
    return THEMES.has(value) ? value : null
  } catch {
    return null
  }
}

export async function saveTheme(mode) {
  if (!THEMES.has(mode)) return
  await AsyncStorage.setItem(THEME_KEY, mode)
}
