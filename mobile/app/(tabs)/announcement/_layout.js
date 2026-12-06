import { Stack } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { familyFor } from '../../../src/theme/tokens.js'
import { useLang } from '../../../src/components/ui.js'
import { stackHeaderOptions } from '../../../src/theme/chrome.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'

export default function AnnouncementStack() {
  const { t } = useTranslation()
  const { colors } = useTheme()
  const language = useLang()
  return (
    <Stack
      screenOptions={stackHeaderOptions(colors, familyFor(language, 'medium'))}
    >
      <Stack.Screen name="index" options={{ title: t("announcement.title") }} />
      <Stack.Screen name="[id]" options={{ title: t('announcement.title') }} />
    </Stack>
  )
}
