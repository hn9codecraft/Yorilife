import { useCallback, useLayoutEffect, useState } from 'react'
import { useRefreshOnActive } from '../../src/navigation/refreshOnActive.js'
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useNavigation, useRouter } from 'expo-router'
import { AppIcon } from '../../src/theme/icons.js'
import { iconSize } from '../../src/theme/iconMap.js'
import { useTranslation } from 'react-i18next'
import { AppButton, AppText, Card, EmptyState, ErrorBanner, Screen } from '../../src/components/ui.js'
import { useSession } from '../../src/context/SessionContext.js'
import { useNotifications } from '../../src/context/NotificationsContext.js'
import { fetchNotifications, markAllNotificationsRead } from '../../src/api/app.js'
import { badgeLabel, presentNotification } from '../../src/notifications/copy.js'
import { formatDate } from '../../src/utils/format.js'
import { space } from '../../src/theme/tokens.js'
import { useTheme } from '../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../src/theme/layout.js'

export default function NotificationsScreen() {
  const { colors } = useTheme()
  const { t, i18n } = useTranslation()
  const navigation = useNavigation()
  const router = useRouter()
  const tabBarHeight = useTabBarHeight()
  const { token } = useSession()
  const { open, refresh, unreadCount } = useNotifications()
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
      const data = await fetchNotifications(token, { limit: 50 })
      setItems(data.notifications)
      await refresh()
    } catch (err) {
      setError(err.message || t('common.network'))
    } finally {
      setLoading(false)
      setRefreshing(false)
    }
  }, [token, t, refresh])

  useFocusEffect(useCallback(() => { load() }, [load]))
  useRefreshOnActive(load)

  useLayoutEffect(() => {
    navigation.setOptions({
      headerRight: () => unreadCount > 0 ? (
          <Pressable
          onPress={async () => {
            if (!token) return
            try {
              await markAllNotificationsRead(token)
              await load(true)
            } catch (err) {
              setError(err.message || t('common.network'))
            }
          }}
          accessibilityLabel={t('notify.markAll')}
          style={{ paddingHorizontal: space[3] }}
        >
          <AppText size="sm" color={colors.onPrimary}>{t('notify.markAll')}</AppText>
        </Pressable>
      ) : null,
    })
  }, [navigation, unreadCount, token, load, t])

  return (
    <Screen>
      {loading ? (
        <View style={styles.center}><ActivityIndicator color={colors.primary} /></View>
      ) : (
        <ScrollView
          contentContainerStyle={[styles.content, { paddingBottom: tabBarHeight }]}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(true) }} tintColor={colors.primary} />}
        >
          <ErrorBanner message={error} onRetry={() => load()} />
          {items.length === 0 ? <EmptyState message={t('notify.empty')} /> : null}
          {items.map((item) => {
            const copy = presentNotification(item, language)
            return (
              <Pressable
                key={item.id}
                onPress={() => open(item)}
                accessibilityRole="button"
              >
                <Card style={[styles.card, !item.read && { borderColor: colors.primary, borderWidth: 1 }]}>
                  <AppText weight="medium">{t(copy.key, { ...copy.values, defaultValue: item.type })}</AppText>
                  {item.createdAt ? <AppText size="xs" muted>{formatDate(item.createdAt, language)}</AppText> : null}
                </Card>
              </Pressable>
            )
          })}
          <AppButton title={t('common.back')} onPress={() => router.back()} variant="outline" />
        </ScrollView>
      )}
    </Screen>
  )
}

export function NotificationBellButton() {
  const { colors } = useTheme()
  const { t } = useTranslation()
  const router = useRouter()
  const { unreadCount } = useNotifications()
  const badge = badgeLabel(unreadCount)
  return (
    <Pressable
      onPress={() => router.push('/notifications')}
      accessibilityLabel={badge ? `${t('notify.centre')}, ${unreadCount}` : t('notify.centre')}
      style={styles.bell}
      testID="notification-bell"
    >
      <AppIcon name="notifications" size={iconSize.toolbar} color={colors.onPrimary} />
      {badge ? (
        <View style={[styles.badge, { backgroundColor: colors.danger }]}>
          <AppText size="xs" weight="semibold" color={colors.textInverse}>{badge}</AppText>
        </View>
      ) : null}
    </Pressable>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[3] },
  card: { gap: space[1] },
  bell: { marginRight: space[3], padding: space[1] },
  badge: {
    position: 'absolute',
    top: -2,
    right: 4,
    minWidth: 16,
    height: 16,
    paddingHorizontal: 3,
    borderRadius: 8,
    alignItems: 'center',
    justifyContent: 'center',
  },
})
