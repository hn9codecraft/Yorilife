import { Platform, Pressable, StyleSheet, View } from 'react-native'
import { useRouter } from 'expo-router'
import { Ionicons } from '@expo/vector-icons'
import { AppText, useLang } from './ui.js'
import { familyFor } from '../theme/tokens.js'
import { useTheme } from '../theme/ThemeContext.js'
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

export function AppTabBar({ state, descriptors, unreadCount = 0 }) {
  const { colors } = useTheme()
  const language = useLang()
  const router = useRouter()
  const { height, paddingBottom, paddingTop } = useTabBarLayout()
  const fontFamily = familyFor(language, 'medium')

  return (
    <View
      testID="tab-bar"
      style={[styles.bar, {
        height,
        paddingBottom,
        paddingTop,
        backgroundColor: colors.glass,
        borderTopColor: colors.glassBorder,
        ...(Platform.OS === 'web' ? { backdropFilter: 'blur(16px)' } : null),
      }]}
    >
      {state.routes.map((route, index) => {
        const { options } = descriptors[route.key]
        if (options.href === null || route.name === 'notifications') return null
        const focused = state.index === index
        const color = focused ? colors.link : colors.navMuted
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
            style={[styles.item, focused ? { backgroundColor: colors.primary50, borderColor: colors.primary, borderWidth: 1, borderRadius: 14 } : null]}
          >
            <View>
              <Ionicons name={ICONS[route.name] || 'ellipse-outline'} size={22} color={color} />
              {route.name === 'index' && unreadCount > 0 ? (
                <View style={[styles.badge, { backgroundColor: colors.danger }]} accessibilityLabel={`${unreadCount}`}>
                  <AppText size="xs" weight="semibold" color={colors.textInverse}>
                    {unreadCount > 9 ? '9+' : String(unreadCount)}
                  </AppText>
                </View>
              ) : null}
            </View>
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
    borderTopWidth: StyleSheet.hairlineWidth,
    overflow: 'visible',
  },
  item: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 2,
    minWidth: 0,
    marginHorizontal: 2,
    paddingVertical: 4,
    paddingHorizontal: 2,
  },
  badge: {
    position: 'absolute',
    top: -4,
    right: -10,
    minWidth: 16,
    height: 16,
    paddingHorizontal: 3,
    borderRadius: 8,
    alignItems: 'center',
    justifyContent: 'center',
  },
  label: {
    lineHeight: 16,
    marginTop: 0,
    marginBottom: 0,
    paddingTop: 0,
    paddingBottom: 0,
    textAlign: 'center',
    includeFontPadding: false,
  },
})
