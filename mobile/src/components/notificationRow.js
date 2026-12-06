import { Pressable, StyleSheet, View } from 'react-native'
import { useTranslation } from 'react-i18next'
import { AppText, Card } from './ui.js'
import { AppIcon, iconSize } from '../theme/icons.js'
import { presentNotification } from '../notifications/copy.js'
import { notificationIcon } from '../notifications/icon.js'
import { formatDate } from '../utils/format.js'
import { ICON_LABEL_GAP, iconFirstLineOffset, lineHeight } from '../theme/align.js'
import { space } from '../theme/tokens.js'
import { useTheme } from '../theme/ThemeContext.js'

/**
 * One notification: icon, title, then time under the title.
 * The icon is parked on the first line (flex-start plus a top offset of
 * (lineHeight - iconSize) / 2) so a long Super Admin edit sentence does not
 * leave the icon floating in the middle of the block.
 */
export function NotificationRow({ item, language = 'en', onPress }) {
  const { colors } = useTheme()
  const { t } = useTranslation()
  const copy = presentNotification(item, language)
  const size = iconSize.md
  const offset = iconFirstLineOffset(size, lineHeight.base)
  return (
    <Pressable onPress={onPress} accessibilityRole="button">
      <Card style={[styles.card, item?.read ? null : { borderColor: colors.primary, borderWidth: 1 }]}>
        <View style={styles.row}>
          <View style={[styles.icon, { marginTop: offset }]}>
            <AppIcon name={notificationIcon(item?.type)} size={size} color={colors.primary} />
          </View>
          <View style={styles.body}>
            <AppText weight="medium">{t(copy.key, { ...copy.values, defaultValue: item?.type })}</AppText>
            {item?.createdAt ? <AppText size="xs" muted>{formatDate(item.createdAt, language)}</AppText> : null}
          </View>
        </View>
      </Card>
    </Pressable>
  )
}

const styles = StyleSheet.create({
  card: { gap: 0 },
  row: { flexDirection: 'row', alignItems: 'flex-start', gap: ICON_LABEL_GAP },
  icon: { flexGrow: 0, flexShrink: 0 },
  body: { flex: 1, minWidth: 0, gap: space[0.5] },
})
