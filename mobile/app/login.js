import { useState } from 'react'
import { KeyboardAvoidingView, Platform, Pressable, StyleSheet, View } from 'react-native'
import { Link } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { AppIcon } from '../src/theme/icons.js'
import { iconSize } from '../src/theme/iconMap.js'
import { SafeAreaView } from 'react-native-safe-area-context'
import { AppButton, AppField, AppText, BrandMark, Card, ErrorBanner, Screen } from '../src/components/ui.js'
import { useSession } from '../src/context/SessionContext.js'
import { ApiError } from '../src/api/client.js'
import { errorText } from '../src/api/errors.js'
import { space } from '../src/theme/tokens.js'
import { useTheme } from '../src/theme/ThemeContext.js'

export default function LoginScreen() {
  const { colors } = useTheme()
  const { t } = useTranslation()
  const { signIn, sessionNote } = useSession()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [errors, setErrors] = useState({})
  const [formError, setFormError] = useState('')
  const [busy, setBusy] = useState(false)

  const onSubmit = async () => {
    const next = {}
    if (!email.trim()) next.email = t('common.required')
    if (!password) next.password = t('common.required')
    setErrors(next)
    setFormError('')
    if (Object.keys(next).length) return
    setBusy(true)
    try {
      await signIn({ email: email.trim(), password })
    } catch (error) {
      const details = error instanceof ApiError ? error.details : {}
      setErrors({
        email: details.email,
        password: details.password,
      })
      setFormError(errorText(error, t, { session: false }))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Screen>
      <SafeAreaView style={{ flex: 1 }}>
        <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.wrap}>
          <Card style={styles.panel}>
          <BrandMark />
          <View style={styles.copy}>
            <AppText heading size="2xl" weight="semibold">{t('login.title')}</AppText>
            <AppText muted style={{ textAlign: 'center' }}>{t('login.subtitle')}</AppText>
          </View>
          {sessionNote === 'save' ? <ErrorBanner message={t('session.resignInSave')} /> : null}
          {sessionNote === 'ended' ? <ErrorBanner message={t('session.resignIn')} /> : null}
          <ErrorBanner message={formError} />
          <AppField
            testID="login-email"
            label={t('login.email')}
            value={email}
            onChangeText={setEmail}
            keyboardType="email-address"
            autoCapitalize="none"
            error={errors.email}
          />
          <AppField
            testID="login-password"
            label={t('login.password')}
            value={password}
            onChangeText={setPassword}
            secureTextEntry={!showPassword}
            error={errors.password}
            right={(
              <Pressable
                accessibilityLabel={showPassword ? t('login.hidePassword') : t('login.showPassword')}
                onPress={() => setShowPassword((value) => !value)}
                hitSlop={8}
              >
                <AppIcon name={showPassword ? 'eyeOff' : 'eye'} size={iconSize.toolbar} color={colors.textMuted} />
              </Pressable>
            )}
          />
          <AppButton testID="login-submit" title={t('login.submit')} onPress={onSubmit} loading={busy} />
          <Link href="/forgot-password" testID="login-forgot" asChild>
            <Pressable>
              <AppText color={colors.link} weight="medium" style={{ textAlign: 'center' }}>{t('login.forgot')}</AppText>
            </Pressable>
          </Link>
          </Card>
        </KeyboardAvoidingView>
      </SafeAreaView>
    </Screen>
  )
}

const styles = StyleSheet.create({
  wrap: {
    flex: 1,
    padding: space[6],
    justifyContent: 'center',
    gap: space[4],
  },
  panel: { gap: space[4] },
  copy: { gap: space[2], alignItems: 'center' },
})
