import { apiData } from '../../../shared/api/client'
import type { Membership, User } from '../../../shared/types'

export interface AuthTokens {
  user: User
  token: string
  memberships: Membership[]
  global_role: string | null
}

export interface LoginPayload {
  email: string
  password: string
}

export interface RegisterPayload {
  first_name: string
  last_name: string
  email: string
  password: string
  password_confirmation: string
}

export function login(payload: LoginPayload): Promise<AuthTokens> {
  return apiData<AuthTokens>('/auth/login', { method: 'POST', body: payload })
}

export function register(payload: RegisterPayload): Promise<AuthTokens> {
  return apiData<AuthTokens>('/auth/register', { method: 'POST', body: payload })
}

export function logout(token: string): Promise<void> {
  return apiData<void>('/auth/logout', { method: 'POST', token }).then(() => undefined)
}
