import { useState } from 'react'
import { KeyboardAvoidingView, Platform, Pressable, StyleSheet, View } from 'react-native'
import { useRouter } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { SafeAreaView } from 'react-native-safe-area-context'
import { AppButton, AppField, AppText, BrandMark, Card, ErrorBanner, Screen } from '../src/components/ui.js'
import { forgotPassword } from '../src/api/auth.js'
import { ApiError } from '../src/api/client.js'
import { errorText } from '../src/api/errors.js'
import { space } from '../src/theme/tokens.js'
import { useTheme } from '../src/theme/ThemeContext.js'

export default function ForgotPasswordScreen() {
  const { colors } = useTheme()
  const { t } = useTranslation()
  const router = useRouter()
  const [email, setEmail] = useState('')
  const [error, setError] = useState('')
  const [fieldError, setFieldError] = useState('')
  const [done, setDone] = useState(false)
  const [busy, setBusy] = useState(false)

  const onSubmit = async () => {
    if (!email.trim()) {
      setFieldError(t('common.required'))
      return
    }
    setFieldError('')
    setError('')
    setBusy(true)
    try {
      await forgotPassword(email.trim())
      setDone(true)
    } catch (err) {
      setFieldError(err instanceof ApiError ? err.details?.email : '')
      setError(errorText(err, t, { session: false }))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Screen>
      <SafeAreaView style={{ flex: 1 }}>
        <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.wrap}>
          <Pressable onPress={() => router.back()} accessibilityLabel={t('common.back')}>
            <AppText color={colors.link} weight="medium">{t('common.back')}</AppText>
          </Pressable>
          <BrandMark compact />
          {done ? (
            <Card style={{ gap: space[3] }}>
              <AppText heading size="xl" weight="semibold">{t('forgot.doneTitle')}</AppText>
              <AppText>{t('forgot.done')}</AppText>
              <AppButton testID="forgot-back" title={t('forgot.back')} onPress={() => router.replace('/login')} />
            </Card>
          ) : (
            <View style={{ gap: space[4] }}>
              <View style={{ gap: space[2] }}>
                <AppText heading size="2xl" weight="semibold">{t('forgot.title')}</AppText>
                <AppText muted>{t('forgot.help')}</AppText>
              </View>
              <ErrorBanner message={error} />
              <AppField
                testID="forgot-email"
                label={t('forgot.email')}
                value={email}
                onChangeText={setEmail}
                keyboardType="email-address"
                error={fieldError}
              />
              <AppButton testID="forgot-submit" title={t('forgot.submit')} onPress={onSubmit} loading={busy} />
            </View>
          )}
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
    gap: space[5],
  },
})
