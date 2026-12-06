import { useEffect } from 'react'

/**
 * Refetch when the browser tab is visible again. The page stays on screen;
 * the caller decides whether the reload is quiet.
 */
export function useRefreshOnFocus(reload) {
  useEffect(() => {
    if (typeof window === 'undefined' || typeof reload !== 'function') return undefined
    const onReturn = () => {
      if (document.visibilityState === 'hidden') return
      reload()
    }
    window.addEventListener('focus', onReturn)
    document.addEventListener('visibilitychange', onReturn)
    return () => {
      window.removeEventListener('focus', onReturn)
      document.removeEventListener('visibilitychange', onReturn)
    }
  }, [reload])
}
