import { Text, View } from 'react-native'
import { AppIcon } from './icons.js'
import { iconSize } from './iconMap.js'
import { useSegments } from 'expo-router'
import { headerIconName, screenFromSegments } from './headerIcon.js'
import { fontSize } from './tokens.js'
import { lineHeight } from './align.js'

function ScreenTitle({ children, tintColor, fontFamily }) {
  const segments = useSegments()
  const { routeName, parentName } = screenFromSegments(segments)
  const icon = headerIconName(routeName, parentName)
  const color = tintColor || '#ffffff'
  return (
    <View testID="screen-header" style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'flex-start', gap: 8 }}>
      <AppIcon name={icon} size={iconSize.toolbar} color={color} />
      <Text
        numberOfLines={1}
        style={{
          color,
          fontFamily,
          fontSize: fontSize.lg,
          lineHeight: lineHeight.lg,
          includeFontPadding: false,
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
