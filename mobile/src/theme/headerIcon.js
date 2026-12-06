import { ERP_ICONS } from './iconMap.js'

const ICONS = {
  index: ERP_ICONS.home,
  entry: ERP_ICONS.entry,
  profile: ERP_ICONS.profile,
  notifications: ERP_ICONS.notifications,
  team: ERP_ICONS.team,
  announcement: ERP_ICONS.announcement,
  bonus: ERP_ICONS.bonus,
  language: ERP_ICONS.language,
  login: ERP_ICONS.login,
  'forgot-password': ERP_ICONS['forgot-password'],
  'new-password': ERP_ICONS['new-password'],
}

/** Expo Router groups such as `(tabs)` are not screens; Home is the group's index. */
function isGroup(name) {
  return /^\(.*\)$/.test(String(name || ''))
}

/** Last real screen name from router segments; a bare `(tabs)` means Home. */
export function screenFromSegments(segments = []) {
  const names = segments.map(String).filter((n) => n && !isGroup(n))
  const routeName = names[names.length - 1] || 'index'
  const parentName = names.includes('team') ? 'team' : names.includes('announcement') ? 'announcement' : names.includes('bonus') ? 'bonus' : ''
  return { routeName, parentName }
}

/** Icon for a screen. Nested team and notice stacks share the name `index`. */
export function headerIconName(routeName, parentName = '') {
  if (parentName === 'team' && routeName === '[id]') return ERP_ICONS.teamMember
  if (parentName === 'team') return ERP_ICONS.team
  if (parentName === 'announcement') return ERP_ICONS.announcement
  if (parentName === 'bonus') return ERP_ICONS.bonus
  if (!routeName || isGroup(routeName)) return ICONS.index
  return ICONS[routeName] || ICONS.index
}

export function parentRouteName(navigation) {
  const parent = navigation?.getParent?.()
  const state = parent?.getState?.()
  if (!state || !Array.isArray(state.routes)) return ''
  return state.routes[state.index]?.name || ''
}
