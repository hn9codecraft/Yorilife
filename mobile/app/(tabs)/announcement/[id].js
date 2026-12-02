import { useCallback, useState } from 'react'
import { ActivityIndicator, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useLocalSearchParams } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { SafeAreaView } from 'react-native-safe-area-context'
import { AppText, Card, ErrorBanner, Screen } from '../../../src/components/ui.js'
import { useSession } from '../../../src/context/SessionContext.js'
import { fetchAnnouncement } from '../../../src/api/app.js'
import { formatDate } from '../../../src/utils/format.js'
import { space } from '../../../src/theme/tokens.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../../src/theme/layout.js'

export default function AnnouncementDetailScreen() {
  const { colors } = useTheme()
  const { id } = useLocalSearchParams()
  const { t, i18n } = useTranslation()
  const tabBarHeight = useTabBarHeight()
  const { token } = useSession()
  const language = i18n.resolvedLanguage || 'en'
  const [item, setItem] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)

  const load = useCallback(async () => {
    if (!token || !id) return
    setLoading(true)
    setError('')
    try {
      setItem(await fetchAnnouncement(token, id))
    } catch (err) {
      setError(err.message || t('common.network'))
    } finally {
      setLoading(false)
    }
  }, [token, id, t])

  useFocusEffect(useCallback(() => { load() }, [load]))

  return (
    <Screen>
      <SafeAreaView style={{ flex: 1 }} edges={['left', 'right']}>
        {loading ? (
          <View style={styles.center}><ActivityIndicator color={colors.primary} /></View>
        ) : (
          <ScrollView contentContainerStyle={[styles.content, { paddingBottom: tabBarHeight }]}>
            <ErrorBanner message={error} onRetry={load} />
            {item ? (
              <Card style={{ gap: space[3] }}>
                <AppText heading size="xl" weight="semibold">{item.title}</AppText>
                <AppText size="xs" muted>{formatDate(item.publishedAt, language)}</AppText>
                <AppText>{item.bodyText || item.excerpt || ''}</AppText>
              </Card>
            ) : null}
          </ScrollView>
        )}
      </SafeAreaView>
    </Screen>
  )
}

const styles = StyleSheet.create({
  bar: { paddingHorizontal: space[4], paddingVertical: space[3] },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], paddingBottom: space[12] },
})
