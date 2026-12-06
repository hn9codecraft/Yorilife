import { useEffect, useState } from 'react'
import { ActivityIndicator, Pressable, StyleSheet, View } from 'react-native'
import { useTranslation } from 'react-i18next'
import { AppText, Card, StatusBadge, statusTone } from './ui.js'
import { AppIcon, iconSize } from '../theme/icons.js'
import { space } from '../theme/tokens.js'
import { compactBadge, PACKAGING_FONT_SIZE } from '../theme/align.js'
import { useTheme } from '../theme/ThemeContext.js'

/** Shared type size: packaging-unit text and the compact badge use the exact same fontSize. */
export const packagingStyles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: space[2], minWidth: 0 },
  text: { fontSize: PACKAGING_FONT_SIZE, flexShrink: 1, minWidth: 0 },
  badgeText: { fontSize: PACKAGING_FONT_SIZE },
  badge: {
    paddingHorizontal: compactBadge.paddingHorizontal,
    paddingVertical: compactBadge.paddingVertical,
    gap: compactBadge.gap,
  },
})

/** One tinted box per stockist. "Name (CODE)" is the accordion header; the
 *  children stay mounted while closed so unsaved typing is never lost.
 *  Pass `open` and `onToggle` to control a single-open group from the parent. */
export function StockistAccordion({ name, code, open, onToggle, defaultOpen = false, forceOpen = false, testID, children }) {
  const { colors } = useTheme()
  const [internal, setInternal] = useState(Boolean(defaultOpen || forceOpen))
  const controlled = typeof open === 'boolean'
  const isOpen = controlled ? open : internal
  useEffect(() => {
    if (!controlled && forceOpen) setInternal(true)
  }, [forceOpen, controlled])
  const toggle = () => {
    if (controlled) onToggle?.()
    else setInternal((value) => !value)
  }
  return (
    <Card style={styles.stockistCard}>
      <Pressable
        testID={testID}
        accessibilityRole="button"
        accessibilityLabel={name}
        accessibilityState={{ expanded: isOpen }}
        onPress={toggle}
        style={({ pressed }) => [styles.stockistHead, { opacity: pressed ? 0.75 : 1 }]}
      >
        <AppText heading size="lg" weight="semibold" numberOfLines={2} style={{ flex: 1 }}>
          {name}
          {code ? <AppText muted size="sm" weight="medium">{` (${code})`}</AppText> : null}
        </AppText>
        <AppIcon name={isOpen ? 'collapse' : 'expand'} size={iconSize.md} color={colors.textMuted} />
      </Pressable>
      <View style={isOpen ? styles.stockistBody : styles.hidden}>{children}</View>
    </Card>
  )
}

/** One product inside a stockist box, with a line above every product but the first. */
export function ProductRow({ first = false, highlighted = false, rowRef, testID, children }) {
  const { colors } = useTheme()
  return (
    <View
      ref={rowRef}
      testID={testID}
      style={[
        styles.item,
        first ? null : { borderTopColor: colors.primary200, borderTopWidth: 1 },
        highlighted ? { borderColor: colors.primary, borderWidth: 2, borderRadius: 12, paddingHorizontal: space[2] } : null,
      ]}
    >
      {children}
    </View>
  )
}

export function ProductTitle({ name, code, packagingUnit, status, statusTestID }) {
  const meta = [code, packagingUnit].filter(Boolean).join(' · ')
  return (
    <View style={{ gap: space[0.5], minWidth: 0 }}>
      <AppText weight="semibold" size="md" numberOfLines={2}>{name}</AppText>
      <View style={packagingStyles.row}>
        {meta ? (
          <AppText muted size="xs" numberOfLines={1} style={packagingStyles.text}>{meta}</AppText>
        ) : null}
        {status ? (
          <StatusBadge compact status={status} testID={statusTestID} />
        ) : null}
      </View>
    </View>
  )
}

/** Compact Submit that sits on the same row as the two entry inputs, without wrapping on a 320dp phone. */
export function CompactSubmit({ label, onPress, disabled, busy, testID }) {
  const { colors } = useTheme()
  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityState={{ disabled: Boolean(disabled) }}
      disabled={disabled}
      onPress={onPress}
      style={({ pressed }) => [
        styles.submit,
        { backgroundColor: colors.secondaryFill, opacity: disabled ? 0.45 : pressed ? 0.8 : 1 },
      ]}
    >
      {busy ? (
        <ActivityIndicator size="small" color={colors.onSecondary} />
      ) : (
        <>
          <AppIcon name="submit" size={iconSize.sm} color={colors.onSecondary} />
          <AppText
            size="xs"
            weight="semibold"
            color={colors.onSecondary}
            numberOfLines={1}
            adjustsFontSizeToFit
            minimumFontScale={0.7}
            style={styles.submitLabel}
          >
            {label}
          </AppText>
        </>
      )}
    </Pressable>
  )
}

/** Full-width bar: icon-only buttons and the status badge, split by pipe lines. */
export function ActionBar({ children }) {
  const { colors } = useTheme()
  const items = (Array.isArray(children) ? children : [children]).flat().filter(Boolean)
  return (
    <View style={[styles.actionBar, { backgroundColor: colors.surface, borderColor: colors.controlBorder }]}>
      {items.map((child, index) => (
        <View key={index} style={styles.slot}>
          {index > 0 ? <View style={[styles.pipe, { backgroundColor: colors.controlBorder }]} /> : null}
          {child}
        </View>
      ))}
    </View>
  )
}

export function ActionSegment({ icon, label, tone, onPress, disabled, busy, testID }) {
  const { colors } = useTheme()
  const color = tone || colors.link
  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityState={{ disabled: Boolean(disabled) }}
      disabled={disabled}
      onPress={onPress}
      style={({ pressed }) => [
        styles.segment,
        { opacity: disabled ? 0.45 : pressed ? 0.6 : 1 },
      ]}
    >
      {busy ? <ActivityIndicator size="small" color={color} /> : <AppIcon name={icon} size={iconSize.lg} color={color} />}
    </Pressable>
  )
}

/** Read-only Pending / Submitted badge inside the action bar. It cannot be pressed. */
export function BadgeSegment({ status, testID }) {
  return <View testID={testID} style={styles.segment}><View><StatusBadge status={status} /></View></View>
}

/** Read-only, full-width Pending / Submitted bar, used where nothing can be pressed
 *  (a manager's view, or a product the employee cannot edit). */
export function StatusBar({ status, testID }) {
  const { colors } = useTheme()
  const { t } = useTranslation()
  const { key, tone } = statusTone(colors, status)
  const icon = key === 'submitted' ? 'sent' : 'pending'
  return (
    <View testID={testID} style={[styles.statusBar, { backgroundColor: tone.bg, borderColor: tone.border }]}>
      <AppIcon name={icon} size={iconSize.md} color={tone.fg} />
      <AppText weight="medium" color={tone.fg} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8} style={{ flexShrink: 1 }}>
        {t(`status.${key}`)}
      </AppText>
    </View>
  )
}

const styles = StyleSheet.create({
  stockistCard: { gap: 0, paddingVertical: space[2] },
  stockistHead: { flexDirection: 'row', alignItems: 'center', gap: space[2], minHeight: 48, paddingVertical: space[1] },
  stockistBody: { marginTop: space[2] },
  hidden: { display: 'none' },
  item: { paddingVertical: space[6], gap: space[3] },
  submit: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 4,
    flexGrow: 0,
    flexShrink: 0,
    minWidth: 72,
    maxWidth: 88,
    minHeight: 40,
    paddingHorizontal: space[2],
    borderRadius: 10,
  },
  submitLabel: { flexShrink: 1 },
  actionBar: {
    flexDirection: 'row',
    alignItems: 'stretch',
    width: '100%',
    minHeight: 48,
    borderWidth: 1,
    borderRadius: 12,
    overflow: 'hidden',
  },
  slot: { flex: 1, flexDirection: 'row', alignItems: 'stretch' },
  segment: { flex: 1, alignItems: 'center', justifyContent: 'center', minHeight: 48, paddingHorizontal: space[1] },
  pipe: { width: 1, marginVertical: space[2] },
  statusBar: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: space[2],
    width: '100%',
    minHeight: 48,
    borderWidth: 1,
    borderRadius: 12,
    paddingHorizontal: space[3],
  },
})
