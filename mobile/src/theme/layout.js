import { useSafeAreaInsets } from 'react-native-safe-area-context'

/** Icon + label + inner padding. Safe-area inset is added on top of this. */
export const TAB_BAR_BASE_HEIGHT = 64

export function tabBarHeightForInset(insetBottom = 0) {
  return TAB_BAR_BASE_HEIGHT + Math.max(0, Number(insetBottom) || 0)
}

export function useTabBarHeight() {
  const insets = useSafeAreaInsets()
  return tabBarHeightForInset(insets.bottom)
}

export function useTabBarLayout() {
  const insets = useSafeAreaInsets()
  const inset = Math.max(0, insets.bottom)
  return {
    inset,
    height: tabBarHeightForInset(inset),
    paddingBottom: inset,
    paddingTop: 8,
  }
}
