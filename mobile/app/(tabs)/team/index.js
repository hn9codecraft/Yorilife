import { useCallback, useState } from 'react'
import { useRefreshOnActive } from '../../../src/navigation/refreshOnActive.js'
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useRouter } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { AppText, Card, EmptyState, ErrorBanner, PageHeader, Screen, StatusBadge } from '../../../src/components/ui.js'
import { useSession } from '../../../src/context/SessionContext.js'
import { useNotifications } from '../../../src/context/NotificationsContext.js'
import { fetchTeam } from '../../../src/api/app.js'
import { memberCounts, memberStatus } from '../../../src/team/summary.js'
import { errorText, isAuthFailure } from '../../../src/api/errors.js'
import { formatDate } from '../../../src/utils/format.js'
import { space } from '../../../src/theme/tokens.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../../src/theme/layout.js'

export default function TeamScreen() {
  const { colors } = useTheme()
  const { t, i18n } = useTranslation()
  const language = i18n.resolvedLanguage || 'en'
  const { token, expireAndHold } = useSession()
  const { refresh: refreshNotes } = useNotifications()
  const router = useRouter()
  const tabBarHeight = useTabBarHeight()
  const [month, setMonth] = useState(null)
  const [members, setMembers] = useState([])
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)

  const load = useCallback(async (soft = false) => {
    if (!token) return
    if (!soft) setLoading(true)
    setError('')
    try {
      const data = await fetchTeam(token)
      setMonth(data?.month || null)
      setMembers(Array.isArray(data?.members) ? data.members : [])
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
  }, [token, t, expireAndHold, refreshNotes])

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
          {month ? (
            <PageHeader
              testID="team-header"
              title={month.label || formatDate(month.monthStart, language)}
              subtitle={t('team.hint')}
            />
          ) : null}
          {members.length === 0 ? (
            <EmptyState message={t('team.empty')} />
          ) : members.map((member) => {
            const counts = memberCounts(member)
            const summary = [
              counts.submitted ? t('team.countSubmitted', { count: counts.submitted }) : null,
              counts.pending ? t('team.countPending', { count: counts.pending }) : null,
            ].filter(Boolean).join(' · ')
            return (
              <Pressable
                key={member.id}
                testID={`team-member-${member.employeeCode || member.id}`}
                onPress={() => router.push(`/(tabs)/team/${member.id}`)}
              >
                <Card style={{ gap: space[1] }}>
                  <View style={styles.memberHead}>
                    <AppText weight="semibold" size="md" style={{ flex: 1 }}>{member.name}</AppText>
                    <View testID={`team-member-status-${member.employeeCode || member.id}`}>
                      <StatusBadge status={memberStatus(member)} />
                    </View>
                  </View>
                  <AppText muted size="sm">{[member.employeeCode, member.designation].filter(Boolean).join(' · ')}</AppText>
                  {summary ? <AppText size="sm">{summary}</AppText> : null}
                </Card>
              </Pressable>
            )
          })}
        </ScrollView>
      )}
    </Screen>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[4] },
  memberHead: { flexDirection: 'row', alignItems: 'center', gap: space[2] },
})
