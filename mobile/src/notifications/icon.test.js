import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { fileURLToPath } from 'node:url'
import { notificationIcon } from './icon.js'
import { iconFirstLineOffset, lineHeight } from '../theme/align.js'
import { iconSize } from '../theme/iconMap.js'

const read = (file) => readFileSync(fileURLToPath(new URL(file, import.meta.url)), 'utf8')

describe('notification row', () => {
  it('picks an icon for each type and a bell for anything else', () => {
    assert.equal(notificationIcon('entry_edited_by_admin'), 'entry')
    assert.equal(notificationIcon('announcement_published'), 'announcement')
    assert.equal(notificationIcon('profile_change_approved'), 'profile')
    assert.equal(notificationIcon('password_reset_completed'), 'profile')
    assert.equal(notificationIcon('something_old'), 'notifications')
    assert.equal(notificationIcon(undefined), 'notifications')
  })

  it('aligns the icon with the first line, not the middle of a long title', () => {
    const source = read('../components/notificationRow.js')
    assert.match(source, /alignItems: 'flex-start'/)
    assert.match(source, /iconFirstLineOffset\(/)
    assert.equal(iconFirstLineOffset(iconSize.md, lineHeight.base), (lineHeight.base - iconSize.md) / 2)
  })

  it('is used on Home and on the notifications screen', () => {
    const home = read('../../app/(tabs)/index.js')
    const list = read('../../app/(tabs)/notifications.js')
    assert.match(home, /<NotificationRow /)
    assert.match(list, /<NotificationRow /)
  })
})
