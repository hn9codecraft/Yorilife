import { useCallback, useLayoutEffect, useState } from 'react'
import { useRefreshOnActive } from '../../src/navigation/refreshOnActive.js'
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useNavigation, useRouter } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { AppButton, AppText, Card, EmptyState, ErrorBanner, Screen } from '../../src/components/ui.js'
import { useSession } from '../../src/context/SessionContext.js'
import { fetchHome, fetchNotifications } from '../../src/api/app.js'
import { clockToday } from '../../src/entry/clock.js'
import { homeBoxes, monthWindows } from '../../src/entry/homeSummary.js'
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
  const [summary, setSummary] = useState(null)
  const [notifications, setNotifications] = useState([])
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)

  const load = useCallback(async (soft = false) => {
    if (!token) return
    if (!soft) setLoading(true)
    setError('')
    try {
      const [homeData, notificationData] = await Promise.all([
        fetchHome(token),
        fetchNotifications(token, { unread: true, limit: 8 }),
      ])
      setMonth(homeData.month)
      setSummary(homeData.summary)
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
  const designation = String(user?.employee?.designation || '').trim()
  const manages = Boolean(summary?.managesTeam)
  const windows = monthWindows(month)
  const today = clockToday()
  const boxes = homeBoxes(summary, unreadCount)
  const statusMessage = month?.locked
    ? t('home.locked')
    : month?.canSubmit
      ? t('home.canSubmit')
      : t('home.between')
  const lead = manages
    ? t('home.approveLead', { day: windows.approveDay, date: formatDate(month?.approveDeadline, language) })
    : t('home.submitLead', { day: windows.submitDay, date: formatDate(month?.submitDeadline, language) })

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
          <View style={styles.greeting}>
            <AppText muted size="sm">{t('home.hello')}</AppText>
            <View style={styles.nameRow}>
              <AppText heading size="2xl" weight="semibold">{name}</AppText>
              {designation ? <AppText size="sm" muted>({designation})</AppText> : null}
            </View>
          </View>

          <Card testID="open-month" style={styles.monthCard}>
            <View style={styles.sectionHead}>
              <AppText size="xs" weight="semibold" muted>{t('home.openMonth')}</AppText>
              <AppText heading size="xl" weight="semibold">{month?.label || formatDate(month?.monthStart, language)}</AppText>
              <AppText size="sm">{statusMessage}</AppText>
            </View>
            <View style={[styles.lead, { backgroundColor: colors.primary50 }]}>
              <AppText size="sm" weight="semibold" color={colors.link}>{lead}</AppText>
            </View>
            <View style={styles.deadlines}>
              <Deadline label={t('home.today')} value={formatDate(today, language)} />
              <Deadline label={t('home.timelineSubmit', { day: windows.submitDay })} value={formatDate(month?.submitDeadline, language)} emphasis={!manages} />
              <Deadline label={t('home.timelineApprove', { day: windows.approveDay })} value={formatDate(month?.approveDeadline, language)} emphasis={manages} />
              <Deadline label={t('home.timelineOffice', { day: windows.officeCloseDay })} value={formatDate(month?.entryLockDate, language)} />
            </View>
            <AppButton title={t('home.goToEntry')} onPress={() => router.push('/(tabs)/entry')} />
          </Card>

          <View style={styles.stats}>
            {boxes.map((box) => (
              <Card key={box.key} style={styles.stat} testID={`home-box-${box.key}`}>
                <AppText size="3xl" weight="semibold" color={box.key === 'notifications' ? colors.info : colors.primary}>{box.value}</AppText>
                <AppText muted size="sm">{t(box.labelKey)}</AppText>
              </Card>
            ))}
          </View>

          <View style={styles.section}>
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
          </View>
        </ScrollView>
      )}
    </Screen>
  )
}

function Deadline({ label, value, emphasis = false }) {
  const { colors } = useTheme()
  return (
    <View style={[styles.deadline, { borderTopColor: colors.border }, emphasis ? { backgroundColor: colors.surfaceMuted } : null]}>
      <AppText size="xs" muted={!emphasis} weight={emphasis ? 'semibold' : 'regular'} style={styles.deadlineLabel}>{label}</AppText>
      <AppText size="sm" weight="medium">{value}</AppText>
    </View>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { paddingHorizontal: space[5], paddingTop: space[5], gap: space[6], paddingBottom: space[12] + space[8] },
  greeting: { gap: space[1] },
  nameRow: { flexDirection: 'row', alignItems: 'baseline', flexWrap: 'wrap', gap: space[2] },
  monthCard: { gap: space[4] },
  sectionHead: { gap: space[1] },
  lead: { borderRadius: 12, paddingHorizontal: space[3], paddingVertical: space[3] },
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
})
