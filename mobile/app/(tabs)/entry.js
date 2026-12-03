import { useCallback, useEffect, useRef, useState } from 'react'
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useLocalSearchParams } from 'expo-router'
import { useTranslation } from 'react-i18next'
import {
  AppButton,
  AppField,
  AppText,
  Card,
  EmptyState,
  ErrorBanner,
  IconButton,
  Screen,
  StatusBadge,
} from '../../src/components/ui.js'
import { useRefreshOnActive } from '../../src/navigation/refreshOnActive.js'
import { cardComments } from '../../src/entry/comments.js'
import { entryFocusFromParams, productMatchesFocus } from '../../src/entry/focus.js'
import { monthStatusKey } from '../../src/entry/window.js'
import { useSession } from '../../src/context/SessionContext.js'
import { useNotifications } from '../../src/context/NotificationsContext.js'
import { fetchComments, fetchProducts, fetchStockists, saveDraft, submitEntry } from '../../src/api/app.js'
import { errorKey, isAuthFailure, submitBlockReason } from '../../src/api/errors.js'
import { formatDate, formatMoney } from '../../src/utils/format.js'
import { space } from '../../src/theme/tokens.js'
import { useTheme } from '../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../src/theme/layout.js'

/** Rates are available on the product but hidden unless this flag is on. */
const SHOW_ENTRY_RATES = false

function explain(err, t) {
  const key = errorKey(err)
  if (key) return t(key)
  return err?.message || t('common.network')
}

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
      setError(explain(err, t))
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
    const timer = setTimeout(() => {
      if (typeof node.scrollIntoView === 'function') node.scrollIntoView({ block: 'center' })
    }, 50)
    return () => clearTimeout(timer)
  }, [groups, focus.productId, focus.entryId, focusKey, loading])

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
            <View style={{ gap: space[1] }}>
              <AppText heading size="xl" weight="semibold">{month.label || formatDate(month.monthStart, language)}</AppText>
              <AppText muted size="sm">
                {t(monthStatusKey(month, groups.flatMap((group) => group.products)))}
              </AppText>
            </View>
          ) : null}

          {groups.length === 0 ? (
            <EmptyState message={t('entry.emptyStockists')} />
          ) : groups.map((group) => (
            <View key={group.stockist.id} style={{ gap: space[3] }}>
              <View testID={group.stockist.code ? `stockist-${group.stockist.code}` : undefined}>
                <AppText heading size="lg" weight="semibold">{group.stockist.name}</AppText>
                {group.stockist.code ? <AppText muted size="sm">{group.stockist.code}</AppText> : null}
              </View>
              {group.products.length === 0 ? (
                <EmptyState message={t('entry.emptyProducts')} />
              ) : group.products.map((product) => {
                const highlighted = productMatchesFocus(product, group.stockist.id, focus)
                return (
                <ProductCard
                  key={product.id}
                  product={product}
                  stockistId={group.stockist.id}
                  stockistCode={group.stockist.code}
                  token={token}
                  highlighted={highlighted}
                  highlightRef={highlighted ? highlightRef : undefined}
                  onUpdate={(next) => replaceProduct(group.stockist.id, product.id, next)}
                />
                )
              })}
            </View>
          ))}
        </ScrollView>
      )}
    </Screen>
  )
}

const STATUS_ORDER = { rejected: 0, draft: 1, submitted: 2, approved: 3, missing: 4 }

function sortProducts(products) {
  return [...products].sort((a, b) => {
    const sa = STATUS_ORDER[a.entry?.status || 'missing'] ?? 9
    const sb = STATUS_ORDER[b.entry?.status || 'missing'] ?? 9
    if (sa !== sb) return sa - sb
    return String(a.name || '').localeCompare(String(b.name || ''))
  })
}

function ProductCard({ product, stockistId, stockistCode, token, onUpdate, highlighted = false, highlightRef }) {
  const { colors } = useTheme()
  const testKey = `${stockistCode || stockistId}-${product.code || product.id}`
  const draftKey = `${stockistId}-${product.id}`
  const { t, i18n } = useTranslation()
  const language = i18n.resolvedLanguage || 'en'
  const { expireAndHold, takeDraft } = useSession()
  const held = useState(() => takeDraft(draftKey))[0]
  const entry = product.entry
  const canEdit = Boolean(product.canEdit)
  const status = entry?.status || 'missing'
  const [editing, setEditing] = useState(Boolean(held))
  const [secQty, setSecQty] = useState(held?.secQty ?? entry?.secQty ?? '')
  const [closingStock, setClosingStock] = useState(held?.closingStock ?? entry?.closingStock ?? '')
  const [message, setMessage] = useState('')
  const [error, setError] = useState(held?.error || '')
  const [busy, setBusy] = useState(false)
  const flight = useRef(false)
  const hasPayloadComments = Array.isArray(product.comments)
  const [fallbackComments, setFallbackComments] = useState([])
  const [fallbackReady, setFallbackReady] = useState(hasPayloadComments || !entry?.id)
  const comments = cardComments(product, fallbackComments)
  const commentsReady = hasPayloadComments || fallbackReady

  const loadComments = useCallback(async (entryId) => {
    if (!entryId) {
      setFallbackReady(true)
      return
    }
    try {
      const rows = await fetchComments(token, entryId)
      setFallbackComments(Array.isArray(rows) ? rows : [])
    } catch {
      setFallbackComments([])
    } finally {
      setFallbackReady(true)
    }
  }, [token])

  useEffect(() => {
    if (editing) return
    setSecQty(entry?.secQty ?? '')
    setClosingStock(entry?.closingStock ?? '')
  }, [entry?.secQty, entry?.closingStock, editing])

  useEffect(() => {
    if (hasPayloadComments) return undefined
    loadComments(entry?.id)
    return undefined
  }, [hasPayloadComments, entry?.id, entry?.status, loadComments])

  const applyEntry = (nextEntry, nextProduct = {}) => {
    onUpdate((current) => ({
      ...current,
      ...nextProduct,
      canEdit: nextProduct.canEdit ?? nextEntry.canEdit ?? current.canEdit,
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

  const onSave = async () => {
    if (!canEdit || flight.current) return
    flight.current = true
    setBusy(true)
    setError('')
    setMessage('')
    const body = {
      stockistId,
      productId: product.id,
      secQty: secQty === '' ? null : secQty,
      closingStock: closingStock === '' ? null : closingStock,
    }
    try {
      const next = await saveDraft(token, body)
      applyEntry(next)
      setEditing(false)
      setMessage(t('entry.saved'))
      if (next.id && !hasPayloadComments) loadComments(next.id)
    } catch (err) {
      if (isAuthFailure(err)) {
        await holdAndExpire('save', body)
        return
      }
      setError(explain(err, t))
    } finally {
      flight.current = false
      setBusy(false)
    }
  }

  const onSubmit = async () => {
    if (flight.current) return
    if (submitBlockReason(secQty, closingStock)) {
      setError(t('entry.bothRequired'))
      return
    }
    flight.current = true
    setBusy(true)
    setError('')
    setMessage('')
    const body = {
      stockistId,
      productId: product.id,
      secQty,
      closingStock,
    }
    try {
      const next = await submitEntry(token, body)
      applyEntry(next, { canEdit: false })
      setEditing(false)
      setMessage(t('entry.submitted'))
      if (next.id && !hasPayloadComments) loadComments(next.id)
    } catch (err) {
      if (isAuthFailure(err)) {
        await holdAndExpire('submit', body)
        return
      }
      setError(explain(err, t))
    } finally {
      flight.current = false
      setBusy(false)
    }
  }

  const rates = product.rates || {}
  const rejectReason = String(entry?.rejectReason || '').trim()
  const reasonInComments = Boolean(rejectReason) && comments.some((row) => String(row.body || '').trim() === rejectReason)
  const showStandaloneReason = Boolean(rejectReason) && commentsReady && !reasonInComments

  return (
    <Card
      ref={highlightRef}
      style={[styles.card, highlighted ? { borderColor: colors.primary, borderWidth: 2 } : null]}
      testID={`entry-card-${testKey}`}
    >
      {highlighted ? <View testID="entry-highlight" /> : null}
      <View style={styles.cardHead}>
        <View style={{ flex: 1, paddingRight: space[3], gap: space[0.5], minWidth: 0 }}>
          <AppText weight="semibold" size="md" numberOfLines={2}>{product.name}</AppText>
          <AppText muted size="xs" numberOfLines={1}>
            {[product.code, product.packagingUnit].filter(Boolean).join(' · ')}
          </AppText>
        </View>
        <StatusBadge status={status} />
      </View>

      <View style={styles.inputs}>
        <View style={styles.inputCol}>
          <AppField
            label={t('entry.secQty')}
            value={String(secQty ?? '')}
            onChangeText={setSecQty}
            keyboardType="decimal-pad"
            editable={editing && canEdit}
          />
        </View>
        <View style={styles.inputCol}>
          <AppField
            label={t('entry.closingStock')}
            value={String(closingStock ?? '')}
            onChangeText={setClosingStock}
            keyboardType="decimal-pad"
            editable={editing && canEdit}
          />
        </View>
      </View>

      {SHOW_ENTRY_RATES ? (
        <AppText size="xs" muted>
          {t('entry.rates')}: {t('entry.pts')} {formatMoney(rates.pts)}
          {rates.scheme ? ` · ${t('entry.scheme')} ${rates.scheme}` : ''}
          {rates.mrp ? ` · ${t('entry.mrp')} ${formatMoney(rates.mrp)}` : ''}
        </AppText>
      ) : null}

      {error ? <AppText size="sm" color={colors.dangerText}>{error}</AppText> : null}
      {message ? <AppText size="sm" color={colors.successText}>{message}</AppText> : null}
      {entry?.resubmitUntil && canEdit ? (
        <AppText size="sm" color={colors.warningText}>{t('entry.resubmitBy', { date: formatDate(entry.resubmitUntil, language) })}</AppText>
      ) : null}

      {showStandaloneReason ? (
        <View style={[styles.rejectReason, { borderLeftColor: colors.danger, backgroundColor: colors.dangerBg }]}>
          <AppText size="sm" color={colors.dangerText}>{rejectReason}</AppText>
        </View>
      ) : null}

      {comments.length > 0 ? (
        <View style={styles.comments}>
          <AppText size="sm" weight="semibold">{t('entry.comments')}</AppText>
          {comments.map((row) => {
            const isReject = Boolean(rejectReason) && String(row.body || '').trim() === rejectReason
            return (
              <View key={row.id} style={[styles.comment, { backgroundColor: colors.surfaceMuted }, isReject ? { borderLeftWidth: 3, borderLeftColor: colors.danger, backgroundColor: colors.dangerBg } : null]}>
                <AppText size="sm" weight="medium">{row.authorName}</AppText>
                <AppText size="sm">{row.body}</AppText>
              </View>
            )
          })}
        </View>
      ) : null}

      {canEdit ? (
        <View style={styles.actions}>
          <IconButton
            testID={`entry-edit-${testKey}`}
            name="pencil-outline"
            label={t('entry.edit')}
            labeled
            active={editing}
            onPress={() => setEditing(true)}
            disabled={busy}
            color={colors.link}
          />
          <AppButton testID={`entry-save-${testKey}`} title={t('entry.save')} onPress={onSave} disabled={busy} variant="secondary" />
          <AppButton testID={`entry-submit-${testKey}`} title={t('entry.submit')} onPress={onSubmit} disabled={busy} />
        </View>
      ) : null}
    </Card>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[5] },
  card: { gap: space[3] },
  cardHead: { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between' },
  inputs: { flexDirection: 'row', gap: space[3], alignItems: 'stretch' },
  inputCol: { flex: 1, minWidth: 0 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: space[3], marginTop: space[1] },
  comments: { gap: space[2] },
  comment: {
    gap: space[0.5],
    padding: space[3],
    borderRadius: 10,
  },
  rejectReason: {
    borderLeftWidth: 3,
    borderRadius: 10,
    padding: space[3],
  },
})
