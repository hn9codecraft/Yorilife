import { useCallback, useState } from 'react'
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useRouter } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { EmptyState, ErrorBanner, PageHeader, Screen } from '../../../src/components/ui.js'
import { FigureRow, FigureTable } from '../../../src/components/bonusLayout.js'
import { useSession } from '../../../src/context/SessionContext.js'
import { fetchBonusSummary } from '../../../src/api/app.js'
import { errorText, isAuthFailure } from '../../../src/api/errors.js'
import { useRefreshOnActive } from '../../../src/navigation/refreshOnActive.js'
import { space } from '../../../src/theme/tokens.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../../src/theme/layout.js'

/** Employee: completed months of this financial year. Manager: the team, then a person's months. */
export default function BonusScreen() {
  const { colors } = useTheme()
  const { t } = useTranslation()
  const { token, expireAndHold } = useSession()
  const router = useRouter()
  const tabBarHeight = useTabBarHeight()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)

  const load = useCallback(async (soft = false) => {
    if (!token) return
    if (!soft) setLoading(true)
    setError('')
    try {
      setData(await fetchBonusSummary(token))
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
  }, [token, t, expireAndHold])

  useFocusEffect(useCallback(() => { load() }, [load]))
  useRefreshOnActive(load)

  const manager = Boolean(data?.isManager && data?.team)
  const employees = manager ? data.team.employees : []

  return (
    <Screen>
      {loading ? (
        <View style={styles.center}><ActivityIndicator color={colors.primary} /></View>
      ) : (
        <ScrollView
          contentContainerStyle={[styles.content, { paddingBottom: tabBarHeight + space[4] }]}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(true) }} tintColor={colors.primary} />}
        >
          <ErrorBanner message={error} onRetry={load} />
          <PageHeader
            testID="bonus-header"
            title={t('bonus.title')}
            subtitle={manager ? t('bonus.teamHint') : t('bonus.hint')}
          />
          {!data ? null : manager ? (
            employees.length === 0 ? (
              <EmptyState message={t('bonus.noEmployees')} />
            ) : (
              <FigureTable testID="bonus-team" firstLabel={t('bonus.employee')} totalLabel={t('bonus.teamTotal')} totals={data.team.totals}>
                {employees.map((row, index) => (
                  <FigureRow
                    key={row.employeeId ?? index}
                    first={index === 0}
                    testID={`bonus-employee-${row.employeeId}`}
                    title={row.name}
                    badge={row.isSelf ? t('bonus.you') : ''}
                    subtitle={[row.code, row.designation].filter(Boolean).join(' · ')}
                    secQty={row.secQty}
                    closingStock={row.closingStock}
                    onPress={() => router.push(`/(tabs)/bonus/${row.employeeId}`)}
                  />
                ))}
              </FigureTable>
            )
          ) : data.months.length === 0 ? (
            <EmptyState message={t('bonus.noMonths')} />
          ) : (
            <FigureTable testID="bonus-months" firstLabel={t('bonus.month')} totalLabel={t('bonus.total')} totals={data.totals}>
              {data.months.map((row, index) => (
                <FigureRow
                  key={row.month || index}
                  first={index === 0}
                  testID={`bonus-month-${row.month}`}
                  title={row.label}
                  secQty={row.secQty}
                  closingStock={row.closingStock}
                />
              ))}
            </FigureTable>
          )}
        </ScrollView>
      )}
    </Screen>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[4] },
})
