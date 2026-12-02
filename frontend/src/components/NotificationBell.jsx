import { useCallback, useEffect, useId, useRef, useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api/client.js'
import { notificationHref, notificationText, unreadBadge } from '../data/notifications.js'

function when(value) {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return new Intl.DateTimeFormat('en-IN', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'Asia/Kolkata',
  }).format(date)
}

/**
 * Header bell for Super Admin and managers. The list is that person's office
 * notices (submissions, escalations, missed submits, profile and password
 * requests, and the month lock).
 */
export default function NotificationBell() {
  const panelId = useId()
  const rootRef = useRef(null)
  const [open, setOpen] = useState(false)
  const [items, setItems] = useState([])
  const [unreadCount, setUnreadCount] = useState(0)
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    try {
      const data = await api('/api/notifications?limit=20')
      setItems(Array.isArray(data.notifications) ? data.notifications : [])
      setUnreadCount(Number(data.unreadCount) || 0)
      setError('')
    } catch (err) {
      setError(err.message || 'Notifications could not be loaded.')
    }
  }, [])

  useEffect(() => {
    load()
  }, [load])

  useEffect(() => {
    if (!open) return undefined
    function onPointer(event) {
      if (rootRef.current && !rootRef.current.contains(event.target)) setOpen(false)
    }
    function onKey(event) {
      if (event.key === 'Escape') setOpen(false)
    }
    document.addEventListener('mousedown', onPointer)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onPointer)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  async function markOne(id) {
    await api(`/api/notifications/${id}/read`, { method: 'POST', body: {} })
    await load()
  }

  async function markAll() {
    await api('/api/notifications/read-all', { method: 'POST', body: {} })
    await load()
  }

  const badge = unreadBadge(unreadCount)
  const label = badge
    ? `Notifications, ${unreadCount} unread`
    : 'Notifications'

  return (
    <div className={`notify-bell${open ? ' is-open' : ''}`} ref={rootRef}>
      <button
        type="button"
        className="btn btn-outline-secondary btn-icon"
        aria-expanded={open}
        aria-controls={panelId}
        aria-label={label}
        title={label}
        onClick={() => {
          setOpen((value) => !value)
          if (!open) load()
        }}
      >
        <i className="bi bi-bell" aria-hidden="true" />
        {badge ? <span className="notify-bell__badge">{badge}</span> : null}
      </button>
      {open ? (
        <div className="notify-bell__panel" id={panelId} role="region" aria-label="Notifications">
          <div className="notify-bell__head">
            <span className="notify-bell__title">Notifications</span>
            {unreadCount > 0 ? (
              <button type="button" className="btn btn-link btn-sm" onClick={markAll}>
                Mark all read
              </button>
            ) : null}
          </div>
          {error ? <p className="notify-bell__empty">{error}</p> : null}
          {!error && items.length === 0 ? <p className="notify-bell__empty">No notifications yet.</p> : null}
          <ul className="notify-bell__list">
            {items.map((item) => (
              <li key={item.id} className={item.read ? '' : 'is-unread'}>
                <Link
                  to={notificationHref(item)}
                  className="notify-bell__item"
                  onClick={() => {
                    setOpen(false)
                    if (!item.read) markOne(item.id)
                  }}
                >
                  <span className="notify-bell__text">{notificationText(item)}</span>
                  {item.createdAt ? <span className="notify-bell__time">{when(item.createdAt)}</span> : null}
                </Link>
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </div>
  )
}
