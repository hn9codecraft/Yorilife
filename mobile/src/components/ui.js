import { useMemo, useState } from 'react'
import { errorBannerModel } from './errorBanner.js'
import { titleCase } from './titleCase.js'
import { BADGE_WEIGHT, statusTone } from '../theme/badge.js'
import { ActivityIndicator, Image, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native'
import { AppIcon } from '../theme/icons.js'
import { iconSize } from '../theme/iconMap.js'
import { useTranslation } from 'react-i18next'
import { familyFor, fontSize, fontWeight, radius, shadow, space } from '../theme/tokens.js'
import { compactBadge, lineHeight, PACKAGING_FONT_SIZE } from '../theme/align.js'
import { useTheme } from '../theme/ThemeContext.js'

export function useLang() {
  const { i18n } = useTranslation()
  const language = i18n.resolvedLanguage || i18n.language || 'en'
  return language.startsWith('gu') ? 'gu' : language.startsWith('hi') ? 'hi' : 'en'
}

function useUiStyles() {
  const { colors } = useTheme()
  return useMemo(() => StyleSheet.create({
    screen: {
      flex: 1,
      backgroundColor: colors.background,
      backgroundImage: colors.pageGradient,
    },
    card: {
      // One colour on every platform: the same token as the Home page boxes (colors.card).
      backgroundColor: colors.card,
      borderColor: colors.cardBorder,
      borderWidth: 1,
      borderRadius: radius.lg,
      padding: space[4],
      ...(Platform.OS === 'web'
        ? { backdropFilter: 'blur(22px) saturate(1.6)', WebkitBackdropFilter: 'blur(22px) saturate(1.6)', boxShadow: `inset 0 1px 0 ${colors.glassHighlight}, 0 16px 36px rgba(16, 32, 64, 0.18)` }
        : shadow.sm),
    },
    brandWrap: { alignItems: 'center' },
    logoPlate: {
      backgroundColor: colors.logoPlate,
      borderRadius: radius.md,
      alignItems: 'center',
      justifyContent: 'center',
    },
    logoPlateLg: { paddingHorizontal: space[5], paddingVertical: space[3] },
    logoPlateSm: { paddingHorizontal: space[3], paddingVertical: space[2] },
    logoLg: { width: 168, height: 44 },
    logoSm: { width: 120, height: 32 },
    button: {
      minHeight: 48,
      borderRadius: radius.md,
      borderWidth: 0,
      alignItems: 'center',
      justifyContent: 'center',
      paddingHorizontal: space[4],
    },
    buttonPrimary: {
      backgroundColor: colors.primaryFill,
      backgroundImage: colors.buttonGradient,
      borderColor: 'transparent',
      ...(Platform.OS === 'web'
        ? { boxShadow: 'inset 0 1px 0 rgba(255,255,255,0.28), 0 8px 16px rgba(15, 92, 94, 0.28)' }
        : shadow.sm),
    },
    buttonInner: { flexDirection: 'row', alignItems: 'center', gap: space[2] },
    iconButton: {
      minWidth: 44,
      minHeight: 44,
      borderRadius: radius.sm,
      alignItems: 'center',
      justifyContent: 'center',
      backgroundColor: colors.controlBg,
      borderWidth: 1,
      borderColor: colors.controlBorder,
    },
    iconButtonLabeled: {
      flex: 1,
      minHeight: 56,
      paddingVertical: space[2],
      paddingHorizontal: space[1],
      gap: space[1],
    },
    iconButtonActive: {
      backgroundColor: colors.primary100,
      borderColor: colors.primary,
    },
    iconButtonLabel: {
      textAlign: 'center',
      lineHeight: 16,
      includeFontPadding: false,
    },
    field: { gap: space[1] },
    fieldLabel: { marginBottom: space[0.5] },
    fieldLabelCompact: { marginBottom: 0 },
    inputWrap: {
      minHeight: 48,
      borderWidth: 1,
      borderColor: colors.controlBorder,
      backgroundColor: colors.surface,
      borderRadius: radius.md,
      paddingHorizontal: space[3],
      flexDirection: 'row',
      alignItems: 'center',
    },
    inputError: { borderColor: colors.danger },
    inputDisabled: { opacity: 0.75 },
    input: {
      flex: 1,
      color: colors.text,
      fontSize: fontSize.lg,
      lineHeight: lineHeight.lg,
      paddingVertical: space[3],
      includeFontPadding: false,
      ...(Platform.OS === 'web' ? { outlineStyle: 'none', outlineWidth: 0 } : null),
    },
    inputWrapCompact: { minHeight: 40, paddingHorizontal: space[2] },
    inputCompact: { fontSize: fontSize.md, lineHeight: lineHeight.md, paddingVertical: space[2] },
    inputFocused: {
      borderColor: colors.primary,
      borderWidth: 2,
    },
    badge: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 6,
      borderWidth: 1,
      borderRadius: radius.pill,
      paddingHorizontal: space[2],
      paddingVertical: space[1],
      alignSelf: 'flex-start',
      maxWidth: '100%',
    },
    badgeCompact: {
      paddingHorizontal: compactBadge.paddingHorizontal,
      paddingVertical: compactBadge.paddingVertical,
      gap: compactBadge.gap,
    },
    badgeDot: {
      width: 7,
      height: 7,
      borderRadius: 4,
    },
    errorBanner: {
      backgroundColor: colors.dangerBg,
      borderColor: colors.danger,
      borderWidth: 1,
      borderRadius: radius.md,
      padding: space[3],
      gap: space[3],
      flexDirection: 'row',
      alignItems: 'flex-start',
    },
    empty: {
      paddingVertical: space[10],
      paddingHorizontal: space[4],
      alignItems: 'center',
    },
  }), [colors])
}

export function AppText({
  children,
  style,
  muted,
  subtle,
  heading,
  size = 'base',
  weight = 'regular',
  color,
  ...rest
}) {
  const { colors } = useTheme()
  const language = useLang()
  const tone = color
    || (heading ? colors.heading : muted ? colors.textMuted : subtle ? colors.navMuted : colors.text)
  return (
    <Text
      {...rest}
      style={[
        {
          color: tone,
          fontSize: fontSize[size] || fontSize.base,
          lineHeight: lineHeight[size] || lineHeight.base,
          fontFamily: familyFor(language, weight),
          fontWeight: fontWeight[weight],
          includeFontPadding: false,
        },
        style,
      ]}
    >
      {children}
    </Text>
  )
}

export function Screen({ children, style }) {
  const styles = useUiStyles()
  return <View style={[styles.screen, style]}>{children}</View>
}

export function Card({ children, style, ref, ...rest }) {
  const styles = useUiStyles()
  return <View ref={ref} style={[styles.card, shadow.sm, style]} {...rest}>{children}</View>
}

/** Standard page heading: the screen's main title (and optional lines) in its own box,
 *  styled like the Profile hero card. Every page uses this for its main heading. */
export function PageHeader({ kicker, title, titleSuffix, subtitle, lines = [], right, testID, children }) {
  const { colors } = useTheme()
  return (
    <Card testID={testID} style={{ flexDirection: 'row', alignItems: 'center', gap: space[4] }}>
      <View style={{ flex: 1, minWidth: 0, gap: space[1] }}>
        {kicker ? <AppText muted size="sm">{kicker}</AppText> : null}
        <AppText heading size="xl" weight="semibold" numberOfLines={2}>
          {title}
          {titleSuffix ? <AppText muted size="sm" weight="medium">{` ${titleSuffix}`}</AppText> : null}
        </AppText>
        {subtitle ? <AppText muted size="sm">{subtitle}</AppText> : null}
        {lines.filter(Boolean).map((line, index) => (
          <AppText key={index} muted size="sm">{line}</AppText>
        ))}
        {children}
      </View>
      {right || null}
    </Card>
  )
}

export function BrandMark({ compact = false }) {
  const styles = useUiStyles()
  return (
    <View style={styles.brandWrap}>
      <View style={[styles.logoPlate, compact ? styles.logoPlateSm : styles.logoPlateLg]}>
        <Image
          source={require('../../assets/yorilife-logo.png')}
          style={compact ? styles.logoSm : styles.logoLg}
          resizeMode="contain"
          accessibilityLabel="Yorilife"
        />
      </View>
    </View>
  )
}

export function AppButton({
  title,
  onPress,
  disabled,
  loading,
  variant = 'primary',
  testID,
  icon,
}) {
  const { colors } = useTheme()
  const styles = useUiStyles()
  const language = useLang()
  const label = titleCase(title)
  const palette = variant === 'secondary'
    ? { bg: colors.secondaryFill, fg: colors.onSecondary, gloss: false }
    : variant === 'danger'
      ? { bg: colors.danger, fg: colors.onPrimary, gloss: false }
      : variant === 'ghost'
        ? { bg: 'transparent', fg: colors.link, gloss: false }
        : variant === 'outline'
          ? { bg: colors.controlBg, fg: colors.link, gloss: false }
          : { bg: colors.primaryFill, fg: colors.onPrimary, gloss: true }

  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityLabel={label}
      disabled={disabled || loading}
      onPress={onPress}
      style={({ pressed }) => [
        styles.button,
        palette.gloss ? styles.buttonPrimary : null,
        {
          backgroundColor: palette.bg,
          borderWidth: 0,
          opacity: disabled ? 0.55 : pressed ? 0.88 : 1,
        },
      ]}
    >
      {loading ? (
        <ActivityIndicator color={palette.fg} />
      ) : (
        <View style={styles.buttonInner}>
          {icon ? <AppIcon name={icon} size={iconSize.md} color={palette.fg} /> : null}
          <Text style={{ color: palette.fg, fontFamily: familyFor(language, 'semibold'), fontSize: fontSize.md, fontWeight: fontWeight.semibold }}>
            {label}
          </Text>
        </View>
      )}
    </Pressable>
  )
}

export function IconButton({ name, label, onPress, disabled, color, testID, size = 22, labeled = false, active = false }) {
  const { colors } = useTheme()
  const styles = useUiStyles()
  const tone = color || colors.primary
  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityLabel={label}
      disabled={disabled}
      onPress={onPress}
      style={({ pressed }) => [
        styles.iconButton,
        labeled ? styles.iconButtonLabeled : null,
        active ? styles.iconButtonActive : null,
        { opacity: disabled ? 0.4 : pressed ? 0.7 : 1 },
      ]}
    >
      <AppIcon name={name} size={size} color={tone} />
      {labeled && label ? (
        <AppText size="xs" weight="medium" color={tone} numberOfLines={1} style={styles.iconButtonLabel}>
          {label}
        </AppText>
      ) : null}
    </Pressable>
  )
}

export function AppField({
  label,
  value,
  onChangeText,
  placeholder,
  secureTextEntry,
  keyboardType,
  autoCapitalize = 'none',
  editable = true,
  error,
  testID,
  right,
  multiline,
  compact = false,
}) {
  const { colors } = useTheme()
  const styles = useUiStyles()
  const [focused, setFocused] = useState(false)
  return (
    <View style={styles.field}>
      {label ? (
        <AppText
          size={compact ? 'xs' : 'sm'}
          weight="medium"
          muted
          numberOfLines={1}
          adjustsFontSizeToFit
          minimumFontScale={0.8}
          style={compact ? styles.fieldLabelCompact : styles.fieldLabel}
        >
          {label}
        </AppText>
      ) : null}
      <View style={[styles.inputWrap, compact ? styles.inputWrapCompact : null, focused && !error ? styles.inputFocused : null, error ? styles.inputError : null, !editable ? styles.inputDisabled : null]}>
        <TextInput
          testID={testID}
          value={value}
          onChangeText={onChangeText}
          onFocus={() => setFocused(true)}
          onBlur={() => setFocused(false)}
          placeholder={placeholder}
          placeholderTextColor={colors.placeholder}
          secureTextEntry={secureTextEntry}
          keyboardType={keyboardType}
          autoCapitalize={autoCapitalize}
          autoCorrect={false}
          editable={editable}
          multiline={multiline}
          style={[styles.input, compact ? styles.inputCompact : null]}
        />
        {right}
      </View>
      {error ? <AppText size="xs" style={{ color: colors.dangerText }}>{error}</AppText> : null}
    </View>
  )
}

export { statusTone, BADGE_WEIGHT } from '../theme/badge.js'

export function StatusBadge({ status, compact = false, testID }) {
  const { colors } = useTheme()
  const styles = useUiStyles()
  const { t } = useTranslation()
  const { key, tone } = statusTone(colors, status)
  const textStyle = compact
    ? { fontSize: PACKAGING_FONT_SIZE, lineHeight: lineHeight.xs, flexShrink: 1 }
    : { flexShrink: 1 }

  return (
    <View testID={testID} style={[styles.badge, compact ? styles.badgeCompact : null, { backgroundColor: tone.bg, borderColor: tone.border }]}>
      {compact ? null : <View style={[styles.badgeDot, { backgroundColor: tone.fg }]} />}
      <AppText
        size="xs"
        weight={BADGE_WEIGHT}
        color={tone.fg}
        numberOfLines={1}
        adjustsFontSizeToFit
        minimumFontScale={0.8}
        style={textStyle}
      >
        {t(`status.${key}`)}
      </AppText>
    </View>
  )
}

export function ErrorBanner({ message, onRetry }) {
  const { colors } = useTheme()
  const styles = useUiStyles()
  const { t } = useTranslation()
  const model = errorBannerModel(message)
  if (!model) return null
  return (
    <View testID="error-banner" style={[styles.errorBanner, model.containerStyle]}>
      <AppText size="sm" color={colors.dangerText} style={model.textStyle}>{model.message}</AppText>
      {onRetry ? <AppButton title={t('common.retry')} onPress={onRetry} variant="outline" /> : null}
    </View>
  )
}

export function EmptyState({ message }) {
  const styles = useUiStyles()
  return (
    <View style={styles.empty}>
      <AppText muted style={{ textAlign: 'center' }}>{message}</AppText>
    </View>
  )
}
