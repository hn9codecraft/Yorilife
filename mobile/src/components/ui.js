import { ActivityIndicator, Image, Pressable, StyleSheet, Text, TextInput, View } from 'react-native'
import { Ionicons } from '@expo/vector-icons'
import { useTranslation } from 'react-i18next'
import { colors, familyFor, fontSize, fontWeight, radius, shadow, space } from '../theme/tokens.js'

export function useLang() {
  const { i18n } = useTranslation()
  const language = i18n.resolvedLanguage || i18n.language || 'en'
  return language.startsWith('gu') ? 'gu' : language.startsWith('hi') ? 'hi' : 'en'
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
  const language = useLang()
  const tone = color
    || (heading ? colors.heading : muted ? colors.textMuted : subtle ? colors.textSubtle : colors.text)
  return (
    <Text
      {...rest}
      style={[
        {
          color: tone,
          fontSize: fontSize[size] || fontSize.base,
          fontFamily: familyFor(language, weight),
          fontWeight: fontWeight[weight],
        },
        style,
      ]}
    >
      {children}
    </Text>
  )
}

export function Screen({ children, style }) {
  return <View style={[styles.screen, style]}>{children}</View>
}

export function Card({ children, style, ...rest }) {
  return <View style={[styles.card, shadow.sm, style]} {...rest}>{children}</View>
}

export function BrandMark({ compact = false }) {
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
  const language = useLang()
  const palette = variant === 'secondary'
    ? { bg: colors.secondaryFill, fg: colors.onSecondary, border: colors.secondaryFill }
    : variant === 'danger'
      ? { bg: colors.danger, fg: colors.onPrimary, border: colors.danger }
      : variant === 'ghost'
        ? { bg: 'transparent', fg: colors.link, border: 'transparent' }
        : variant === 'outline'
          ? { bg: 'transparent', fg: colors.primary, border: colors.borderStrong }
          : { bg: colors.primary600, fg: colors.onPrimary, border: colors.primary600 }

  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityLabel={title}
      disabled={disabled || loading}
      onPress={onPress}
      style={({ pressed }) => [
        styles.button,
        { backgroundColor: palette.bg, borderColor: palette.border, opacity: disabled ? 0.55 : pressed ? 0.88 : 1 },
      ]}
    >
      {loading ? (
        <ActivityIndicator color={palette.fg} />
      ) : (
        <View style={styles.buttonInner}>
          {icon ? <Ionicons name={icon} size={18} color={palette.fg} /> : null}
          <Text style={{ color: palette.fg, fontFamily: familyFor(language, 'semibold'), fontSize: fontSize.md, fontWeight: fontWeight.semibold }}>
            {title}
          </Text>
        </View>
      )}
    </Pressable>
  )
}

export function IconButton({ name, label, onPress, disabled, color, testID, size = 22, labeled = false, active = false }) {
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
      <Ionicons name={name} size={size} color={tone} />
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
}) {
  return (
    <View style={styles.field}>
      {label ? <AppText size="sm" weight="medium" muted style={styles.fieldLabel}>{label}</AppText> : null}
      <View style={[styles.inputWrap, error ? styles.inputError : null, !editable ? styles.inputDisabled : null]}>
        <TextInput
          testID={testID}
          value={value}
          onChangeText={onChangeText}
          placeholder={placeholder}
          placeholderTextColor={colors.placeholder}
          secureTextEntry={secureTextEntry}
          keyboardType={keyboardType}
          autoCapitalize={autoCapitalize}
          autoCorrect={false}
          editable={editable}
          multiline={multiline}
          style={styles.input}
        />
        {right}
      </View>
      {error ? <AppText size="xs" style={{ color: colors.dangerText }}>{error}</AppText> : null}
    </View>
  )
}

export function StatusBadge({ status }) {
  const { t } = useTranslation()
  const key = status || 'missing'
  const tone = {
    missing: { bg: colors.surfaceMuted, fg: colors.textMuted, border: colors.border },
    draft: { bg: colors.warningBg, fg: colors.warningText, border: colors.warning },
    submitted: { bg: colors.infoBg, fg: colors.infoText, border: colors.info },
    approved: { bg: colors.successBg, fg: colors.successText, border: colors.success },
    rejected: { bg: colors.dangerBg, fg: colors.dangerText, border: colors.danger },
  }[key] || { bg: colors.surfaceMuted, fg: colors.textMuted, border: colors.border }

  return (
    <View style={[styles.badge, { backgroundColor: tone.bg, borderColor: tone.border }]}>
      <AppText size="xs" weight="semibold" color={tone.fg}>{t(`status.${key}`)}</AppText>
    </View>
  )
}

export function ErrorBanner({ message, onRetry }) {
  const { t } = useTranslation()
  if (!message) return null
  return (
    <View style={styles.errorBanner}>
      <AppText size="sm" color={colors.dangerText} style={{ flex: 1 }}>{message}</AppText>
      {onRetry ? <AppButton title={t('common.retry')} onPress={onRetry} variant="outline" /> : null}
    </View>
  )
}

export function EmptyState({ message }) {
  return (
    <View style={styles.empty}>
      <AppText muted style={{ textAlign: 'center' }}>{message}</AppText>
    </View>
  )
}

const styles = StyleSheet.create({
  screen: {
    flex: 1,
    backgroundColor: colors.background,
  },
  card: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderWidth: 1,
    borderRadius: radius.md,
    padding: space[4],
  },
  brandWrap: {
    alignItems: 'center',
  },
  logoPlate: {
    backgroundColor: colors.logoPlate,
    borderRadius: radius.md,
    alignItems: 'center',
    justifyContent: 'center',
  },
  logoPlateLg: {
    paddingHorizontal: space[5],
    paddingVertical: space[3],
  },
  logoPlateSm: {
    paddingHorizontal: space[3],
    paddingVertical: space[2],
  },
  logoLg: { width: 168, height: 44 },
  logoSm: { width: 120, height: 32 },
  button: {
    minHeight: 48,
    borderRadius: radius.sm,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: space[4],
  },
  buttonInner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: space[2],
  },
  iconButton: {
    minWidth: 44,
    minHeight: 44,
    borderRadius: radius.sm,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.primary50,
    borderWidth: 1,
    borderColor: colors.primary200,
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
    lineHeight: 14,
    includeFontPadding: false,
  },
  field: {
    gap: space[1],
  },
  fieldLabel: {
    marginBottom: space[0.5],
  },
  inputWrap: {
    minHeight: 48,
    borderWidth: 1,
    borderColor: colors.borderStrong,
    backgroundColor: colors.surfaceMuted,
    borderRadius: radius.sm,
    paddingHorizontal: space[3],
    flexDirection: 'row',
    alignItems: 'center',
  },
  inputError: {
    borderColor: colors.danger,
  },
  inputDisabled: {
    opacity: 0.75,
  },
  input: {
    flex: 1,
    color: colors.text,
    fontSize: fontSize.lg,
    paddingVertical: space[3],
  },
  badge: {
    borderWidth: 1,
    borderRadius: radius.pill,
    paddingHorizontal: space[2],
    paddingVertical: space[0.5],
    alignSelf: 'flex-start',
  },
  errorBanner: {
    backgroundColor: colors.dangerBg,
    borderColor: colors.danger,
    borderWidth: 1,
    borderRadius: radius.sm,
    padding: space[3],
    gap: space[3],
  },
  empty: {
    paddingVertical: space[10],
    paddingHorizontal: space[4],
    alignItems: 'center',
  },
})
