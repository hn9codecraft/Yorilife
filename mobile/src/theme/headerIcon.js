const ICONS = {
  index: 'home-outline',
  entry: 'create-outline',
  profile: 'person-outline',
  notifications: 'notifications-outline',
  team: 'people-outline',
  announcement: 'megaphone-outline',
}

/** Icon for a screen. Nested team and notice stacks share the name `index`. */
export function headerIconName(routeName, parentName = '') {
  if (parentName === 'team' && routeName === '[id]') return 'person-outline'
  if (parentName === 'team') return 'people-outline'
  if (parentName === 'announcement') return 'megaphone-outline'
  return ICONS[routeName] || 'ellipse-outline'
}

export function parentRouteName(navigation) {
  const parent = navigation?.getParent?.()
  const state = parent?.getState?.()
  if (!state || !Array.isArray(state.routes)) return ''
  return state.routes[state.index]?.name || ''
}
