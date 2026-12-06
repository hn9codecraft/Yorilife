import { useState } from 'react'
import { KeyboardAvoidingView, Platform, StyleSheet, View } from 'react-native'
import { useTranslation } from 'react-i18next'
import { SafeAreaView } from 'react-native-safe-area-context'
import { AppButton, AppField, AppText, BrandMark, ErrorBanner, Screen } from '../src/components/ui.js'
import { useSession } from '../src/context/SessionContext.js'
import { ApiError } from '../src/api/client.js'
import { errorText } from '../src/api/errors.js'
import { space } from '../src/theme/tokens.js'

export default function NewPasswordScreen() {
  const { t } = useTranslation()
  const { completePasswordChange } = useSession()
  const [currentPassword, setCurrentPassword] = useState('')
  const [newPassword, setNewPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [errors, setErrors] = useState({})
  const [formError, setFormError] = useState('')
  const [busy, setBusy] = useState(false)

  const onSubmit = async () => {
    const next = {}
    if (!currentPassword) next.currentPassword = t('common.required')
    if (!newPassword) next.newPassword = t('common.required')
    if (!confirm) next.confirm = t('common.required')
    if (newPassword && confirm && newPassword !== confirm) next.confirm = t('password.mismatch')
    setErrors(next)
    setFormError('')
    if (Object.keys(next).length) return
    setBusy(true)
    try {
      await completePasswordChange({ currentPassword, newPassword })
    } catch (error) {
      const details = error instanceof ApiError ? error.details : {}
      setErrors({
        currentPassword: details.currentPassword,
        newPassword: details.newPassword,
        confirm: details.confirm,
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
          <BrandMark compact />
          <View style={{ gap: space[2] }}>
            <AppText heading size="2xl" weight="semibold">{t('password.title')}</AppText>
            <AppText muted>{t('password.help')}</AppText>
            <AppText size="sm" muted>{t('password.hint')}</AppText>
          </View>
          <ErrorBanner message={formError} />
          <AppField
            testID="password-current"
            label={t('password.current')}
            value={currentPassword}
            onChangeText={setCurrentPassword}
            secureTextEntry
            error={errors.currentPassword}
          />
          <AppField
            testID="password-new"
            label={t('password.new')}
            value={newPassword}
            onChangeText={setNewPassword}
            secureTextEntry
            error={errors.newPassword}
          />
          <AppField
            testID="password-confirm"
            label={t('password.confirm')}
            value={confirm}
            onChangeText={setConfirm}
            secureTextEntry
            error={errors.confirm}
          />
          <AppButton testID="password-submit" title={t('password.submit')} onPress={onSubmit} loading={busy} />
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
})
