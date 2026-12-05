import { useCallback, useEffect, useRef, useState } from 'react'
import { useRefreshOnActive } from '../../../src/navigation/refreshOnActive.js'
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
  Screen,
  StatusBadge,
} from '../../../src/components/ui.js'
import { useSession } from '../../../src/context/SessionContext.js'
import { useNotifications } from '../../../src/context/NotificationsContext.js'
import { addComment, fetchComments, fetchTeamMember } from '../../../src/api/app.js'
import { errorKey, isAuthFailure } from '../../../src/api/errors.js'
import { space } from '../../../src/theme/tokens.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../../src/theme/layout.js'

function explain(err, t) {
  const key = errorKey(err)
  if (key) return t(key)
  return err?.message || t('common.network')
}

export default function TeamMemberScreen() {
  const { colors } = useTheme()
  const { id } = useLocalSearchParams()
  const employeeId = Array.isArray(id) ? id[0] : id
  const { t } = useTranslation()
  const { token, expireAndHold } = useSession()
  const { refresh: refreshNotes } = useNotifications()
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
      setData(await fetchTeamMember(token, employeeId))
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
  }, [token, employeeId, t, expireAndHold, refreshNotes])

  const opened = useRef(false)
  useFocusEffect(useCallback(() => {
    const soft = opened.current
    opened.current = true
    load(soft)
  }, [load]))
  useRefreshOnActive(load)

  const employee = data?.employee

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
          {employee ? (
            <View style={{ gap: space[1] }}>
              <AppText heading size="xl" weight="semibold">{employee.name}</AppText>
              <AppText muted size="sm">{[employee.employeeCode, employee.designation].filter(Boolean).join(' · ')}</AppText>
              <AppText muted size="sm">{t('team.readOnly')}</AppText>
            </View>
          ) : null}
          {(data?.stockists ?? []).length === 0 ? (
            <EmptyState message={t('team.noStockists')} />
          ) : (data?.stockists ?? []).map((stockist) => (
            <View key={stockist.id} style={{ gap: space[3] }}>
              <View>
                <AppText heading size="lg" weight="semibold">{stockist.name}</AppText>
                {stockist.code ? <AppText muted size="sm">{stockist.code}</AppText> : null}
              </View>
              {(stockist.products ?? []).map((product) => (
                <TeamProduct
                  key={product.id}
                  product={product}
                  token={token}
                  onChanged={load}
                />
              ))}
            </View>
          ))}
        </ScrollView>
      )}
    </Screen>
  )
}

function TeamProduct({ product, token, onChanged }) {
  const { colors } = useTheme()
  const { t } = useTranslation()
  const entry = product.entry
  const status = entry?.status || 'missing'
  const [comments, setComments] = useState(product.comments || [])
  const [note, setNote] = useState('')

  useEffect(() => {
    setComments(product.comments || [])
  }, [product.comments])
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  const send = async () => {
    const body = note.trim()
    if (!body || !entry?.id || busy) return
    setBusy(true)
    setError('')
    try {
      const next = await addComment(token, entry.id, body)
      setComments(Array.isArray(next) ? next : await fetchComments(token, entry.id))
      setNote('')
      if (onChanged) onChanged(true)
    } catch (err) {
      setError(explain(err, t))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card style={{ gap: space[3] }} testID={`team-product-${product.code || product.id}`}>
      <View style={styles.cardHead}>
        <View style={{ flex: 1, paddingRight: space[3], minWidth: 0 }}>
          <AppText weight="semibold" size="md">{product.name}</AppText>
          <AppText muted size="xs">{[product.code, product.packagingUnit].filter(Boolean).join(' · ')}</AppText>
        </View>
        <StatusBadge status={status} />
      </View>
      <View style={styles.inputs}>
        <View style={styles.inputCol}>
          <AppField label={t('entry.secQty')} value={String(entry?.secQty ?? '')} editable={false} />
        </View>
        <View style={styles.inputCol}>
          <AppField label={t('entry.closingStock')} value={String(entry?.closingStock ?? '')} editable={false} />
        </View>
      </View>
      {comments.length > 0 ? (
        <View style={{ gap: space[2] }}>
          <AppText size="sm" weight="semibold">{t('entry.comments')}</AppText>
          {comments.map((row) => (
            <View key={row.id} style={[styles.comment, { backgroundColor: colors.surfaceMuted }]}>
              <AppText size="sm" weight="medium">{row.authorName}</AppText>
              <AppText size="sm">{row.body}</AppText>
            </View>
          ))}
        </View>
      ) : null}
      {entry?.id ? (
        <View style={{ gap: space[2] }}>
          <AppField
            label={t('team.comment')}
            value={note}
            onChangeText={setNote}
            placeholder={t('entry.commentPlaceholder')}
            multiline
          />
          <AppButton title={t('entry.sendComment')} onPress={send} loading={busy} disabled={!note.trim()} />
        </View>
      ) : (
        <AppText muted size="sm">{t('team.noEntry')}</AppText>
      )}
      {error ? <AppText size="sm" color={colors.dangerText}>{error}</AppText> : null}
    </Card>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[5] },
  cardHead: { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between' },
  inputs: { flexDirection: 'row', gap: space[3] },
  inputCol: { flex: 1, minWidth: 0 },
  comment: {
    gap: space[0.5],
    padding: space[3],
    borderRadius: 10,
  },
})
