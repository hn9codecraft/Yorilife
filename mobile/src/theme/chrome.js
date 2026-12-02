import { View } from 'react-native'
import { fontSize } from './tokens.js'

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

/** Stack / tab header: brand gradient, white title, page colour behind the scene. */
export function stackHeaderOptions(colors, fontFamily) {
  return {
    headerStyle: { backgroundColor: colors.headerFrom },
    headerBackground: () => <HeaderBackground colors={colors} />,
    headerTintColor: colors.onPrimary,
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
