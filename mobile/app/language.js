import { useState } from 'react'
import { Pressable, StyleSheet, View } from 'react-native'
import { useRouter } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { SafeAreaView } from 'react-native-safe-area-context'
import { AppButton, AppText, BrandMark, Screen } from '../src/components/ui.js'
import { useSession } from '../src/context/SessionContext.js'
import { changeAppLanguage } from '../src/i18n/index.js'
import { radius, space } from '../src/theme/tokens.js'
import { useTheme } from '../src/theme/ThemeContext.js'

const OPTIONS = [
  { code: 'en', native: 'nativeEn', label: 'en' },
  { code: 'gu', native: 'nativeGu', label: 'gu' },
  { code: 'hi', native: 'nativeHi', label: 'hi' },
]

export default function LanguageScreen() {
  const { colors } = useTheme()
  const { t } = useTranslation()
  const { language, suggestedLanguage, setLanguage, token, mustChangePassword } = useSession()
  const router = useRouter()
  const [selected, setSelected] = useState(language || suggestedLanguage || 'en')

  const onSelect = (code) => {
    setSelected(code)
    changeAppLanguage(code)
  }

  const onContinue = async () => {
    await setLanguage(selected)
    if (!token) router.replace('/login')
    else if (mustChangePassword) router.replace('/new-password')
    else router.replace('/(tabs)')
  }

  return (
    <Screen>
      <SafeAreaView style={styles.safe}>
        <BrandMark />
        <View style={styles.copy}>
          <AppText heading size="2xl" weight="semibold" style={{ textAlign: 'center' }}>{t('language.title')}</AppText>
          <AppText muted style={{ textAlign: 'center' }}>{t('language.subtitle')}</AppText>
        </View>
        <View style={styles.list}>
          {OPTIONS.map((option) => {
            const active = selected === option.code
            return (
              <Pressable
                key={option.code}
                testID={`language-${option.code}`}
                onPress={() => onSelect(option.code)}
                style={[
                  styles.option,
                  { borderColor: colors.border, backgroundColor: colors.glass },
                  active && { borderColor: colors.primary, backgroundColor: colors.primary50 },
                ]}
                accessibilityRole="button"
                accessibilityState={{ selected: active }}
              >
                <AppText size="lg" weight="semibold">{t(`language.${option.native}`)}</AppText>
                <AppText muted size="sm">{t(`language.${option.label}`)}</AppText>
              </Pressable>
            )
          })}
        </View>
        <AppButton testID="language-continue" title={t('language.continue')} onPress={onContinue} />
      </SafeAreaView>
    </Screen>
  )
}

const styles = StyleSheet.create({
  safe: {
    flex: 1,
    padding: space[6],
    justifyContent: 'center',
    gap: space[6],
  },
  copy: { gap: space[2], alignItems: 'center' },
  list: { gap: space[3] },
  option: {
    borderWidth: 1,
    borderRadius: radius.md,
    padding: space[4],
    gap: space[1],
  },
})
