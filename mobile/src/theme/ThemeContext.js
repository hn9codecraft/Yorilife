import { createContext, useContext, useEffect, useMemo, useState } from 'react'
import { Platform, useColorScheme } from 'react-native'
import { palettes } from './tokens.js'
import { loadTheme, saveTheme } from '../storage/preferences.js'

const ThemeContext = createContext({
  colors: palettes.dark,
  mode: 'dark',
  preference: 'dark',
  setPreference: () => {},
})

export function ThemeProvider({ children }) {
  const system = useColorScheme()
  const [preference, setPreferenceState] = useState('dark')

  useEffect(() => {
    let cancelled = false
    loadTheme().then((stored) => {
      if (!cancelled && stored) setPreferenceState(stored)
    })
    return () => { cancelled = true }
  }, [])

  const mode = preference === 'system' ? (system === 'light' ? 'light' : 'dark') : preference
  const colors = palettes[mode] || palettes.dark

  useEffect(() => {
    if (Platform.OS !== 'web' || typeof document === 'undefined') return
    const css = `html,body,#root{height:100%;height:100dvh;margin:0;padding:0;overflow:hidden;background:${colors.background};}`
    let style = document.getElementById('ylt-root-css')
    if (!style) {
      style = document.createElement('style')
      style.id = 'ylt-root-css'
      document.head.appendChild(style)
    }
    style.textContent = css
    document.documentElement.dataset.theme = mode
    document.documentElement.style.colorScheme = mode
  }, [colors.background, mode])

  const value = useMemo(() => ({
    colors,
    mode,
    preference,
    setPreference: (next) => {
      const choice = next === 'light' || next === 'system' ? next : 'dark'
      setPreferenceState(choice)
      saveTheme(choice).catch(() => {})
    },
  }), [colors, mode, preference])

  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>
}

export function useTheme() {
  return useContext(ThemeContext)
}
