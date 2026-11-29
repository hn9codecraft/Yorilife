import { Redirect } from 'expo-router'
import { ActivityIndicator, View } from 'react-native'
import { useSession } from '../src/context/SessionContext.js'
import { colors } from '../src/theme/tokens.js'

export default function Index() {
  const { ready, language, token, mustChangePassword } = useSession()
  if (!ready) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, alignItems: 'center', justifyContent: 'center' }}>
        <ActivityIndicator color={colors.primary} />
      </View>
    )
  }
  if (!language) return <Redirect href="/language" />
  if (!token) return <Redirect href="/login" />
  if (mustChangePassword) return <Redirect href="/new-password" />
  return <Redirect href="/(tabs)" />
}
