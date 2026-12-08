import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { apiData, apiRequest } from '../../shared/api/client'
import type { Membership, User } from '../../shared/types'

const STORAGE_KEY = 'eventflow-auth'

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

function readStored(): Session | null {
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    return raw ? (JSON.parse(raw) as Session) : null
  } catch {
    return null
  }
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [session, setSession] = useState<Session | null>(null)
  const [loading, setLoading] = useState(true)
  const queryClient = useQueryClient()

  useEffect(() => {
    const stored = readStored()
    if (!stored) {
      setLoading(false)
      return
    }
    apiData<{ user: User; memberships: Membership[]; global_role: string | null }>('/me', {
      token: stored.token,
    })
      .then((me) => {
        setSession({ user: me.user, token: stored.token, memberships: me.memberships, global_role: me.global_role })
      })
      .catch(() => {
        localStorage.removeItem(STORAGE_KEY)
        setSession(null)
      })
      .finally(() => setLoading(false))
  }, [])

  const signIn = useCallback(
    (next: Session) => {
      queryClient.clear()
      localStorage.setItem(STORAGE_KEY, JSON.stringify(next))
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
    localStorage.removeItem(STORAGE_KEY)
    setSession(null)
    queryClient.clear()
  }, [session?.token, queryClient])

  const refreshSession = useCallback(async () => {
    if (!session) return
    const me = await apiData<{ user: User; memberships: Membership[]; global_role: string | null }>('/me', {
      token: session.token,
    })
    const updated = { ...session, user: me.user, memberships: me.memberships, global_role: me.global_role }
    setSession(updated)
    localStorage.setItem(STORAGE_KEY, JSON.stringify(updated))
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
