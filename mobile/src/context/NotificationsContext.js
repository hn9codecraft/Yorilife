import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { AppState } from 'react-native'
import { useRouter } from 'expo-router'
import { fetchNotifications, markNotificationRead } from '../api/app.js'
import { useSession } from './SessionContext.js'
import { notificationRoute, viewerEmployeeId } from '../notifications/copy.js'

const NotificationsContext = createContext(null)

export function NotificationsProvider({ children }) {
  const { token, user } = useSession()
  const router = useRouter()
  const [unreadCount, setUnreadCount] = useState(0)

  const refresh = useCallback(async () => {
    if (!token) {
      setUnreadCount(0)
      return
    }
    try {
      const data = await fetchNotifications(token, { limit: 1 })
      setUnreadCount(data.unreadCount)
    } catch {
      // Keep the last count when the network fails. The list screen can retry.
    }
  }, [token])

  useEffect(() => {
    refresh()
  }, [refresh])

  useEffect(() => {
    if (typeof AppState?.addEventListener !== 'function') return undefined
    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'active') refresh()
    })
    return () => sub.remove()
  }, [refresh])

  const open = useCallback(async (item) => {
    if (token && item?.id && !item.read) {
      try {
        await markNotificationRead(token, item.id)
        setUnreadCount((count) => Math.max(0, count - 1))
      } catch {
        // Opening the screen still works. The badge stays until mark-read succeeds.
      }
    }
    router.push(notificationRoute(item, { employeeId: viewerEmployeeId(user), managesTeam: Boolean(user?.managesTeam) }))
  }, [token, user, router])

  const value = useMemo(() => ({ unreadCount, refresh, open, setUnreadCount }), [unreadCount, refresh, open])

  return <NotificationsContext.Provider value={value}>{children}</NotificationsContext.Provider>
}

export function useNotifications() {
  const value = useContext(NotificationsContext)
  if (!value) throw new Error('useNotifications must be used inside NotificationsProvider')
  return value
}
