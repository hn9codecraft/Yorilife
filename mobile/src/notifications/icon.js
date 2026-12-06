/** Icon for a notification type. Unknown and retired types use the bell. */
export function notificationIcon(type) {
  switch (type) {
    case 'entry_edited_by_admin':
      return 'entry'
    case 'announcement_published':
      return 'announcement'
    case 'profile_change_approved':
    case 'profile_change_rejected':
    case 'password_reset_completed':
    case 'password_reset_requested':
      return 'profile'
    default:
      return 'notifications'
  }
}
