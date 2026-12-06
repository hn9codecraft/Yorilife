import { useCallback, useEffect, useRef, useState } from 'react'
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
} from '../../src/components/ui.js'
import { CompactSubmit, ProductRow, ProductTitle, StockistAccordion } from '../../src/components/entryLayout.js'
import { useRefreshOnActive } from '../../src/navigation/refreshOnActive.js'
import { SCROLL_DELAY_MS, scrollRowIntoView } from '../../src/navigation/scrollToRow.js'
import { entryFocusFromParams, productMatchesFocus } from '../../src/entry/focus.js'
import { autoOpenStockistId, nextOpenStockistId } from '../../src/entry/accordion.js'
import { monthStatusKey } from '../../src/entry/window.js'
import { badgeStatus } from '../../src/entry/status.js'
import { useSession } from '../../src/context/SessionContext.js'
import { useNotifications } from '../../src/context/NotificationsContext.js'
import { fetchProducts, fetchStockists, submitEntry } from '../../src/api/app.js'
import { entryErrorText, errorText, isAuthFailure, submitBlockReason } from '../../src/api/errors.js'
import { formatDate, formatMoney } from '../../src/utils/format.js'
import { space } from '../../src/theme/tokens.js'
import { useTheme } from '../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../src/theme/layout.js'

/** Rates are available on the product but hidden unless this flag is on. */
const SHOW_ENTRY_RATES = false

export default function EntryScreen() {
  const { colors } = useTheme()
  const { t, i18n } = useTranslation()
  const { token, expireAndHold } = useSession()
  const { refresh: refreshNotes } = useNotifications()
  const params = useLocalSearchParams()
  const focus = entryFocusFromParams(params)
  const focusKey = `${focus.stockistId}|${focus.productId}|${focus.entryId}`
  const language = i18n.resolvedLanguage || 'en'
  const tabBarHeight = useTabBarHeight()
  const scrollRef = useRef(null)
  const highlightRef = useRef(null)
  const [month, setMonth] = useState(null)
  const [groups, setGroups] = useState([])
  const [openId, setOpenId] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)

  const load = useCallback(async (soft = false) => {
    if (!token) return
    if (!soft) setLoading(true)
    setError('')
    try {
      const stockists = await fetchStockists(token)
      const ordered = [...stockists].sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')))
      const packs = await Promise.all(ordered.map((stockist) => fetchProducts(token, stockist.id)))
      const nextMonth = packs[0]?.month || null
      setMonth(nextMonth)
      setGroups(ordered.map((stockist, index) => ({
        stockist,
        products: sortProducts(packs[index]?.products ?? []),
      })))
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

  const opened = useRef(false)
  useFocusEffect(useCallback(() => {
    const soft = opened.current
    opened.current = true
    load(soft)
  }, [load]))
  useRefreshOnActive(load)

  useEffect(() => {
    if (!focus.productId && !focus.stockistId && !focus.entryId) return undefined
    load(true)
    return undefined
  }, [focusKey, focus.productId, focus.stockistId, focus.entryId, load])

  useEffect(() => {
    if (!focus.productId && !focus.entryId) return undefined
    const node = highlightRef.current
    if (!node || loading) return undefined
    const timer = setTimeout(() => scrollRowIntoView(scrollRef.current, node), SCROLL_DELAY_MS)
    return () => clearTimeout(timer)
  }, [groups, focus.productId, focus.entryId, focusKey, loading])

  // One stockist open at a time. A notification focus opens that stockist and stays put when figures refresh.
  const groupKey = groups.map((group) => group.stockist.id).join(',')
  // Auto-open only on first load or a new notification focus; a refresh never reopens what the user closed.
  const autoOpen = useRef({ autoOpened: false, focusKey: null })
  useEffect(() => {
    const stockists = groups.map((group) => ({ id: group.stockist.id, products: group.products }))
    const next = autoOpenStockistId(autoOpen.current, stockists, focus, focusKey)
    if (next !== undefined) setOpenId(next)
  }, [focusKey, groupKey, focus, groups])

  const replaceProduct = (stockistId, productId, updater) => {
    setGroups((current) => current.map((group) => {
      if (group.stockist.id !== stockistId) return group
      return {
        ...group,
        products: group.products.map((product) => (product.id === productId ? updater(product) : product)),
      }
    }))
  }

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
          {month ? (
            <PageHeader
              testID="entry-header"
              title={month.label || formatDate(month.monthStart, language)}
              subtitle={t(monthStatusKey(month, groups.flatMap((group) => group.products)))}
            />
          ) : null}

          {groups.length === 0 ? (
            <EmptyState message={t('entry.emptyStockists')} />
          ) : groups.map((group, groupIndex) => (
            <StockistGroup
              key={group.stockist.id}
              group={group}
              open={openId === group.stockist.id || String(openId) === String(group.stockist.id)}
              onToggle={() => setOpenId((current) => nextOpenStockistId(current, group.stockist.id))}
              focus={focus}
              token={token}
              highlightRef={highlightRef}
              monthLocked={Boolean(month?.locked)}
              onUpdate={(productId, next) => replaceProduct(group.stockist.id, productId, next)}
            />
          ))}
        </ScrollView>
      )}
    </Screen>
  )
}

/** Pending products (nothing filled or a draft) first, then Submitted; by name inside each. */
const STATUS_ORDER = { pending: 0, submitted: 1 }

function sortProducts(products) {
  return [...products].sort((a, b) => {
    const sa = STATUS_ORDER[badgeStatus(a.entry?.status)]
    const sb = STATUS_ORDER[badgeStatus(b.entry?.status)]
    if (sa !== sb) return sa - sb
    return String(a.name || '').localeCompare(String(b.name || ''))
  })
}

function StockistGroup({ group, open, onToggle, focus, token, highlightRef, monthLocked, onUpdate }) {
  const { t } = useTranslation()
  const code = group.stockist.code
  return (
    <StockistAccordion
      name={group.stockist.name}
      code={code}
      open={open}
      onToggle={onToggle}
      testID={code ? `stockist-${code}` : undefined}
    >
      {group.products.length === 0 ? (
        <EmptyState message={t('entry.emptyProducts')} />
      ) : group.products.map((product, index) => {
        const highlighted = productMatchesFocus(product, group.stockist.id, focus)
        return (
          <ProductCard
            key={product.id}
            product={product}
            stockistId={group.stockist.id}
            stockistCode={code}
            token={token}
            highlighted={highlighted}
            highlightRef={highlighted ? highlightRef : undefined}
            monthLocked={monthLocked}
            first={index === 0}
            onUpdate={(next) => onUpdate(product.id, next)}
          />
        )
      })}
    </StockistAccordion>
  )
}

function ProductCard({ product, stockistId, stockistCode, token, onUpdate, monthLocked = false, highlighted = false, highlightRef, first = false }) {
  const { colors } = useTheme()
  const testKey = `${stockistCode || stockistId}-${product.code || product.id}`
  const draftKey = `${stockistId}-${product.id}`
  const { t } = useTranslation()
  const { expireAndHold, takeDraft } = useSession()
  const held = useState(() => takeDraft(draftKey))[0]
  const entry = product.entry
  // Submitted figures stay editable: Submit again corrects them. Only the backend's canEdit
  // (or a month the backend still marks locked) makes a product read-only.
  const canEdit = Boolean(product.canEdit) && !monthLocked
  const status = badgeStatus(entry?.status)
  const [dirty, setDirty] = useState(Boolean(held))
  const [secQty, setSecQty] = useState(held?.secQty ?? entry?.secQty ?? '')
  const [closingStock, setClosingStock] = useState(held?.closingStock ?? entry?.closingStock ?? '')
  const [error, setError] = useState(held?.failure ? entryErrorText(held.failure, t) : '')
  const [busy, setBusy] = useState(false)
  const flight = useRef(false)

  // Follow the server's figures until the employee starts typing.
  useEffect(() => {
    if (dirty) return
    setSecQty(entry?.secQty ?? '')
    setClosingStock(entry?.closingStock ?? '')
  }, [entry?.secQty, entry?.closingStock, dirty])

  const change = (setter) => (value) => {
    setter(value)
    setDirty(true)
    setError('')
  }

  const applyEntry = (nextEntry) => {
    onUpdate((current) => ({
      ...current,
      canEdit: nextEntry.canEdit ?? current.canEdit,
      entry: nextEntry,
    }))
    setSecQty(nextEntry.secQty ?? '')
    setClosingStock(nextEntry.closingStock ?? '')
  }

  const holdAndExpire = async (type, body) => {
    await expireAndHold({
      key: draftKey,
      secQty,
      closingStock,
      retry: { type, key: draftKey, body },
    })
  }

  // Submit and resubmit are the same call; the backend sends the figures straight to Bonus Calc.
  const onSubmit = async () => {
    if (!canEdit || flight.current) return
    if (submitBlockReason(secQty, closingStock)) return
    flight.current = true
    setBusy(true)
    setError('')
    const body = {
      stockistId,
      productId: product.id,
      secQty,
      closingStock,
    }
    try {
      const next = await submitEntry(token, body)
      applyEntry(next)
      setDirty(false)
    } catch (err) {
      if (isAuthFailure(err)) {
        await holdAndExpire('submit', body)
        return
      }
      setError(entryErrorText(err, t))
    } finally {
      flight.current = false
      setBusy(false)
    }
  }

  const rates = product.rates || {}
  // Submit needs both figures.
  const needsBoth = Boolean(submitBlockReason(secQty, closingStock))

  return (
    <ProductRow
      rowRef={highlightRef}
      first={first}
      highlighted={highlighted}
      testID={`entry-card-${testKey}`}
    >
      {highlighted ? <View testID="entry-highlight" /> : null}
      <ProductTitle name={product.name} code={product.code} packagingUnit={product.packagingUnit} status={status} statusTestID={`entry-status-${testKey}`} />

      <View style={styles.body}>
          <View style={styles.entryRow}>
            <View style={styles.inputCol}>
              <AppField
                testID={`entry-secqty-${testKey}`}
                label={t('entry.secQty')}
                value={String(secQty ?? '')}
                onChangeText={change(setSecQty)}
                keyboardType="decimal-pad"
                editable={canEdit && !busy}
                compact
              />
            </View>
            <View style={styles.inputCol}>
              <AppField
                testID={`entry-closing-${testKey}`}
                label={t('entry.closingStock')}
                value={String(closingStock ?? '')}
                onChangeText={change(setClosingStock)}
                keyboardType="decimal-pad"
                editable={canEdit && !busy}
                compact
              />
            </View>
            {canEdit ? (
              <CompactSubmit
                testID={`entry-submit-${testKey}`}
                label={t('entry.submit')}
                onPress={onSubmit}
                disabled={busy || needsBoth}
                busy={busy}
              />
            ) : null}
          </View>

          {SHOW_ENTRY_RATES ? (
            <AppText size="xs" muted>
              {t('entry.rates')}: {t('entry.pts')} {formatMoney(rates.pts)}
              {rates.scheme ? ` · ${t('entry.scheme')} ${rates.scheme}` : ''}
              {rates.mrp ? ` · ${t('entry.mrp')} ${formatMoney(rates.mrp)}` : ''}
            </AppText>
          ) : null}

          {error ? (
            <AppText testID={`entry-error-${testKey}`} size="xs" color={colors.dangerText}>{error}</AppText>
          ) : null}
      </View>
    </ProductRow>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[5] },
  body: { gap: space[2] },
  entryRow: { flexDirection: 'row', flexWrap: 'nowrap', alignItems: 'flex-end', gap: space[2], width: '100%' },
  inputCol: { flex: 1, minWidth: 0 },
})
