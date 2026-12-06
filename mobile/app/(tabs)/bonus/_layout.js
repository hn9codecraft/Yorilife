import { Pressable } from 'react-native'
import { Stack, useRouter } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { familyFor } from '../../../src/theme/tokens.js'
import { useLang } from '../../../src/components/ui.js'
import { AppIcon, iconSize } from '../../../src/theme/icons.js'
import { stackHeaderOptions } from '../../../src/theme/chrome.js'
import { useTheme } from '../../../src/theme/ThemeContext.js'

/** Reached from the Home boxes only; it has no tab of its own. */
export default function BonusStack() {
  const { t } = useTranslation()
  const { colors } = useTheme()
  const language = useLang()
  const router = useRouter()
  return (
    <Stack screenOptions={stackHeaderOptions(colors, familyFor(language, 'medium'))}>
      <Stack.Screen
        name="index"
        options={{
          title: t('bonus.title'),
          headerLeft: () => (
            <Pressable
              testID="bonus-back-home"
              accessibilityRole="button"
              accessibilityLabel={t('bonus.backHome')}
              onPress={() => router.navigate('/(tabs)')}
              hitSlop={12}
              style={{ paddingRight: 8 }}
            >
              <AppIcon name="chevronLeft" size={iconSize.toolbar} color={colors.onPrimary} />
            </Pressable>
          ),
        }}
      />
      <Stack.Screen name="[employeeId]" options={{ title: t('bonus.months') }} />
    </Stack>
  )
}
