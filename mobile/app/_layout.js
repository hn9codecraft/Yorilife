import { useEffect } from 'react'
import { ActivityIndicator, Platform, View } from 'react-native'
import { Stack, useRouter, useSegments } from 'expo-router'
import { StatusBar } from 'expo-status-bar'
import { SafeAreaProvider } from 'react-native-safe-area-context'
import { useFonts } from 'expo-font'
import {
  Poppins_400Regular,
  Poppins_500Medium,
  Poppins_600SemiBold,
  Poppins_700Bold,
} from '@expo-google-fonts/poppins'
import {
  NotoSansGujarati_400Regular,
  NotoSansGujarati_500Medium,
  NotoSansGujarati_600SemiBold,
  NotoSansGujarati_700Bold,
} from '@expo-google-fonts/noto-sans-gujarati'
import {
  NotoSansDevanagari_400Regular,
  NotoSansDevanagari_500Medium,
  NotoSansDevanagari_600SemiBold,
  NotoSansDevanagari_700Bold,
} from '@expo-google-fonts/noto-sans-devanagari'
import { SessionProvider, useSession } from '../src/context/SessionContext.js'
import { NotificationsProvider } from '../src/context/NotificationsContext.js'
import { colors } from '../src/theme/tokens.js'
import '../src/i18n/index.js'

if (Platform.OS === 'web' && typeof document !== 'undefined' && !document.getElementById('ylt-root-css')) {
  const style = document.createElement('style')
  style.id = 'ylt-root-css'
  style.textContent = 'html,body,#root{height:100%;height:100dvh;margin:0;padding:0;overflow:hidden;background:#0e1419;}'
  document.head.appendChild(style)
}


function Gate() {
  const { ready, language, token, mustChangePassword } = useSession()
  const segments = useSegments()
  const router = useRouter()

  useEffect(() => {
    if (!ready) return
    const root = segments[0]
    const onLanguage = root === 'language'
    const onLogin = root === 'login' || root === 'forgot-password'
    const onNewPassword = root === 'new-password'
    const onTabs = root === '(tabs)'
    const onAnnouncement = root === 'announcement'

    if (!language) {
      if (!onLanguage) router.replace('/language')
      return
    }
    if (!token) {
      if (!onLogin && !onLanguage) router.replace('/login')
      return
    }
    if (mustChangePassword) {
      if (!onNewPassword) router.replace('/new-password')
      return
    }
    if (onLogin || onNewPassword || !root) {
      router.replace('/(tabs)')
    }
    if (onLanguage && token && !mustChangePassword && !onTabs && !onAnnouncement) {
      // Language can be opened from Profile; only bounce from first-run when already fully signed in
      // and somehow landed here without choosing to. Keep /language reachable from profile via push.
    }
  }, [ready, language, token, mustChangePassword, segments, router])

  return (
    <NotificationsProvider>
      <Stack
        screenOptions={{
          headerShown: false,
          contentStyle: { backgroundColor: colors.background },
          animation: 'fade',
        }}
      />
    </NotificationsProvider>
  )
}

export default function RootLayout() {
  const [fontsLoaded] = useFonts({
    Poppins_400Regular,
    Poppins_500Medium,
    Poppins_600SemiBold,
    Poppins_700Bold,
    NotoSansGujarati_400Regular,
    NotoSansGujarati_500Medium,
    NotoSansGujarati_600SemiBold,
    NotoSansGujarati_700Bold,
    NotoSansDevanagari_400Regular,
    NotoSansDevanagari_500Medium,
    NotoSansDevanagari_600SemiBold,
    NotoSansDevanagari_700Bold,
  })

  if (!fontsLoaded) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, alignItems: 'center', justifyContent: 'center' }}>
        <ActivityIndicator color={colors.primary} />
      </View>
    )
  }

  return (
    <SafeAreaProvider>
      <StatusBar style="light" />
      <SessionProvider>
        <Gate />
      </SessionProvider>
    </SafeAreaProvider>
  )
}
