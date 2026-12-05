import { Text, View } from 'react-native'
import { Ionicons } from '@expo/vector-icons'
import { useSegments } from 'expo-router'
import { headerIconName } from './headerIcon.js'
import { fontSize } from './tokens.js'

function ScreenTitle({ children, tintColor, fontFamily }) {
  const segments = useSegments()
  const names = segments.map(String)
  const routeName = names[names.length - 1] || 'index'
  const parentName = names.includes('team') ? 'team' : names.includes('announcement') ? 'announcement' : names[0] || ''
  const icon = headerIconName(routeName, parentName)
  const color = tintColor || '#ffffff'
  return (
    <View testID="screen-header" style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'flex-start', gap: 8 }}>
      <Ionicons name={icon} size={20} color={color} />
      <Text
        numberOfLines={1}
        style={{
          color,
          fontFamily,
          fontSize: fontSize.lg,
          textAlign: 'left',
        }}
      >
        {children}
      </Text>
    </View>
  )
}

export function HeaderBackground({ colors }) {
  return (
    <View
      style={{
        flex: 1,
        backgroundColor: colors.headerFrom,
        backgroundImage: `linear-gradient(105deg, ${colors.headerFrom} 0%, ${colors.headerTo} 100%)`,
      }}
    />
  )
}

/** Stack / tab header: brand gradient, white title, left-aligned with an icon. */
export function stackHeaderOptions(colors, fontFamily) {
  return {
    headerStyle: { backgroundColor: colors.headerFrom },
    headerBackground: () => <HeaderBackground colors={colors} />,
    headerTintColor: colors.onPrimary,
    headerTitleAlign: 'left',
    headerTitleContainerStyle: { alignItems: 'flex-start' },
    headerTitle: ({ children, tintColor }) => (
      <ScreenTitle tintColor={tintColor || colors.onPrimary} fontFamily={fontFamily}>{children}</ScreenTitle>
    ),
    headerTitleStyle: {
      fontFamily,
      fontSize: fontSize.lg,
      color: colors.onPrimary,
    },
    headerShadowVisible: false,
    contentStyle: { backgroundColor: colors.background },
    sceneStyle: { backgroundColor: colors.background },
  }
}
