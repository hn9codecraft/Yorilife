import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react'
import { changeAppLanguage, deviceLanguage } from '../i18n/index.js'
import { changePassword as changePasswordRequest, fetchMe, login as loginRequest, logout as logoutRequest } from '../api/auth.js'
import { submitEntry } from '../api/app.js'
import { ApiError } from '../api/client.js'
import { clearToken, loadToken, saveToken } from '../storage/secureStore.js'
import { loadLanguage, saveLanguage } from '../storage/preferences.js'
import { forgetDevicePush, registerDevicePush } from '../push/registerPush.js'

async function replayHeld(token, retry) {
  if (!retry?.body) return null
  if (retry.type === 'submit') return submitEntry(token, retry.body)
  return null
}

const SessionContext = createContext(null)

export function SessionProvider({ children }) {
  const [ready, setReady] = useState(false)
  const [language, setLanguageState] = useState(null)
  const [suggestedLanguage, setSuggestedLanguage] = useState('en')
  const [token, setTokenState] = useState(null)
  const [user, setUser] = useState(null)
  const [mustChangePassword, setMustChangePassword] = useState(false)
  const [pendingRetry, setPendingRetry] = useState(null)
  const [sessionNote, setSessionNote] = useState(null)
  const draftsRef = useRef({})

  useEffect(() => {
    let cancelled = false
    ;(async () => {
      const suggested = deviceLanguage() || 'en'
      const [storedLanguage, storedToken] = await Promise.all([loadLanguage(), loadToken()])
      if (cancelled) return
      setSuggestedLanguage(suggested)
      if (storedLanguage) {
        setLanguageState(storedLanguage)
        await changeAppLanguage(storedLanguage)
      }
      if (storedToken) {
        setTokenState(storedToken)
        try {
          const me = await fetchMe(storedToken)
          if (cancelled) return
          setUser(me)
          setMustChangePassword(Boolean(me?.mustChangePassword))
          registerDevicePush(storedToken)
        } catch (error) {
          if (cancelled) return
          if (error instanceof ApiError && error.status === 401) {
            await clearToken()
            setTokenState(null)
            setUser(null)
          } else if (error instanceof ApiError && error.code === 'password_change_required') {
            setMustChangePassword(true)
          }
        }
      }
      setReady(true)
    })()
    return () => { cancelled = true }
  }, [])

  const setLanguage = useCallback(async (code) => {
    await saveLanguage(code)
    await changeAppLanguage(code)
    setLanguageState(code)
  }, [])

  const signIn = useCallback(async ({ email, password }) => {
    const result = await loginRequest({ email, password })
    await saveToken(result.token)
    const retry = pendingRetry
    if (retry) {
      try {
        await replayHeld(result.token, retry)
        if (retry.key) delete draftsRef.current[retry.key]
        setPendingRetry(null)
        setSessionNote(null)
      } catch (error) {
        if (retry.key && draftsRef.current[retry.key]) {
          draftsRef.current[retry.key] = {
            ...draftsRef.current[retry.key],
            // The Entry card translates this, so no English text is stored here.
            failure: error,
          }
        }
        setPendingRetry(null)
        setSessionNote(null)
      }
    } else {
      setSessionNote(null)
    }
    setTokenState(result.token)
    setUser(result.user)
    setMustChangePassword(Boolean(result.mustChangePassword || result.user?.mustChangePassword))
    if (!result.mustChangePassword && !result.user?.mustChangePassword) {
      registerDevicePush(result.token)
    }
    return result
  }, [pendingRetry])

  const expireAndHold = useCallback(async (hold) => {
    if (hold?.key) {
      draftsRef.current[hold.key] = {
        secQty: hold.secQty ?? '',
        closingStock: hold.closingStock ?? '',
        failure: null,
      }
    }
    setPendingRetry(hold?.retry ?? null)
    setSessionNote(hold?.retry ? 'save' : 'ended')
    await clearToken()
    setTokenState(null)
    setUser(null)
    setMustChangePassword(false)
  }, [])

  const takeDraft = useCallback((key) => {
    const value = draftsRef.current[key]
    if (!value) return null
    delete draftsRef.current[key]
    return value
  }, [])

  const signOut = useCallback(async () => {
    const current = token
    await forgetDevicePush(current)
    try {
      if (current) await logoutRequest(current)
    } catch {
      // Still clear the local token if the server is unreachable.
    }
    await clearToken()
    setTokenState(null)
    setUser(null)
    setMustChangePassword(false)
    setPendingRetry(null)
    setSessionNote(null)
    draftsRef.current = {}
  }, [token])

  const completePasswordChange = useCallback(async ({ currentPassword, newPassword }) => {
    if (!token) throw new ApiError({ code: 'unauthenticated', message: 'Sign in first.', status: 401 })
    const result = await changePasswordRequest(token, { currentPassword, newPassword })
    setMustChangePassword(false)
    try {
      const me = await fetchMe(token)
      setUser(me)
    } catch {
      setUser((prev) => prev ? { ...prev, mustChangePassword: false } : prev)
    }
    const retry = pendingRetry
    if (retry) {
      try {
        await replayHeld(token, retry)
        if (retry.key) delete draftsRef.current[retry.key]
        setPendingRetry(null)
        setSessionNote(null)
      } catch (error) {
        if (retry.key && draftsRef.current[retry.key]) {
          draftsRef.current[retry.key] = {
            ...draftsRef.current[retry.key],
            // The Entry card translates this, so no English text is stored here.
            failure: error,
          }
        }
        setPendingRetry(null)
        setSessionNote(null)
      }
    }
    registerDevicePush(token)
    return result
  }, [token, pendingRetry])

  const refreshUser = useCallback(async () => {
    if (!token) return null
    const me = await fetchMe(token)
    setUser(me)
    setMustChangePassword(Boolean(me?.mustChangePassword))
    return me
  }, [token])

  const value = useMemo(() => ({
    ready,
    language,
    suggestedLanguage,
    token,
    user,
    mustChangePassword,
    pendingRetry,
    sessionNote,
    setLanguage,
    signIn,
    signOut,
    expireAndHold,
    takeDraft,
    completePasswordChange,
    refreshUser,
  }), [ready, language, suggestedLanguage, token, user, mustChangePassword, pendingRetry, sessionNote, setLanguage, signIn, signOut, expireAndHold, takeDraft, completePasswordChange, refreshUser])

  return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>
}

export function useSession() {
  const value = useContext(SessionContext)
  if (!value) throw new Error('useSession must be used inside SessionProvider')
  return value
}
