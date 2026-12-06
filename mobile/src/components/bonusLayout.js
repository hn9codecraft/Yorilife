import { Pressable, StyleSheet, View } from 'react-native'
import { useTranslation } from 'react-i18next'
import { AppText, Card } from './ui.js'
import { AppIcon, iconSize } from '../theme/icons.js'
import { formatQty } from '../bonus/figures.js'
import { space } from '../theme/tokens.js'
import { useTheme } from '../theme/ThemeContext.js'

const FIGURE_WIDTH = 78

/** Column heads: a first label, then Sec. Qty and Closing Stock. */
function HeadRow({ first }) {
  const { colors } = useTheme()
  const { t } = useTranslation()
  return (
    <View style={[styles.row, styles.head, { borderBottomColor: colors.border }]}>
      <AppText muted size="xs" weight="semibold" style={styles.title}>{first}</AppText>
      <AppText muted size="xs" weight="semibold" style={styles.figure} numberOfLines={2}>{t('bonus.secQty')}</AppText>
      <AppText muted size="xs" weight="semibold" style={styles.figure} numberOfLines={2}>{t('bonus.closingStock')}</AppText>
    </View>
  )
}

/** One data row: title (and optional subtitle), then the two figures. Tappable when onPress is set. */
export function FigureRow({ title, subtitle, badge, secQty, closingStock, onPress, testID, first = false }) {
  const { colors } = useTheme()
  const body = (
    <>
      <View style={styles.title}>
        <View style={styles.titleLine}>
          <AppText weight="semibold" numberOfLines={2} style={styles.titleText}>{title}</AppText>
          {badge ? (
            <View style={[styles.badge, { backgroundColor: colors.primary50, borderColor: colors.primary100 }]}>
              <AppText size="xs" weight="semibold" color={colors.primary}>{badge}</AppText>
            </View>
          ) : null}
        </View>
        {subtitle ? <AppText muted size="xs" numberOfLines={2}>{subtitle}</AppText> : null}
      </View>
      <AppText weight="medium" style={styles.figure} testID={testID ? `${testID}-secQty` : undefined}>{formatQty(secQty)}</AppText>
      <AppText weight="medium" style={styles.figure} testID={testID ? `${testID}-closingStock` : undefined}>{formatQty(closingStock)}</AppText>
      {onPress ? <AppIcon name="chevronRight" size={iconSize.sm} color={colors.textMuted} /> : null}
    </>
  )
  const style = [styles.row, !first && { borderTopColor: colors.border, borderTopWidth: StyleSheet.hairlineWidth }]
  if (!onPress) return <View testID={testID} style={style}>{body}</View>
  return (
    <Pressable testID={testID} accessibilityRole="button" onPress={onPress} style={({ pressed }) => [style, { opacity: pressed ? 0.7 : 1 }]}>
      {body}
    </Pressable>
  )
}

/** Teal-tint totals row that closes the table. */
export function TotalRow({ label, secQty, closingStock, testID }) {
  const { colors } = useTheme()
  return (
    <View testID={testID} style={[styles.row, styles.total, { backgroundColor: colors.card, borderColor: colors.cardBorder }]}>
      <AppText weight="semibold" style={styles.title}>{label}</AppText>
      <AppText weight="semibold" color={colors.primary} style={styles.figure} testID={testID ? `${testID}-secQty` : undefined}>{formatQty(secQty)}</AppText>
      <AppText weight="semibold" color={colors.primary} style={styles.figure} testID={testID ? `${testID}-closingStock` : undefined}>{formatQty(closingStock)}</AppText>
    </View>
  )
}

/** Card holding head row, rows (children) and the totals row. */
export function FigureTable({ firstLabel, totalLabel, totals, children, testID }) {
  return (
    <Card testID={testID} style={styles.card}>
      <HeadRow first={firstLabel} />
      {children}
      <TotalRow testID={testID ? `${testID}-total` : undefined} label={totalLabel} secQty={totals?.secQty} closingStock={totals?.closingStock} />
    </Card>
  )
}

const styles = StyleSheet.create({
  card: { gap: space[2], paddingHorizontal: space[3] },
  row: { flexDirection: 'row', alignItems: 'center', gap: space[2], paddingVertical: space[3], paddingHorizontal: space[1] },
  head: { paddingVertical: space[2], borderBottomWidth: StyleSheet.hairlineWidth },
  title: { flex: 1, minWidth: 0, gap: 2 },
  titleLine: { flexDirection: 'row', alignItems: 'center', gap: space[2], flexWrap: 'wrap' },
  titleText: { flexShrink: 1 },
  figure: { width: FIGURE_WIDTH, textAlign: 'right' },
  badge: { borderWidth: 1, borderRadius: 999, paddingHorizontal: space[2], paddingVertical: 1 },
  total: { borderWidth: 1, borderRadius: 12, paddingHorizontal: space[3] },
})
