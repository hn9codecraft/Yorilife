import { Stack } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { colors, familyFor, fontSize } from '../../../src/theme/tokens.js'
import { useLang } from '../../../src/components/ui.js'

export default function AnnouncementStack() {
  const { t } = useTranslation()
  const language = useLang()
  return (
    <Stack
      screenOptions={{
        headerStyle: { backgroundColor: colors.surface },
        headerTintColor: colors.heading,
        headerTitleStyle: { fontFamily: familyFor(language, 'medium'), fontSize: fontSize.lg, color: colors.heading },
        headerShadowVisible: false,
        contentStyle: { backgroundColor: colors.background },
      }}
    >
      <Stack.Screen name="index" options={{ title: t("announcement.title") }} />
      <Stack.Screen name="[id]" options={{ title: t('announcement.title') }} />
    </Stack>
  )
}
