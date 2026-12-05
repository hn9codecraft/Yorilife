import { useCallback, useEffect, useRef, useState } from 'react'
import { useRefreshOnActive } from '../../../src/navigation/refreshOnActive.js'
import { ActivityIndicator, Alert, Modal, Platform, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native'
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
  useLang,
} from '../../../src/components/ui.js'
import { useSession } from '../../../src/context/SessionContext.js'
import { useNotifications } from '../../../src/context/NotificationsContext.js'
import { addComment, approveEntry, bulkApproveEntries, fetchComments, fetchTeamMember, rejectEntry } from '../../../src/api/app.js'
import { approvableEntryIds, approvalView, rejectReasonValid } from '../../../src/team/approval.js'
import { historyRows } from '../../../src/team/history.js'
import { formatDateTime } from '../../../src/utils/format.js'
import { errorKey, isAuthFailure } from '../../../src/api/errors.js'
import { radius, space } from '../../../src/theme/tokens.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../../src/theme/layout.js'

function explain(err, t) {
  const key = errorKey(err)
  if (key) return t(key)
  return err?.message || t('common.network')
}

/** Native confirm on the phone, window.confirm on Expo web. */
function confirmAction(title, message, confirmLabel, cancelLabel) {
  if (Platform.OS === 'web') return Promise.resolve(Boolean(globalThis.confirm?.(message)))
  return new Promise((resolve) => {
    Alert.alert(title, message, [
      { text: cancelLabel, style: 'cancel', onPress: () => resolve(false) },
      { text: confirmLabel, onPress: () => resolve(true) },
    ], { cancelable: true, onDismiss: () => resolve(false) })
  })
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
  const [notice, setNotice] = useState('')
  const [bulkBusy, setBulkBusy] = useState(false)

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
  const approvable = approvableEntryIds(data?.stockists)

  const approveAll = async () => {
    if (bulkBusy || approvable.length === 0) return
    const ok = await confirmAction(
      t('team.approveAll', { count: approvable.length }),
      t('team.approveAllConfirm', { count: approvable.length }),
      t('team.approve'),
      t('common.cancel'),
    )
    if (!ok) return
    setBulkBusy(true)
    setNotice('')
    setError('')
    try {
      const result = await bulkApproveEntries(token, approvable)
      if (result.failed.length > 0) {
        setError(t('team.approveAllFailed', { count: result.failed.length }))
      }
      if (result.approved.length > 0) {
        setNotice(t('team.approveAllDone', { count: result.approved.length }))
      }
      await load(true)
    } catch (err) {
      if (isAuthFailure(err)) {
        await expireAndHold(null)
        return
      }
      setError(explain(err, t))
    } finally {
      setBulkBusy(false)
    }
  }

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
          {approvable.length > 1 ? (
            <AppButton
              testID="team-approve-all"
              icon="approveAll"
              title={t('team.approveAll', { count: approvable.length })}
              onPress={approveAll}
              loading={bulkBusy}
            />
          ) : null}
          {notice ? <AppText size="sm" color={colors.successText}>{notice}</AppText> : null}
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
  const [decision, setDecision] = useState('')
  const [rejecting, setRejecting] = useState(false)
  const [reason, setReason] = useState('')
  const [acting, setActing] = useState('')
  const [historyOpen, setHistoryOpen] = useState(false)
  const approval = approvalView(product)

  const approve = async () => {
    if (!entry?.id || acting) return
    setActing('approve')
    setError('')
    try {
      await approveEntry(token, entry.id)
      setDecision(t('team.approvedDone'))
      if (onChanged) onChanged(true)
    } catch (err) {
      setError(explain(err, t))
    } finally {
      setActing('')
    }
  }

  const reject = async () => {
    if (!entry?.id || acting || !rejectReasonValid(reason)) return
    setActing('reject')
    setError('')
    try {
      await rejectEntry(token, entry.id, reason.trim())
      setDecision(t('team.rejectedDone'))
      setRejecting(false)
      setReason('')
      if (onChanged) onChanged(true)
    } catch (err) {
      setError(explain(err, t))
    } finally {
      setActing('')
    }
  }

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
        {entry?.id ? (
          <Pressable
            testID={`team-status-${product.code || product.id}`}
            accessibilityRole="button"
            accessibilityLabel={t('team.historyOpen')}
            hitSlop={8}
            onPress={() => setHistoryOpen(true)}
          >
            <StatusBadge status={status} />
          </Pressable>
        ) : (
          <StatusBadge status={status} />
        )}
      </View>
      <View style={styles.inputs}>
        <View style={styles.inputCol}>
          <AppField label={t('entry.secQty')} value={String(entry?.secQty ?? '')} editable={false} />
        </View>
        <View style={styles.inputCol}>
          <AppField label={t('entry.closingStock')} value={String(entry?.closingStock ?? '')} editable={false} />
        </View>
      </View>
      {approval.mode === 'actions' && !rejecting ? (
        <View style={styles.actions}>
          <View style={styles.actionCol}>
            <AppButton
              testID={`team-approve-${product.code || product.id}`}
              icon="approve"
              title={t('team.approve')}
              onPress={approve}
              loading={acting === 'approve'}
              disabled={!product.canApprove || Boolean(acting)}
            />
          </View>
          <View style={styles.actionCol}>
            <AppButton
              testID={`team-reject-${product.code || product.id}`}
              icon="reject"
              variant="outline"
              title={t('team.reject')}
              onPress={() => { setError(''); setRejecting(true) }}
              disabled={!product.canReject || Boolean(acting)}
            />
          </View>
        </View>
      ) : null}
      {approval.mode === 'actions' && rejecting ? (
        <View style={{ gap: space[2] }}>
          <AppField
            label={t('team.rejectReason')}
            value={reason}
            onChangeText={setReason}
            placeholder={t('team.rejectPlaceholder')}
            multiline
          />
          <AppButton
            testID={`team-reject-send-${product.code || product.id}`}
            icon="reject"
            variant="danger"
            title={t('team.sendReject')}
            onPress={reject}
            loading={acting === 'reject'}
            disabled={!rejectReasonValid(reason)}
          />
          <AppButton title={t('common.cancel')} variant="ghost" onPress={() => { setRejecting(false); setReason('') }} disabled={acting === 'reject'} />
        </View>
      ) : null}
      {approval.mode === 'reason' ? <AppText muted size="sm">{t(approval.reasonKey)}</AppText> : null}
      {decision ? <AppText size="sm" color={colors.successText}>{decision}</AppText> : null}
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
      <HistorySheet visible={historyOpen} onClose={() => setHistoryOpen(false)} product={product} history={product.history} />
    </Card>
  )
}

/** Read-only, dated history of one product: who submitted it, who approved or rejected it (with their role), and comments. */
function HistorySheet({ visible, onClose, product, history }) {
  const { colors } = useTheme()
  const { t } = useTranslation()
  const language = useLang()
  const rows = historyRows(history)

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <Pressable testID="team-history-backdrop" style={[styles.backdrop, { backgroundColor: colors.overlay }]} onPress={onClose}>
        <Pressable testID="team-history-sheet" style={[styles.sheet, { backgroundColor: colors.surface, borderColor: colors.border }]} onPress={() => {}}>
          <View style={[styles.grabber, { backgroundColor: colors.borderStrong }]} />
          <View style={{ gap: space[0.5] }}>
            <AppText heading weight="semibold" size="lg">{t('team.historyTitle')}</AppText>
            <AppText muted size="sm">{product.name}</AppText>
          </View>
          <ScrollView style={styles.historyScroll} contentContainerStyle={{ gap: space[3] }}>
            {rows.length === 0 ? (
              <AppText muted size="sm">{t('team.historyEmpty')}</AppText>
            ) : rows.map((row) => (
              <View key={row.key} testID={`team-history-${row.kind}`} style={[styles.historyRow, { backgroundColor: colors.surfaceMuted }]}>
                <View style={styles.historyHead}>
                  <AppText size="sm" weight="semibold">{t(row.eventKey)}</AppText>
                  <AppText muted size="xs">{formatDateTime(row.at, language)}</AppText>
                </View>
                {row.actorName ? (
                  <AppText size="sm">
                    {row.roleKey ? t('team.historyBy', { name: row.actorName, role: t(row.roleKey) }) : row.actorName}
                  </AppText>
                ) : null}
                {row.note ? (
                  <AppText size="sm" muted>{row.noteIsReason ? t('team.historyReason', { note: row.note }) : row.note}</AppText>
                ) : null}
              </View>
            ))}
          </ScrollView>
          <AppText muted size="xs">{t('team.historyReadOnly')}</AppText>
          <AppButton testID="team-history-close" title={t('common.close')} onPress={onClose} variant="outline" />
        </Pressable>
      </Pressable>
    </Modal>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[5] },
  cardHead: { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between' },
  inputs: { flexDirection: 'row', gap: space[3] },
  inputCol: { flex: 1, minWidth: 0 },
  actions: { flexDirection: 'row', gap: space[3] },
  actionCol: { flex: 1, minWidth: 0 },
  comment: {
    gap: space[0.5],
    padding: space[3],
    borderRadius: 10,
  },
  backdrop: { flex: 1, justifyContent: 'flex-end' },
  sheet: {
    borderTopLeftRadius: radius.lg,
    borderTopRightRadius: radius.lg,
    borderWidth: 1,
    padding: space[5],
    paddingBottom: space[8],
    gap: space[4],
    maxHeight: '85%',
  },
  grabber: { alignSelf: 'center', width: 40, height: 4, borderRadius: 2 },
  historyScroll: { flexGrow: 0 },
  historyRow: { gap: space[0.5], padding: space[3], borderRadius: 10 },
  historyHead: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space[3] },
})
