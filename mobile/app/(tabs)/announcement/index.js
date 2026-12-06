import { useCallback, useState } from 'react'
import { useRefreshOnActive } from '../../../src/navigation/refreshOnActive.js'
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useRouter } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { AppText, Card, EmptyState, ErrorBanner, Screen } from '../../../src/components/ui.js'
import { useSession } from '../../../src/context/SessionContext.js'
import { useNotifications } from '../../../src/context/NotificationsContext.js'
import { fetchAnnouncements } from '../../../src/api/app.js'
import { errorText, isAuthFailure } from '../../../src/api/errors.js'
import { formatDate } from '../../../src/utils/format.js'
import { radius, space } from '../../../src/theme/tokens.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../../src/theme/layout.js'

export default function AnnouncementScreen() {
  const { colors } = useTheme()
  const { t, i18n } = useTranslation()
  const tabBarHeight = useTabBarHeight()
  const { token, expireAndHold } = useSession()
  const { refresh: refreshNotes } = useNotifications()
  const router = useRouter()
  const language = i18n.resolvedLanguage || 'en'
  const [items, setItems] = useState([])
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)

  const load = useCallback(async (soft = false) => {
    if (!token) return
    if (!soft) setLoading(true)
    setError('')
    try {
      setItems(await fetchAnnouncements(token))
      refreshNotes()
    } catch (err) {
      if (isAuthFailure(err)) {
        await expireAndHold(null)
        return
      }
      setError(errorText(err, t))
    } finally {
      setLoading(false)
      setRefreshing(false)
    }
  }, [token, t, refreshNotes, expireAndHold])

  useFocusEffect(useCallback(() => { load() }, [load]))
  useRefreshOnActive(load)

  return (
    <Screen>
      {loading ? (
        <View style={styles.center}><ActivityIndicator color={colors.primary} /></View>
      ) : (
        <ScrollView
          contentContainerStyle={[styles.content, { paddingBottom: tabBarHeight }]}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(true) }} tintColor={colors.primary} />}
        >
          <ErrorBanner message={error} onRetry={load} />
          {items.length === 0 ? (
            <EmptyState message={t('announcement.empty')} />
          ) : items.map((item) => (
            <Pressable
              key={item.id}
              testID={`announcement-${item.id}`}
              onPress={() => router.push(`/(tabs)/announcement/${item.id}`)}
              accessibilityRole="button"
            >
              <Card style={{ gap: space[2] }}>
                <View style={styles.row}>
                  <AppText heading weight="semibold" style={{ flex: 1 }}>{item.title}</AppText>
                  {item.pinned ? (
                    <View style={[styles.pin, { backgroundColor: colors.warningBg }]}>
                      <AppText size="xs" weight="semibold" color={colors.warningText}>{t('announcement.pinned')}</AppText>
                    </View>
                  ) : null}
                </View>
                {item.excerpt ? <AppText muted size="sm">{item.excerpt}</AppText> : null}
                <AppText size="xs" subtle>{formatDate(item.publishedAt, language)}</AppText>
              </Card>
            </Pressable>
          ))}
        </ScrollView>
      )}
    </Screen>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[3], paddingBottom: space[12] },
  row: { flexDirection: 'row', alignItems: 'center', gap: space[2] },
  pin: {
    borderRadius: radius.pill,
    paddingHorizontal: space[2],
    paddingVertical: space[0.5],
  },
})
