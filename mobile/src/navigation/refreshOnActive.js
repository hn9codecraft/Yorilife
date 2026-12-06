import { useEffect } from 'react'
import { AppState } from 'react-native'

/** Refetch when the phone comes back to an already-open screen. */
export function useRefreshOnActive(reload) {
  useEffect(() => {
    if (typeof reload !== 'function' || typeof AppState?.addEventListener !== 'function') return undefined
    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'active') reload(true)
    })
    return () => sub.remove()
  }, [reload])
}
