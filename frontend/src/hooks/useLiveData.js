import { useCallback, useEffect, useRef, useState } from 'react'
import { api } from '../api/client.js'

/**
 * Loads a GET endpoint and keeps it current with the live database:
 *   - on mount and whenever `path` changes (e.g. a filter changed)
 *   - when the browser tab becomes visible again or the window regains focus
 *     (at most once every `focusGapMs`)
 *   - when `refresh()` is called (the Refresh button)
 * The previous figures stay on screen while a refresh runs (`refreshing`),
 * so the page does not flash. Older requests are aborted, so a slow answer
 * can never overwrite a newer one. Nothing is cached between page visits.
 *
 *   const { data, status, error, refreshing, lastUpdated, refresh } = useLiveData('/api/dashboard?…')
 */
export default function useLiveData(path, { focusGapMs = 5000 } = {}) {
  const [state, setState] = useState({ data: null, status: 'loading', error: null, refreshing: false, lastUpdated: null })
  const controllerRef = useRef(null)
  const lastLoadRef = useRef(0)

  const load = useCallback((mode) => {
    controllerRef.current?.abort()
    const controller = new AbortController()
    controllerRef.current = controller
    lastLoadRef.current = Date.now()
    setState((previous) => (mode === 'initial' || !previous.data
      ? { ...previous, status: 'loading', error: null, refreshing: false }
      : { ...previous, refreshing: true, error: null }))
    api(path, { signal: controller.signal })
      .then((data) => {
        if (controller.signal.aborted) return
        setState({ data, status: 'ready', error: null, refreshing: false, lastUpdated: new Date() })
      })
      .catch((error) => {
        if (error.name === 'AbortError' || controller.signal.aborted) return
        setState((previous) => (previous.data
          ? { ...previous, refreshing: false, error }
          : { data: null, status: 'error', error, refreshing: false, lastUpdated: previous.lastUpdated }))
      })
  }, [path])

  useEffect(() => {
    load('initial')
    return () => controllerRef.current?.abort()
  }, [load])

  useEffect(() => {
    const onReturn = () => {
      if (document.visibilityState !== 'visible') return
      if (Date.now() - lastLoadRef.current < focusGapMs) return
      load('refresh')
    }
    window.addEventListener('focus', onReturn)
    document.addEventListener('visibilitychange', onReturn)
    return () => {
      window.removeEventListener('focus', onReturn)
      document.removeEventListener('visibilitychange', onReturn)
    }
  }, [load, focusGapMs])

  const refresh = useCallback(() => load('refresh'), [load])

  return { ...state, refresh }
}
