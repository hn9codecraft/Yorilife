import { useCallback, useState } from 'react'
import { useRefreshOnActive } from '../../../src/navigation/refreshOnActive.js'
import { ActivityIndicator, ScrollView, StyleSheet, View } from 'react-native'
import { useFocusEffect, useLocalSearchParams } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { SafeAreaView } from 'react-native-safe-area-context'
import { AppText, Card, ErrorBanner, PageHeader, Screen } from '../../../src/components/ui.js'
import { useSession } from '../../../src/context/SessionContext.js'
import { fetchAnnouncement } from '../../../src/api/app.js'
import { errorText, isAuthFailure } from '../../../src/api/errors.js'
import { announcementId } from '../../../src/announcements/route.js'
import { formatDate } from '../../../src/utils/format.js'
import { space } from '../../../src/theme/tokens.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'
import { useTabBarHeight } from '../../../src/theme/layout.js'

export default function AnnouncementDetailScreen() {
  const { colors } = useTheme()
  const { id } = useLocalSearchParams()
  const noticeId = announcementId(id)
  const { t, i18n } = useTranslation()
  const tabBarHeight = useTabBarHeight()
  const { token, expireAndHold } = useSession()
  const language = i18n.resolvedLanguage || 'en'
  const [item, setItem] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)

  const load = useCallback(async (soft = false) => {
    if (!token || !noticeId) {
      setLoading(false)
      setError(t('announcement.missing'))
      return
    }
    if (!soft) setLoading(true)
    setError('')
    try {
      setItem(await fetchAnnouncement(token, noticeId))
    } catch (err) {
      if (isAuthFailure(err)) {
        await expireAndHold(null)
        return
      }
      setItem(null)
      setError(errorText(err, t))
    } finally {
      setLoading(false)
    }
  }, [token, noticeId, t, expireAndHold])

  useFocusEffect(useCallback(() => { load() }, [load]))
  useRefreshOnActive(load)

  return (
    <Screen>
      <SafeAreaView style={{ flex: 1 }} edges={['left', 'right']}>
        {loading ? (
          <View style={styles.center}><ActivityIndicator color={colors.primary} /></View>
        ) : (
          <ScrollView contentContainerStyle={[styles.content, { paddingBottom: tabBarHeight }]}>
            <ErrorBanner message={error} onRetry={load} />
            {item ? (
              <View testID="announcement-detail" style={{ gap: space[4] }}>
                <PageHeader title={item.title} subtitle={formatDate(item.publishedAt, language)}>
                  {item.pinned ? (
                    <AppText size="xs" weight="semibold" color={colors.warningText}>{t('announcement.pinned')}</AppText>
                  ) : null}
                </PageHeader>
                <Card style={{ gap: space[3] }}>
                  <AppText>{item.bodyText || item.excerpt || ''}</AppText>
                </Card>
              </View>
            ) : null}
          </ScrollView>
        )}
      </SafeAreaView>
    </Screen>
  )
}

const styles = StyleSheet.create({
  bar: { paddingHorizontal: space[4], paddingVertical: space[3] },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  content: { padding: space[4], paddingBottom: space[12] },
})
