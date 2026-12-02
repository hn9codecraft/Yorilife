import { Pressable, StyleSheet, View } from 'react-native'
import { useRouter } from 'expo-router'
import { Ionicons } from '@expo/vector-icons'
import { AppText, useLang } from './ui.js'
import { colors, familyFor } from '../theme/tokens.js'
import { useTabBarLayout } from '../theme/layout.js'

const ICONS = {
  index: 'home-outline',
  entry: 'create-outline',
  team: 'people-outline',
  announcement: 'megaphone-outline',
  profile: 'person-outline',
}

const TEST_IDS = {
  index: 'tab-home',
  entry: 'tab-entry',
  team: 'tab-team',
  announcement: 'tab-announcement',
  profile: 'tab-profile',
}

const HREF = {
  index: '/(tabs)',
  entry: '/(tabs)/entry',
  team: '/(tabs)/team',
  announcement: '/(tabs)/announcement',
  profile: '/(tabs)/profile',
}

export function AppTabBar({ state, descriptors }) {
  const language = useLang()
  const router = useRouter()
  const { height, paddingBottom, paddingTop } = useTabBarLayout()
  const fontFamily = familyFor(language, 'medium')

  return (
    <View
      testID="tab-bar"
      style={[styles.bar, { height, paddingBottom, paddingTop }]}
    >
      {state.routes.map((route, index) => {
        const { options } = descriptors[route.key]
        if (options.href === null) return null
        const focused = state.index === index
        const color = focused ? colors.primary : colors.textSubtle
        const label = options.title ?? route.name
        const onPress = () => {
          if (focused) return
          router.navigate(HREF[route.name] || `/(tabs)/${route.name}`)
        }
        return (
          <Pressable
            key={route.key}
            testID={options.tabBarTestID || TEST_IDS[route.name]}
            accessibilityRole="tab"
            accessibilityState={{ selected: focused }}
            accessibilityLabel={label}
            onPress={onPress}
            style={styles.item}
          >
            <Ionicons name={ICONS[route.name] || 'ellipse-outline'} size={22} color={color} />
            <AppText
              size="xs"
              weight="medium"
              color={color}
              numberOfLines={1}
              style={[styles.label, { fontFamily }]}
            >
              {label}
            </AppText>
          </Pressable>
        )
      })}
    </View>
  )
}

const styles = StyleSheet.create({
  bar: {
    flexDirection: 'row',
    alignItems: 'stretch',
    backgroundColor: colors.surface,
    borderTopWidth: StyleSheet.hairlineWidth,
    borderTopColor: colors.border,
    overflow: 'visible',
  },
  item: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 2,
    minWidth: 0,
  },
  label: {
    lineHeight: 14,
    marginTop: 0,
    marginBottom: 0,
    paddingTop: 0,
    paddingBottom: 0,
    textAlign: 'center',
    includeFontPadding: false,
  },
})
