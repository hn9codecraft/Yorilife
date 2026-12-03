import { useCallback, useLayoutEffect, useState } from 'react'
import { useRefreshOnActive } from '../../src/navigation/refreshOnActive.js'
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useNavigation, useRouter } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { AppButton, AppText, Card, EmptyState, ErrorBanner, Screen } from '../../src/components/ui.js'
import { useSession } from '../../src/context/SessionContext.js'
import { fetchMonth, fetchNotifications, fetchStockists } from '../../src/api/app.js'
import { formatDate } from '../../src/utils/format.js'
import { space } from '../../src/theme/tokens.js'
import { useTheme } from '../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../src/theme/layout.js'
import { useNotifications } from '../../src/context/NotificationsContext.js'
import { presentNotification } from '../../src/notifications/copy.js'
import { NotificationBellButton } from './notifications.js'

export default function HomeScreen() {
  const { colors } = useTheme()
  const { t, i18n } = useTranslation()
  const tabBarHeight = useTabBarHeight()
  const { token, user } = useSession()
  const router = useRouter()
  const navigation = useNavigation()
  const { open, unreadCount, refresh } = useNotifications()
  const language = i18n.resolvedLanguage || 'en'
  const [month, setMonth] = useState(null)
  const [stockists, setStockists] = useState([])
  const [notifications, setNotifications] = useState([])
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)

  const load = useCallback(async (soft = false) => {
    if (!token) return
    if (!soft) setLoading(true)
    setError('')
    try {
      const [monthData, stockistData, notificationData] = await Promise.all([
        fetchMonth(token),
        fetchStockists(token),
        fetchNotifications(token, { unread: true, limit: 8 }),
      ])
      setMonth(monthData)
      setStockists(stockistData)
      setNotifications(notificationData.notifications)
      refresh()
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
    navigation.setOptions({ headerRight: () => <NotificationBellButton /> })
  }, [navigation, unreadCount])

  const name = user?.employee?.name || user?.name || ''
  const statusMessage = month?.locked
    ? t('home.locked')
    : month?.canSubmit
      ? t('home.canSubmit')
      : t('home.between')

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
          <AppText muted size="sm">{t('home.hello')}</AppText>
          <AppText heading size="2xl" weight="semibold">{name}</AppText>

          <Card style={{ gap: space[3] }}>
            <AppText size="xs" weight="semibold" muted>{t('home.openMonth')}</AppText>
            <AppText heading size="xl" weight="semibold">{month?.label || formatDate(month?.monthStart, language)}</AppText>
            <AppText size="sm">{statusMessage}</AppText>
            <View style={styles.deadlines}>
              <Deadline label={t('home.today')} value={formatDate(month?.today, language)} />
              <Deadline label={t('home.submitBy')} value={formatDate(month?.submitDeadline, language)} />
              <Deadline label={t('home.approveBy')} value={formatDate(month?.approveDeadline, language)} />
              <Deadline label={t('home.lockBy')} value={formatDate(month?.entryLockDate, language)} />
            </View>
            <AppButton title={t('home.goToEntry')} onPress={() => router.push('/(tabs)/entry')} />
          </Card>

          <View style={styles.stats}>
            <Card style={styles.stat}>
              <AppText size="3xl" weight="semibold" color={colors.primary}>{stockists.length}</AppText>
              <AppText muted size="sm">{t('home.stockists')}</AppText>
            </Card>
            <Card style={styles.stat}>
              <AppText size="3xl" weight="semibold" color={colors.info}>{unreadCount}</AppText>
              <AppText muted size="sm">{t('home.notifications')}</AppText>
            </Card>
          </View>

          <Pressable onPress={() => router.push('/notifications')} accessibilityRole="button">
            <AppText heading size="lg" weight="semibold">{t('home.notifications')}</AppText>
          </Pressable>
          {notifications.length === 0 ? (
            <EmptyState message={t('home.noNotifications')} />
          ) : notifications.map((item) => {
            const copy = presentNotification(item, language)
            return (
              <Pressable key={item.id} onPress={() => open(item)} accessibilityRole="button">
                <Card style={{ gap: space[1] }}>
                  <AppText weight="medium">{t(copy.key, { ...copy.values, defaultValue: item.type })}</AppText>
                  {item.createdAt ? <AppText size="xs" muted>{formatDate(item.createdAt, language)}</AppText> : null}
                </Card>
              </Pressable>
            )
          })}
        </ScrollView>
      )}
    </Screen>
  )
}

function Deadline({ label, value }) {
  const { colors } = useTheme()
  return (
    <View style={[styles.deadline, { borderTopColor: colors.border }]}>
      <AppText size="xs" muted>{label}</AppText>
      <AppText size="sm" weight="medium">{value}</AppText>
    </View>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[4], paddingBottom: space[12] + space[8] },
  deadlines: { gap: space[2] },
  deadline: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    gap: space[3],
    paddingVertical: space[1],
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  stats: { flexDirection: 'row', gap: space[3] },
  stat: { flex: 1, alignItems: 'flex-start', gap: space[1] },
})
