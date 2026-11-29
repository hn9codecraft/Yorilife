import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import * as Localization from 'expo-localization'
import en from './en.js'
import gu from './gu.js'
import hi from './hi.js'

export const SUPPORTED = ['en', 'gu', 'hi']

export function deviceLanguage() {
  const locales = Localization.getLocales?.() ?? []
  const tag = (locales[0]?.languageCode || '').toLowerCase()
  if (SUPPORTED.includes(tag)) return tag
  return null
}

i18n.use(initReactI18next).init({
  resources: {
    en: { translation: en },
    gu: { translation: gu },
    hi: { translation: hi },
  },
  lng: 'en',
  fallbackLng: 'en',
  interpolation: { escapeValue: false },
  compatibilityJSON: 'v4',
})

export function changeAppLanguage(code) {
  const lng = SUPPORTED.includes(code) ? code : 'en'
  return i18n.changeLanguage(lng)
}

export default i18n
