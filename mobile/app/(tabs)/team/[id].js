import { useCallback, useEffect, useRef, useState } from 'react'
import { useRefreshOnActive } from '../../../src/navigation/refreshOnActive.js'
import { SCROLL_DELAY_MS, scrollRowIntoView } from '../../../src/navigation/scrollToRow.js'
import { entryFocusFromParams, productMatchesFocus } from '../../../src/entry/focus.js'
import { autoOpenStockistId, nextOpenStockistId } from '../../../src/entry/accordion.js'
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useLocalSearchParams } from 'expo-router'
import { useTranslation } from 'react-i18next'
import {
  AppField,
  AppText,
  EmptyState,
  ErrorBanner,
  PageHeader,
  Screen,
} from '../../../src/components/ui.js'
import { ProductRow, ProductTitle, StockistAccordion } from '../../../src/components/entryLayout.js'
import { useSession } from '../../../src/context/SessionContext.js'
import { useNotifications } from '../../../src/context/NotificationsContext.js'
import { fetchTeamMember } from '../../../src/api/app.js'
import { teamProductView } from '../../../src/team/summary.js'
import { errorText, isAuthFailure } from '../../../src/api/errors.js'
import { space } from '../../../src/theme/tokens.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../../src/theme/layout.js'

/** Read-only view of one team member's figures. A manager (or Super Admin) sees each product's
 *  submitted Sec. Qty and Closing Stock and a Pending / Submitted badge, and cannot change anything. */
export default function TeamMemberScreen() {
  const { colors } = useTheme()
  const params = useLocalSearchParams()
  const { id } = params
  const employeeId = Array.isArray(id) ? id[0] : id
  // A notification can open this page on one stockist/product (?stockistId=&productId=&entryId=).
  const focus = entryFocusFromParams(params)
  const focusKey = `${focus.stockistId}|${focus.productId}|${focus.entryId}`
  const scrollRef = useRef(null)
  const highlightRef = useRef(null)
  const { t } = useTranslation()
  const { token, expireAndHold } = useSession()
  const { refresh: refreshNotes } = useNotifications()
  const tabBarHeight = useTabBarHeight()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)
  const [openId, setOpenId] = useState(null)

  const load = useCallback(async (soft = false) => {
    if (!token || !employeeId) return
    if (!soft) setLoading(true)
    setError('')
    try {
      setData(await fetchTeamMember(token, employeeId))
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
  }, [token, employeeId, t, expireAndHold, refreshNotes])

  const opened = useRef(false)
  useFocusEffect(useCallback(() => {
    const soft = opened.current
    opened.current = true
    load(soft)
  }, [load]))
  useRefreshOnActive(load)

  const employee = data?.employee
  const stockists = data?.stockists ?? []
  const stockistKey = stockists.map((stockist) => stockist.id).join(',')

  const autoOpen = useRef({ autoOpened: false, focusKey: null })
  useEffect(() => {
    const next = autoOpenStockistId(autoOpen.current, stockists, focus, focusKey)
    if (next !== undefined) setOpenId(next)
  }, [focusKey, stockistKey, focus, stockists])

  useEffect(() => {
    if (!focus.productId && !focus.entryId) return undefined
    const node = highlightRef.current
    if (!node || loading) return undefined
    const timer = setTimeout(() => scrollRowIntoView(scrollRef.current, node), SCROLL_DELAY_MS)
    return () => clearTimeout(timer)
  }, [data, focusKey, focus.productId, focus.entryId, loading])

  return (
    <Screen>
      {loading ? (
        <View style={styles.center}><ActivityIndicator color={colors.primary} /></View>
      ) : (
        <ScrollView
          ref={scrollRef}
          contentContainerStyle={[styles.content, { paddingBottom: tabBarHeight }]}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(true) }} tintColor={colors.primary} />}
        >
          <ErrorBanner message={error} onRetry={load} />
          {employee ? (
            <PageHeader
              testID="team-member-header"
              title={employee.name}
              lines={[[employee.employeeCode, employee.designation].filter(Boolean).join(' · '), t('team.readOnly')]}
            />
          ) : null}
          {(data?.stockists ?? []).length === 0 ? (
            <EmptyState message={t('team.noStockists')} />
          ) : stockists.map((stockist) => (
            <StockistAccordion
              key={stockist.id}
              name={stockist.name}
              code={stockist.code}
              open={openId === stockist.id || String(openId) === String(stockist.id)}
              onToggle={() => setOpenId((current) => nextOpenStockistId(current, stockist.id))}
              testID={stockist.code ? `team-stockist-${stockist.code}` : undefined}
            >
              {(stockist.products ?? []).map((product, index) => {
                const highlighted = productMatchesFocus(product, stockist.id, focus)
                return (
                  <TeamProduct
                    key={product.id}
                    product={product}
                    first={index === 0}
                    highlighted={highlighted}
                    highlightRef={highlighted ? highlightRef : undefined}
                  />
                )
              })}
            </StockistAccordion>
          ))}
        </ScrollView>
      )}
    </Screen>
  )
}

function TeamProduct({ product, first = false, highlighted = false, highlightRef }) {
  const { t } = useTranslation()
  const view = teamProductView(product)
  const key = product.code || product.id
  const submitted = view.status === 'submitted'

  return (
    <ProductRow rowRef={highlightRef} first={first} highlighted={highlighted} testID={`team-product-${key}`}>
      <ProductTitle name={product.name} code={product.code} packagingUnit={product.packagingUnit} status={view.status} statusTestID={`team-status-${key}`} />
      {submitted ? (
        <View style={styles.inputs}>
          <View style={styles.inputCol}>
            <AppField label={t('entry.secQty')} value={String(view.secQty ?? '')} editable={false} compact />
          </View>
          <View style={styles.inputCol}>
            <AppField label={t('entry.closingStock')} value={String(view.closingStock ?? '')} editable={false} compact />
          </View>
        </View>
      ) : null}
      {submitted ? null : <AppText muted size="sm">{t('team.noEntry')}</AppText>}
    </ProductRow>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[5] },
  inputs: { flexDirection: 'row', flexWrap: 'nowrap', alignItems: 'flex-end', gap: space[2] },
  inputCol: { flex: 1, minWidth: 0 },
})
