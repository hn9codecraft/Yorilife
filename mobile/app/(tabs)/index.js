import { useCallback, useLayoutEffect, useState } from 'react'
import { useRefreshOnActive } from '../../src/navigation/refreshOnActive.js'
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useNavigation, useRouter } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { AppButton, AppText, Card, EmptyState, ErrorBanner, PageHeader, Screen } from '../../src/components/ui.js'
import { AppIcon } from '../../src/theme/icons.js'
import { iconSize } from '../../src/theme/iconMap.js'
import { useSession } from '../../src/context/SessionContext.js'
import { errorText, isAuthFailure } from '../../src/api/errors.js'
import { fetchBonusSummary, fetchHome, fetchNotifications } from '../../src/api/app.js'
import { clockToday } from '../../src/entry/clock.js'
import { homeBoxes } from '../../src/entry/homeSummary.js'
import { submitDeadline } from '../../src/entry/deadline.js'
import { monthStatusKey } from '../../src/entry/window.js'
import { formatDate } from '../../src/utils/format.js'
import { space } from '../../src/theme/tokens.js'
import { useTheme } from '../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../src/theme/layout.js'
import { useNotifications } from '../../src/context/NotificationsContext.js'
import { NotificationRow } from '../../src/components/notificationRow.js'
import { ICON_LABEL_GAP } from '../../src/theme/align.js'
import { NotificationBellButton } from './notifications.js'

export default function HomeScreen() {
  const { colors } = useTheme()
  const { t, i18n } = useTranslation()
  const tabBarHeight = useTabBarHeight()
  const { token, user, expireAndHold } = useSession()
  const router = useRouter()
  const navigation = useNavigation()
  const { open, unreadCount, refresh } = useNotifications()
  const language = i18n.resolvedLanguage || 'en'
  const [month, setMonth] = useState(null)
  const [summary, setSummary] = useState(null)
  const [notifications, setNotifications] = useState([])
  const [bonus, setBonus] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)

  const load = useCallback(async (soft = false) => {
    if (!token) return
    if (!soft) setLoading(true)
    setError('')
    try {
      const [homeData, notificationData, bonusData] = await Promise.all([
        fetchHome(token),
        fetchNotifications(token, { unread: true, limit: 8 }),
        // Bonus figures must never break Home: on any failure the two boxes show 0.
        fetchBonusSummary(token).catch(() => null),
      ])
      setBonus(bonusData)
      setMonth(homeData.month)
      setSummary(homeData.summary)
      setNotifications(notificationData.notifications)
      refresh()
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
  }, [token, t, refresh, expireAndHold])

  useFocusEffect(useCallback(() => { load() }, [load]))
  useRefreshOnActive(load)

  useLayoutEffect(() => {
    navigation.setOptions({ headerRight: () => <NotificationBellButton /> })
  }, [navigation, unreadCount])

  const name = user?.employee?.name || user?.name || ''
  const designation = String(user?.employee?.designation || '').trim()
  const today = clockToday()
  const boxes = homeBoxes(summary, unreadCount, bonus)
  const statusMessage = t(monthStatusKey(month))
  // Off unless the backend turns on the 1st–3rd deadline (GET /month deadline.enabled).
  const deadline = submitDeadline(month)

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
          <PageHeader
            testID="home-hello"
            kicker={t('home.hello')}
            title={name}
            titleSuffix={designation ? `(${designation})` : ''}
          />

          <View style={styles.stats}>
            {boxes.map((box) => {
              const tone = box.key === 'notifications' ? colors.info : colors.primary
              const content = (
                <>
                  <AppText size="3xl" weight="semibold" color={tone} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.6}>{box.value}</AppText>
                  <View style={styles.statLabel}>
                    <AppIcon name={box.icon} size={iconSize.md} color={tone} />
                    <AppText muted size="sm">{t(box.labelKey)}</AppText>
                  </View>
                </>
              )
              if (!box.route) {
                return <Card key={box.key} style={styles.stat} testID={`home-box-${box.key}`}>{content}</Card>
              }
              return (
                <Pressable
                  key={box.key}
                  accessibilityRole="button"
                  accessibilityLabel={t(box.labelKey)}
                  testID={`home-box-${box.key}`}
                  onPress={() => router.navigate(box.route)}
                  style={({ pressed }) => [styles.statPress, { opacity: pressed ? 0.8 : 1 }]}
                >
                  <Card style={styles.statFill}>{content}</Card>
                </Pressable>
              )
            })}
          </View>

          <Card testID="open-month" style={styles.monthCard}>
            <View style={styles.sectionHead}>
              <AppText size="xs" weight="semibold" muted>{t('home.openMonth')}</AppText>
              <AppText heading size="xl" weight="semibold">{month?.label || formatDate(month?.monthStart, language)}</AppText>
              <AppText size="sm">{statusMessage}</AppText>
            </View>
            <View style={styles.deadlines}>
              <Deadline label={t('home.today')} value={formatDate(today, language)} />
              {deadline ? (
                <Deadline testID="home-deadline" label={t('home.deadlineSubmit', deadline)} value={formatDate(month?.submitDeadline, language)} />
              ) : null}
            </View>
            <AppButton title={t('home.goToEntry')} onPress={() => router.push('/(tabs)/entry')} />
          </Card>

          <View style={styles.section}>
          <Pressable onPress={() => router.push('/notifications')} accessibilityRole="button">
            <AppText heading size="lg" weight="semibold">{t('home.notifications')}</AppText>
          </Pressable>
          {notifications.length === 0 ? (
            <EmptyState message={t('home.noNotifications')} />
          ) : notifications.map((item) => (
            <NotificationRow key={item.id} item={item} language={language} onPress={() => open(item)} />
          ))}
          </View>
        </ScrollView>
      )}
    </Screen>
  )
}

/** A date row in the open-month card: Today, and the submit deadline only when it is switched on. */
function Deadline({ label, value, testID }) {
  const { colors } = useTheme()
  return (
    <View testID={testID} style={[styles.deadline, { borderTopColor: colors.border }]}>
      <AppText size="xs" muted style={styles.deadlineLabel}>{label}</AppText>
      <AppText size="sm" weight="medium">{value}</AppText>
    </View>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { paddingHorizontal: space[5], paddingTop: space[5], gap: space[6], paddingBottom: space[12] + space[8] },
  monthCard: { gap: space[4] },
  sectionHead: { gap: space[1] },
  section: { gap: space[3] },
  deadlines: { gap: space[2] },
  deadline: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    gap: space[3],
    paddingVertical: space[2],
    paddingHorizontal: space[2],
    borderTopWidth: StyleSheet.hairlineWidth,
    borderRadius: 8,
  },
  deadlineLabel: { flex: 1 },
  stats: { flexDirection: 'row', flexWrap: 'wrap', gap: space[3] },
  stat: { flexGrow: 1, flexBasis: '46%', alignItems: 'flex-start', gap: space[1], minWidth: 140 },
  statPress: { flexGrow: 1, flexBasis: '46%', minWidth: 140 },
  statFill: { alignItems: 'flex-start', gap: space[1] },
  statLabel: { flexDirection: 'row', alignItems: 'center', gap: ICON_LABEL_GAP, minWidth: 0 },
})
