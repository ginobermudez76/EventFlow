import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { apiData, apiRequest, getApiAccessToken, refreshAccessToken, setApiAccessToken } from '../../shared/api/client'
import type { Membership, User } from '../../shared/types'

export interface Session {
  user: User
  token: string
  memberships: Membership[]
  global_role: string | null
}

interface AuthContextValue {
  session: Session | null
  loading: boolean
  signIn: (session: Session) => void
  signOut: () => Promise<void>
  refreshSession: () => Promise<void>
}

const AuthContext = createContext<AuthContextValue | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [session, setSession] = useState<Session | null>(null)
  const [loading, setLoading] = useState(true)
  const queryClient = useQueryClient()

  useEffect(() => {
    let mounted = true
    const restoreSession = async () => {
      const token = await refreshAccessToken()
      if (!token) return null
      const me = await apiData<{ user: User; memberships: Membership[]; global_role: string | null }>('/me', { token })
      return { ...me, token }
    }

    restoreSession()
      .then((restored) => {
        if (mounted && restored) setSession(restored)
      })
      .catch(() => {
        setApiAccessToken(null)
        if (mounted) setSession(null)
      })
      .finally(() => setLoading(false))

    const onUnauthenticated = () => {
      setApiAccessToken(null)
      setSession(null)
    }
    window.addEventListener('eventflow:unauthenticated', onUnauthenticated)

    return () => {
      mounted = false
      window.removeEventListener('eventflow:unauthenticated', onUnauthenticated)
    }
  }, [])

  const signIn = useCallback(
    (next: Session) => {
      queryClient.clear()
      setApiAccessToken(next.token)
      setSession(next)
    },
    [queryClient],
  )

  const signOut = useCallback(async () => {
    try {
      await apiRequest('/auth/logout', { method: 'POST', token: session?.token })
    } catch {
      // La sesión local se limpia aunque el backend falle.
    }
    setApiAccessToken(null)
    setSession(null)
    queryClient.clear()
  }, [session?.token, queryClient])

  const refreshSession = useCallback(async () => {
    if (!session) return
    const me = await apiData<{ user: User; memberships: Membership[]; global_role: string | null }>('/me', {
      token: session.token,
    })
    const updated = { ...session, ...me, token: getApiAccessToken() ?? session.token }
    setSession(updated)
  }, [session])

  const value = useMemo(
    () => ({ session, loading, signIn, signOut, refreshSession }),
    [session, loading, signIn, signOut, refreshSession],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth debe usarse dentro de AuthProvider')
  return ctx
}
