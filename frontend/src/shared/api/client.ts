import type { ApiProblem } from '../types'
import { mockFetch } from './mock/server'

const RAW_API_URL = import.meta.env.VITE_API_URL?.trim()
const USE_MOCK = !RAW_API_URL
const BASE_URL = (RAW_API_URL || '/api/v1').replace(/\/+$/, '')

export class ApiError extends Error {
  status: number
  problem: ApiProblem

  constructor(problem: ApiProblem) {
    super(problem.detail || problem.title)
    this.name = 'ApiError'
    this.status = problem.status
    this.problem = problem
  }

  get fieldErrors(): Record<string, string[]> {
    return this.problem.errors ?? {}
  }
}

export interface RequestOptions {
  method?: string
  body?: unknown
  headers?: Record<string, string>
  token?: string | null
}

function storedToken(): string | null {
  try {
    const raw = localStorage.getItem('eventflow-auth')
    return raw ? (JSON.parse(raw) as { token?: string }).token ?? null : null
  } catch {
    return null
  }
}

export async function apiRequest<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body, headers = {} } = options
  const token = options.token === undefined ? storedToken() : options.token

  const response = USE_MOCK
    ? await mockFetch(`${BASE_URL}${path}`, {
        method,
        headers: {
          Accept: 'application/json',
          ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
          ...(token ? { Authorization: `Bearer ${token}` } : {}),
          ...headers,
        },
        body: body !== undefined ? JSON.stringify(body) : undefined,
      })
    : await fetch(`${BASE_URL}${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...headers,
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })

  if (response.status === 204) return undefined as T

  const payload = await response.json().catch(() => null)

  if (!response.ok) {
    const problem =
      payload && typeof payload === 'object' && 'status' in payload
        ? (payload as ApiProblem)
        : {
            type: 'about:blank',
            title: response.statusText || 'Error',
            status: response.status,
            detail: 'Ocurrió un error inesperado.',
          }
    throw new ApiError(problem)
  }

  return payload as T
}

export async function apiData<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const payload = await apiRequest<{ data: T }>(path, options)
  return payload.data
}

export function newIdempotencyKey(): string {
  return crypto.randomUUID()
}
