import { useCallback, useRef, useState } from 'react'
import { useRefreshOnActive } from '../../src/navigation/refreshOnActive.js'
import { ActivityIndicator, Alert, Image, Platform, Pressable, RefreshControl, ScrollView, StyleSheet, Switch, View } from 'react-native'
import { useFocusEffect } from 'expo-router'
import { useTranslation } from 'react-i18next'
import * as ImagePicker from 'expo-image-picker'
import { AppButton, AppField, AppText, Card, ErrorBanner, Screen } from '../../src/components/ui.js'
import { useSession } from '../../src/context/SessionContext.js'
import { useNotifications } from '../../src/context/NotificationsContext.js'
import { fetchNotificationPreferences, fetchProfile, requestProfileChange, saveNotificationPreference, uploadPhoto } from '../../src/api/app.js'
import { PUSH_CATEGORIES } from '../../src/notifications/copy.js'
import { fetchDevices, logoutDevice } from '../../src/api/auth.js'
import { isAuthFailure } from '../../src/api/errors.js'
import { changeAppLanguage } from '../../src/i18n/index.js'
import { initials } from '../../src/utils/format.js'
import { radius, space } from '../../src/theme/tokens.js'
import { useTheme } from '../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../src/theme/layout.js'
import { photoRejection } from '../../src/profile/photo.js'

export default function ProfileScreen() {
  const { colors, preference, setPreference } = useTheme()
  const { t } = useTranslation()
  const tabBarHeight = useTabBarHeight()
  const { token, user, setLanguage, language, signOut, refreshUser, expireAndHold } = useSession()
  const { refresh: refreshNotes } = useNotifications()
  const [profile, setProfile] = useState(user?.employee || null)
  const [pending, setPending] = useState(null)
  const [form, setForm] = useState({ firstName: '', lastName: '', phone: '', email: '' })
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [refreshing, setRefreshing] = useState(false)
  const [devices, setDevices] = useState([])
  const [deviceMessage, setDeviceMessage] = useState('')
  const [preferences, setPreferences] = useState([])
  const [photoUri, setPhotoUri] = useState(null)
  const dirty = useRef(false)

  const applyProfile = (data) => {
    const next = data?.profile || null
    setProfile(next)
    setPending(data?.pendingRequest || null)
    if (dirty.current) return
    setForm({
      firstName: next?.firstName || '',
      lastName: next?.lastName || '',
      phone: next?.phone || '',
      email: next?.email || '',
    })
  }

  const load = useCallback(async (soft = false) => {
    if (!token) return
    if (!soft) setLoading(true)
    setError('')
    try {
      const [profileResult, deviceResult, preferenceResult] = await Promise.allSettled([
        fetchProfile(token),
        fetchDevices(token),
        fetchNotificationPreferences(token),
      ])
      if (profileResult.status === 'rejected') throw profileResult.reason
      applyProfile(profileResult.value)
      if (deviceResult.status === 'fulfilled') {
        setDevices(Array.isArray(deviceResult.value) ? deviceResult.value : [])
      } else if (!isAuthFailure(deviceResult.reason)) {
        setError(deviceResult.reason?.message || t('common.network'))
      }
      if (preferenceResult.status === 'fulfilled') {
        setPreferences(Array.isArray(preferenceResult.value) ? preferenceResult.value : [])
      } else if (!isAuthFailure(preferenceResult.reason)) {
        setError(preferenceResult.reason?.message || t('common.network'))
      }
      refreshNotes()
    } catch (err) {
      if (isAuthFailure(err)) {
        await expireAndHold(null)
        return
      }
      setError(err.message || t('common.network'))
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

  const onRequest = async () => {
    const fields = {}
    ;['firstName', 'lastName', 'phone', 'email'].forEach((key) => {
      const current = profile?.[key] || ''
      if (form[key] !== current) fields[key] = form[key]
    })
    if (Object.keys(fields).length === 0) {
      setError(t('profile.noChanges'))
      return
    }
    setBusy(true)
    setError('')
    setMessage('')
    try {
      const request = await requestProfileChange(token, fields)
      dirty.current = false
      setPending(request)
      setMessage(t('profile.pending'))
    } catch (err) {
      setError(err.message || t('common.network'))
    } finally {
      setBusy(false)
    }
  }

  const onPhoto = async () => {
    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'],
      quality: 0.85,
    })
    if (result.canceled || !result.assets?.[0]) return
    const asset = result.assets[0]
    const rejected = photoRejection(asset)
    if (rejected === 'size') {
      setError(t('profile.photoSize'))
      return
    }
    if (rejected === 'type') {
      setError(t('profile.photoType'))
      return
    }
    setBusy(true)
    setError('')
    try {
      const file = {
        uri: asset.uri,
        name: asset.fileName || 'photo.jpg',
        mimeType: asset.mimeType || 'image/jpeg',
      }
      if (typeof File !== 'undefined' && asset.file) {
        await uploadPhoto(token, asset.file)
      } else {
        await uploadPhoto(token, file)
      }
      setPhotoUri(asset.uri)
      await load(true)
      await refreshUser()
    } catch (err) {
      setError(err.message || t('common.network'))
    } finally {
      setBusy(false)
    }
  }

  const onChangeLanguage = async (code) => {
    await setLanguage(code)
    changeAppLanguage(code)
  }

  const onSignOutDevice = async (device) => {
    if (!device?.id || busy) return
    setBusy(true)
    setDeviceMessage('')
    setError('')
    try {
      if (device.current) {
        await signOut()
        return
      }
      await logoutDevice(token, device.id)
      setDevices((rows) => rows.filter((row) => row.id !== device.id))
      setDeviceMessage(t('profile.deviceSignedOut'))
    } catch (err) {
      if (isAuthFailure(err)) {
        await expireAndHold(null)
        return
      }
      setError(err.message || t('common.network'))
    } finally {
      setBusy(false)
    }
  }

  const onTogglePush = async (category, pushEnabled) => {
    setPreferences((rows) => rows.map((row) => (row.category === category ? { ...row, pushEnabled } : row)))
    try {
      await saveNotificationPreference(token, category, pushEnabled)
    } catch (err) {
      setError(err.message || t('common.network'))
      load(true)
    }
  }

  const onSignOut = () => {
    if (Platform.OS === 'web') {
      if (globalThis.confirm(t('profile.signOutConfirm'))) signOut()
      return
    }
    Alert.alert(t('profile.signOut'), t('profile.signOutConfirm'), [
      { text: t('common.cancel'), style: 'cancel' },
      { text: t('profile.signOut'), style: 'destructive', onPress: () => signOut() },
    ])
  }

  const name = profile?.name || user?.name || ''

  return (
    <Screen>
      {loading ? (
        <View style={styles.center}><ActivityIndicator color={colors.primary} /></View>
      ) : (
        <ScrollView
          contentContainerStyle={[styles.content, { paddingBottom: tabBarHeight }]}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(true) }} tintColor={colors.primary} />}
        >
          <ErrorBanner message={error} />
          <View style={styles.hero}>
            <View style={[styles.avatar, { backgroundColor: colors.primary50, borderColor: colors.primary200 }]}>
              {photoUri ? (
                <Image source={{ uri: photoUri }} style={styles.avatarImage} accessibilityLabel={t('profile.photo')} />
              ) : (
                <AppText heading size="xl" weight="semibold">{initials(name)}</AppText>
              )}
            </View>
            <AppText heading size="xl" weight="semibold">{name}</AppText>
            {profile?.employeeCode ? <AppText muted>{profile.employeeCode}</AppText> : null}
            {profile?.designation ? <AppText muted size="sm">{profile.designation}</AppText> : null}
            <AppButton title={t('profile.photo')} onPress={onPhoto} variant="outline" loading={busy} />
            <AppText size="xs" muted>{t('profile.photoHint')}</AppText>
          </View>

          <Card style={{ gap: space[3] }}>
            <AppText heading weight="semibold">{t('profile.requestChange')}</AppText>
            <AppText muted size="sm">{t('profile.requestHelp')}</AppText>
            {pending ? <AppText color={colors.warningText}>{t('profile.pending')}</AppText> : null}
            {message ? <AppText color={colors.successText}>{message}</AppText> : null}
            <AppField label={t('profile.firstName')} value={form.firstName} onChangeText={(value) => { dirty.current = true; setForm((f) => ({ ...f, firstName: value })) }} autoCapitalize="words" editable={!pending} />
            <AppField label={t('profile.lastName')} value={form.lastName} onChangeText={(value) => { dirty.current = true; setForm((f) => ({ ...f, lastName: value })) }} autoCapitalize="words" editable={!pending} />
            <AppField label={t('profile.phone')} value={form.phone} onChangeText={(value) => { dirty.current = true; setForm((f) => ({ ...f, phone: value })) }} keyboardType="phone-pad" editable={!pending} />
            <AppField label={t('profile.email')} value={form.email} onChangeText={(value) => { dirty.current = true; setForm((f) => ({ ...f, email: value })) }} keyboardType="email-address" editable={!pending} />
            {!pending ? <AppButton title={t('profile.sendRequest')} onPress={onRequest} loading={busy} /> : null}
          </Card>

          <Card style={{ gap: space[3] }}>
            <AppText heading weight="semibold">{t('profile.devices')}</AppText>
            <AppText muted size="sm">{t('profile.devicesHelp')}</AppText>
            {deviceMessage ? <AppText color={colors.successText}>{deviceMessage}</AppText> : null}
            {devices.length === 0 ? <AppText muted size="sm">{t('profile.noDevices')}</AppText> : null}
            {devices.map((device) => (
              <View key={device.id} style={styles.deviceRow}>
                <View style={{ flex: 1, minWidth: 0 }}>
                  <AppText weight="medium">{device.name || t('profile.thisDevice')}</AppText>
                  <AppText muted size="xs">{device.current ? t('profile.thisDevice') : t('profile.otherDevice')}</AppText>
                </View>
                <AppButton
                  title={device.current ? t('profile.signOut') : t('profile.signOutDevice')}
                  onPress={() => onSignOutDevice(device)}
                  variant={device.current ? 'danger' : 'outline'}
                  loading={busy}
                />
              </View>
            ))}
          </Card>

          <Card style={{ gap: space[3] }}>
            <AppText heading weight="semibold">{t('profile.pushTitle')}</AppText>
            <AppText muted size="sm">{t('profile.pushHelp')}</AppText>
            {PUSH_CATEGORIES.map((category) => {
              const row = preferences.find((item) => item.category === category)
              const enabled = row ? row.pushEnabled !== false : true
              return (
                <View key={category} style={styles.deviceRow}>
                  <AppText style={{ flex: 1 }}>{t(`profile.push${category[0].toUpperCase()}${category.slice(1)}`)}</AppText>
                  <Switch
                    value={enabled}
                    onValueChange={(value) => onTogglePush(category, value)}
                    trackColor={{ false: colors.borderStrong, true: colors.primary600 }}
                    thumbColor={enabled ? colors.onPrimary : colors.heading}
                    accessibilityLabel={t(`profile.push${category[0].toUpperCase()}${category.slice(1)}`)}
                  />
                </View>
              )
            })}
          </Card>

          <Card style={{ gap: space[3] }}>
            <AppText heading weight="semibold">{t('profile.appearance')}</AppText>
            <View style={styles.langs}>
              {['light', 'dark', 'system'].map((mode) => (
                <Pressable
                  key={mode}
                  onPress={() => setPreference(mode)}
                  style={[
                    styles.lang,
                    { borderColor: colors.border, backgroundColor: colors.surfaceMuted },
                    preference === mode && { borderColor: colors.primary, backgroundColor: colors.primary50 },
                  ]}
                >
                  <AppText weight="medium" numberOfLines={1}>
                    {t(mode === 'light' ? 'profile.appearanceLight' : mode === 'dark' ? 'profile.appearanceDark' : 'profile.appearanceSystem')}
                  </AppText>
                </Pressable>
              ))}
            </View>
          </Card>

          <Card style={{ gap: space[3] }}>
            <AppText heading weight="semibold">{t('profile.language')}</AppText>
            <View style={styles.langs}>
              {['en', 'gu', 'hi'].map((code) => (
                <Pressable
                  key={code}
                  onPress={() => onChangeLanguage(code)}
                  style={[
                    styles.lang,
                    { borderColor: colors.border, backgroundColor: colors.surfaceMuted },
                    language === code && { borderColor: colors.primary, backgroundColor: colors.primary50 },
                  ]}
                >
                  <AppText weight="medium">{t(`language.${code}`)}</AppText>
                </Pressable>
              ))}
            </View>
          </Card>

          <AppButton testID="sign-out" title={t('profile.signOut')} onPress={onSignOut} variant="danger" />
        </ScrollView>
      )}
    </Screen>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[4], paddingBottom: space[12] },
  hero: { alignItems: 'center', gap: space[2] },
  avatar: {
    width: 84,
    height: 84,
    borderRadius: 42,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
  },
  avatarImage: { width: 84, height: 84 },
  deviceRow: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  langs: { flexDirection: 'row', gap: space[2] },
  lang: {
    flex: 1,
    borderWidth: 1,
    borderRadius: radius.sm,
    paddingVertical: space[3],
    paddingHorizontal: space[1],
    alignItems: 'center',
  },
})
