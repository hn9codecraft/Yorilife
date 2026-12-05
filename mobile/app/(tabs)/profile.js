import { useCallback, useRef, useState } from 'react'
import { useRefreshOnActive } from '../../src/navigation/refreshOnActive.js'
import { ActivityIndicator, Alert, Image, Modal, Platform, Pressable, RefreshControl, ScrollView, StyleSheet, Switch, View } from 'react-native'
import { useFocusEffect } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { AppIcon } from '../../src/theme/icons.js'
import { iconSize } from '../../src/theme/iconMap.js'
import * as ImagePicker from 'expo-image-picker'
import { AppButton, AppField, AppText, Card, ErrorBanner, Screen } from '../../src/components/ui.js'
import { useSession } from '../../src/context/SessionContext.js'
import { useNotifications } from '../../src/context/NotificationsContext.js'
import { fetchNotificationPreferences, fetchProfile, fetchProfilePhoto, requestProfileChange, saveNotificationPreference, uploadPhoto } from '../../src/api/app.js'
import { PUSH_CATEGORIES } from '../../src/notifications/copy.js'
import { isAuthFailure } from '../../src/api/errors.js'
import { changeAppLanguage } from '../../src/i18n/index.js'
import { initials } from '../../src/utils/format.js'
import { radius, space } from '../../src/theme/tokens.js'
import { useTheme } from '../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../src/theme/layout.js'
import { PHOTO_PICKER_OPTIONS, photoFileFromAsset, photoRejection } from '../../src/profile/photo.js'
import { changedFields, formFromProfile, isPushEnabled, profileHeading, withPreference } from '../../src/profile/form.js'

const AVATAR = 76
const PREVIEW = 160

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
  const [sent, setSent] = useState(false)
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [photoBusy, setPhotoBusy] = useState(false)
  const [refreshing, setRefreshing] = useState(false)
  const [preferences, setPreferences] = useState([])
  const [photoUri, setPhotoUri] = useState(null)
  const [photoSheet, setPhotoSheet] = useState(false)
  const [draftPhoto, setDraftPhoto] = useState(null)
  const dirty = useRef(false)

  const applyProfile = (data) => {
    const next = data?.profile || null
    const waiting = data?.pendingRequest || null
    setProfile(next)
    setPending(waiting)
    if (dirty.current) return
    setForm(formFromProfile(next, waiting))
  }

  const load = useCallback(async (soft = false) => {
    if (!token) return
    if (!soft) setLoading(true)
    setError('')
    try {
      const [profileResult, preferenceResult] = await Promise.allSettled([
        fetchProfile(token),
        fetchNotificationPreferences(token),
      ])
      if (profileResult.status === 'rejected') throw profileResult.reason
      applyProfile(profileResult.value)
      if (profileResult.value?.profile?.hasPhoto) {
        fetchProfilePhoto(token).then((uri) => { if (uri) setPhotoUri((prev) => prev || uri) }).catch(() => {})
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

  const setField = (key) => (value) => {
    dirty.current = true
    setSent(false)
    setForm((f) => ({ ...f, [key]: value }))
  }

  const onRequest = async () => {
    const fields = changedFields(form, profile)
    if (Object.keys(fields).length === 0) {
      setError(t('profile.noChanges'))
      return
    }
    setBusy(true)
    setError('')
    setSent(false)
    try {
      const request = await requestProfileChange(token, fields)
      dirty.current = false
      setPending(request)
      setForm(formFromProfile(profile, request))
      setSent(true)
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

  const pickPhoto = async (source) => {
    setPhotoSheet(false)
    setError('')
    let result
    try {
      if (source === 'camera') {
        const permission = await ImagePicker.requestCameraPermissionsAsync()
        if (!permission?.granted) {
          setError(t('profile.cameraDenied'))
          return
        }
        result = await ImagePicker.launchCameraAsync(PHOTO_PICKER_OPTIONS)
      } else {
        if (Platform.OS !== 'web') {
          const permission = await ImagePicker.requestMediaLibraryPermissionsAsync()
          if (permission && permission.granted === false && permission.accessPrivileges !== 'limited') {
            setError(t('profile.galleryDenied'))
            return
          }
        }
        result = await ImagePicker.launchImageLibraryAsync(PHOTO_PICKER_OPTIONS)
      }
    } catch (err) {
      setError(err?.message || t('common.network'))
      return
    }
    if (!result || result.canceled || !result.assets?.[0]) return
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
    setDraftPhoto(asset)
  }

  const onCancelDraftPhoto = () => {
    if (photoBusy) return
    setDraftPhoto(null)
  }

  const onSaveDraftPhoto = async () => {
    const asset = draftPhoto
    if (!asset || photoBusy) return
    setPhotoBusy(true)
    setError('')
    try {
      const file = photoFileFromAsset(asset)
      if (typeof File !== 'undefined' && asset.file) {
        await uploadPhoto(token, asset.file)
      } else {
        await uploadPhoto(token, file)
      }
      setPhotoUri(asset.uri)
      setDraftPhoto(null)
      await load(true)
      await refreshUser()
    } catch (err) {
      if (isAuthFailure(err)) {
        await expireAndHold(null)
        return
      }
      setError(err.message || t('common.network'))
    } finally {
      setPhotoBusy(false)
    }
  }

  const onChangeLanguage = async (code) => {
    await setLanguage(code)
    changeAppLanguage(code)
  }

  const onTogglePush = async (category, pushEnabled) => {
    const before = isPushEnabled(preferences, category)
    setPreferences((rows) => withPreference(rows, category, pushEnabled))
    try {
      await saveNotificationPreference(token, category, pushEnabled)
    } catch (err) {
      setPreferences((rows) => withPreference(rows, category, before))
      if (isAuthFailure(err)) {
        await expireAndHold(null)
        return
      }
      setError(err.message || t('common.network'))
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

  const heading = profileHeading(profile, user?.name)
  const status = sent
    ? { text: t('profile.sent'), bg: colors.successBg, fg: colors.successText, border: colors.success, icon: 'sent' }
    : pending
      ? { text: t('profile.pending'), bg: colors.warningBg, fg: colors.warningText, border: colors.warning, icon: 'pending' }
      : null

  return (
    <Screen>
      {loading ? (
        <View style={styles.center}><ActivityIndicator color={colors.primary} /></View>
      ) : (
        <ScrollView
          testID="profile-scroll"
          contentContainerStyle={[styles.content, { paddingBottom: tabBarHeight + space[6] }]}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(true) }} tintColor={colors.primary} />}
        >
          <ErrorBanner message={error} />
          <Card style={styles.heroCard} testID="profile-hero">
            <View style={styles.avatarWrap}>
              <View style={[styles.avatar, { backgroundColor: colors.primary50, borderColor: colors.primary200 }]}>
                {photoUri ? (
                  <Image source={{ uri: photoUri }} style={styles.avatarImage} accessibilityLabel={heading.name} />
                ) : (
                  <AppText heading size="xl" weight="semibold" color={colors.onSubtle}>{initials(heading.name)}</AppText>
                )}
                {photoBusy ? (
                  <View style={[styles.avatarBusy, { backgroundColor: colors.overlay }]}><ActivityIndicator color={colors.onPrimary} /></View>
                ) : null}
              </View>
              <Pressable
                testID="profile-photo-edit"
                accessibilityRole="button"
                accessibilityLabel={t('profile.photo')}
                onPress={() => setPhotoSheet(true)}
                disabled={photoBusy}
                hitSlop={8}
                style={({ pressed }) => [
                  styles.editBadge,
                  { backgroundColor: colors.primaryFill, borderColor: colors.surface, opacity: pressed ? 0.85 : 1 },
                ]}
              >
                <AppIcon name="photoEdit" size={iconSize.sm} color={colors.onPrimary} />
              </Pressable>
            </View>
            <View style={styles.heroText}>
              <AppText heading size="lg" weight="semibold" numberOfLines={2} testID="profile-title">
                {heading.name}
                {heading.code ? <AppText muted size="sm" weight="medium">{` (${heading.code})`}</AppText> : null}
              </AppText>
              {heading.subtitle ? <AppText muted size="sm" testID="profile-designation">{heading.subtitle}</AppText> : null}
            </View>
          </Card>

          <Card style={styles.section} testID="profile-details">
            <AppText heading weight="semibold">{t('profile.requestChange')}</AppText>
            {status ? (
              <View testID="profile-status" style={[styles.status, { backgroundColor: status.bg, borderColor: status.border }]}>
                <AppIcon name={status.icon} size={iconSize.md} color={status.fg} />
                <AppText size="sm" color={status.fg} style={{ flex: 1 }}>{status.text}</AppText>
              </View>
            ) : null}
            <View style={styles.fields}>
              <AppField testID="profile-first-name" label={t('profile.firstName')} value={form.firstName} onChangeText={setField('firstName')} autoCapitalize="words" />
              <AppField testID="profile-last-name" label={t('profile.lastName')} value={form.lastName} onChangeText={setField('lastName')} autoCapitalize="words" />
              <AppField testID="profile-phone" label={t('profile.phone')} value={form.phone} onChangeText={setField('phone')} keyboardType="phone-pad" />
              <AppField testID="profile-email" label={t('profile.email')} value={form.email} onChangeText={setField('email')} keyboardType="email-address" />
            </View>
            <View style={styles.actions}>
              <AppButton testID="profile-send" title={t('profile.sendRequest')} onPress={onRequest} loading={busy} />
            </View>
            <AppText muted size="xs" style={styles.note}>{t('profile.requestHelp')}</AppText>
          </Card>

          <Card style={styles.section}>
            <AppText heading weight="semibold">{t('profile.pushTitle')}</AppText>
            <AppText muted size="sm">{t('profile.pushHelp')}</AppText>
            {PUSH_CATEGORIES.map((category) => {
              const enabled = isPushEnabled(preferences, category)
              const label = t(`profile.push${category[0].toUpperCase()}${category.slice(1)}`)
              return (
                <View key={category} style={styles.row}>
                  <AppText style={{ flex: 1 }}>{label}</AppText>
                  <Switch
                    testID={`push-${category}`}
                    value={enabled}
                    onValueChange={(value) => onTogglePush(category, value)}
                    trackColor={{ false: colors.borderStrong, true: colors.primary600 }}
                    ios_backgroundColor={colors.borderStrong}
                    thumbColor={Platform.OS === 'android' ? (enabled ? colors.onPrimary : colors.surface) : undefined}
                    accessibilityLabel={label}
                  />
                </View>
              )
            })}
          </Card>

          <Card style={styles.section}>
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
                  <AppText weight="medium" numberOfLines={1} color={preference === mode ? colors.onSubtle : undefined}>
                    {t(mode === 'light' ? 'profile.appearanceLight' : mode === 'dark' ? 'profile.appearanceDark' : 'profile.appearanceSystem')}
                  </AppText>
                </Pressable>
              ))}
            </View>
          </Card>

          <Card style={styles.section}>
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
                  <AppText weight="medium" color={language === code ? colors.onSubtle : undefined}>{t(`language.${code}`)}</AppText>
                </Pressable>
              ))}
            </View>
          </Card>

          <View style={styles.signOut}>
            <AppButton testID="sign-out" title={t('profile.signOut')} onPress={onSignOut} variant="danger" />
          </View>
        </ScrollView>
      )}

      <Modal visible={photoSheet} transparent animationType="slide" onRequestClose={() => setPhotoSheet(false)}>
        <Pressable testID="photo-sheet-backdrop" style={[styles.backdrop, { backgroundColor: colors.overlay }]} onPress={() => setPhotoSheet(false)}>
          <Pressable testID="photo-sheet" style={[styles.sheet, { backgroundColor: colors.surface, borderColor: colors.border }]} onPress={() => {}}>
            <View style={[styles.grabber, { backgroundColor: colors.borderStrong }]} />
            <AppText heading weight="semibold" size="lg">{t('profile.photoTitle')}</AppText>
            <View style={styles.sheetActions}>
              <AppButton testID="photo-take" icon="takePhoto" title={t('profile.takePhoto')} onPress={() => pickPhoto('camera')} />
              <AppButton testID="photo-upload" icon="uploadPhoto" title={t('profile.uploadPhoto')} onPress={() => pickPhoto('library')} variant="outline" />
            </View>
            <AppText muted size="xs" style={{ textAlign: 'center' }}>{t('profile.photoHint')}</AppText>
            <AppButton title={t('common.cancel')} onPress={() => setPhotoSheet(false)} variant="ghost" />
          </Pressable>
        </Pressable>
      </Modal>

      <Modal visible={Boolean(draftPhoto)} transparent animationType="fade" onRequestClose={onCancelDraftPhoto}>
        <Pressable testID="photo-preview-backdrop" style={[styles.backdrop, styles.previewBackdrop, { backgroundColor: colors.overlay }]} onPress={onCancelDraftPhoto}>
          <Pressable testID="photo-preview" style={[styles.previewSheet, { backgroundColor: colors.surface, borderColor: colors.border }]} onPress={() => {}}>
            <AppText heading weight="semibold" size="lg">{t('profile.photoTitle')}</AppText>
            <View style={styles.previewAvatarWrap}>
              <View style={[styles.previewAvatar, { backgroundColor: colors.primary50, borderColor: colors.primary200 }]}>
                {draftPhoto?.uri ? (
                  <Image source={{ uri: draftPhoto.uri }} style={styles.previewAvatarImage} accessibilityLabel={t('profile.photoTitle')} />
                ) : null}
              </View>
            </View>
            <AppText muted size="xs" style={{ textAlign: 'center' }}>{t('profile.photoHint')}</AppText>
            <View style={styles.sheetActions}>
              <AppButton testID="photo-save" title={t('profile.savePhoto')} onPress={onSaveDraftPhoto} loading={photoBusy} />
              <AppButton testID="photo-preview-cancel" title={t('common.cancel')} onPress={onCancelDraftPhoto} variant="ghost" disabled={photoBusy} />
            </View>
          </Pressable>
        </Pressable>
      </Modal>
    </Screen>
  )
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], gap: space[5] },
  heroCard: { flexDirection: 'row', alignItems: 'center', gap: space[4] },
  avatarWrap: { width: AVATAR, height: AVATAR },
  avatar: {
    width: AVATAR,
    height: AVATAR,
    borderRadius: AVATAR / 2,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
  },
  avatarImage: { width: AVATAR, height: AVATAR },
  avatarBusy: { ...StyleSheet.absoluteFillObject, alignItems: 'center', justifyContent: 'center' },
  editBadge: {
    position: 'absolute',
    top: -2,
    right: -2,
    width: 28,
    height: 28,
    borderRadius: 14,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
  },
  heroText: { flex: 1, minWidth: 0, gap: space[1] },
  section: { gap: space[3] },
  status: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: space[2],
    borderWidth: 1,
    borderRadius: radius.md,
    paddingHorizontal: space[3],
    paddingVertical: space[2],
  },
  fields: { gap: space[4] },
  actions: { marginTop: space[2] },
  note: { marginTop: space[1] },
  row: { flexDirection: 'row', alignItems: 'center', gap: space[3], minHeight: 44 },
  langs: { flexDirection: 'row', gap: space[2] },
  lang: {
    flex: 1,
    borderWidth: 1,
    borderRadius: radius.sm,
    paddingVertical: space[3],
    paddingHorizontal: space[1],
    alignItems: 'center',
  },
  signOut: { marginTop: space[6] },
  backdrop: { flex: 1, justifyContent: 'flex-end' },
  sheet: {
    borderTopLeftRadius: radius.lg,
    borderTopRightRadius: radius.lg,
    borderWidth: 1,
    padding: space[5],
    paddingBottom: space[8],
    gap: space[4],
  },
  grabber: { alignSelf: 'center', width: 40, height: 4, borderRadius: 2 },
  sheetActions: { gap: space[3] },
  previewBackdrop: { justifyContent: 'center', padding: space[5] },
  previewSheet: {
    borderRadius: radius.lg,
    borderWidth: 1,
    padding: space[5],
    gap: space[4],
    alignItems: 'center',
  },
  previewAvatarWrap: { alignItems: 'center' },
  previewAvatar: {
    width: PREVIEW,
    height: PREVIEW,
    borderRadius: PREVIEW / 2,
    borderWidth: 1,
    overflow: 'hidden',
    alignItems: 'center',
    justifyContent: 'center',
  },
  previewAvatarImage: { width: PREVIEW, height: PREVIEW },
})
