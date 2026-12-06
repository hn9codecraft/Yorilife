import { useCallback, useState } from 'react'
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useLocalSearchParams } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { EmptyState, ErrorBanner, PageHeader, Screen } from '../../../src/components/ui.js'
import { FigureRow, FigureTable } from '../../../src/components/bonusLayout.js'
import { useSession } from '../../../src/context/SessionContext.js'
import { fetchBonusMonths } from '../../../src/api/app.js'
import { errorText, isAuthFailure } from '../../../src/api/errors.js'
import { useRefreshOnActive } from '../../../src/navigation/refreshOnActive.js'
import { space } from '../../../src/theme/tokens.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../../src/theme/layout.js'

/** One person's completed months (a manager opens this from the team list). */
export default function BonusEmployeeScreen() {
  const { colors } = useTheme()
  const { t } = useTranslation()
  const { employeeId } = useLocalSearchParams()
  const { token, expireAndHold } = useSession()
  const tabBarHeight = useTabBarHeight()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)

  const load = useCallback(async (soft = false) => {
    if (!token || !employeeId) return
    if (!soft) setLoading(true)
    setError('')
    try {
      setData(await fetchBonusMonths(token, employeeId))
    } catch (err) {
      if (isAuthFailure(err)) {
        await expireAndHold(null)
        return
      }
      setData(null)
      setError(errorText(err, t))
    } finally {
      setLoading(false)
      setRefreshing(false)
    }
  }, [token, employeeId, t, expireAndHold])

  useFocusEffect(useCallback(() => { load() }, [load]))
  useRefreshOnActive(load)

  const employee = data?.employee
  const lines = employee ? [[employee.code, employee.designation].filter(Boolean).join(' · ')] : []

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
          {employee ? (
            <PageHeader testID="bonus-employee-header" title={employee.name} lines={lines} subtitle={t('bonus.hint')} />
          ) : null}
          {!data ? null : data.months.length === 0 ? (
            <EmptyState message={t('bonus.noMonths')} />
          ) : (
            <FigureTable testID="bonus-employee-months" firstLabel={t('bonus.month')} totalLabel={t('bonus.total')} totals={data.totals}>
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
