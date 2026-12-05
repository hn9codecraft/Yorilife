import { createElement } from 'react'
import { createIconSet } from '@expo/vector-icons'
import glyphMap from './bootstrap-icons.json'
import { glyphFor, iconSize } from './iconMap.js'

export { ERP_ICONS, glyphFor, iconSize } from './iconMap.js'

/** Same Bootstrap Icons 1.13.2 font the ERP loads. Vendored; no extra npm package. */
export const BootstrapIcons = createIconSet(
  glyphMap,
  'bootstrap-icons',
  require('../../assets/fonts/bootstrap-icons.ttf'),
)

export function AppIcon({ name, size = iconSize.toolbar, color, ...rest }) {
  return createElement(BootstrapIcons, { name: glyphFor(name), size, color, ...rest })
}
