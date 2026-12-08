import type { ApiProblem } from '../types'

const RAW_API_URL = import.meta.env.VITE_API_URL?.trim()
const BASE_URL = RAW_API_URL ? RAW_API_URL.replace(/\/+$/, '') : ''

let activeAccessToken: string | null = null
let refreshPromise: Promise<string | null> | null = null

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

export function setApiAccessToken(token: string | null): void {
  activeAccessToken = token
}

export function getApiAccessToken(): string | null {
  return activeAccessToken
}

export async function refreshAccessToken(): Promise<string | null> {
  if (!refreshPromise) {
    refreshPromise = renewAccessToken().finally(() => {
      refreshPromise = null
    })
  }

  return refreshPromise
}

async function renewAccessToken(): Promise<string | null> {
  const response = await fetch(`${baseUrl()}/auth/refresh`, {
    method: 'POST',
    headers: { Accept: 'application/json' },
    credentials: 'include',
  })

  if (!response.ok) {
    activeAccessToken = null
    return null
  }

  const payload = (await response.json()) as { data?: { token?: string } }
  const token = payload.data?.token
  if (!token) {
    activeAccessToken = null
    return null
  }

  activeAccessToken = token
  return token
}

export async function apiRequest<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body, headers = {} } = options
  const token = options.token === undefined ? activeAccessToken : options.token
  const response = await fetchRequest(path, method, body, headers, token)

  if (response.status === 401 && !path.startsWith('/auth/')) {
    const refreshedToken = await refreshAccessToken().catch(() => null)
    if (refreshedToken) {
      const retry = await fetchRequest(path, method, body, headers, refreshedToken)
      return parseResponse<T>(retry)
    }

    if (typeof window !== 'undefined') {
      window.dispatchEvent(new Event('eventflow:unauthenticated'))
    }
  }

  return parseResponse<T>(response)
}

async function fetchRequest(
  path: string,
  method: string,
  body: unknown,
  headers: Record<string, string>,
  token: string | null,
): Promise<Response> {
  return fetch(`${baseUrl()}${path}`, {
    method,
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...headers,
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })
}

async function parseResponse<T>(response: Response): Promise<T> {
  if (response.status === 204) {
    return undefined as T
  }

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

function baseUrl(): string {
  if (!BASE_URL) {
    throw new Error('Configura VITE_API_URL para conectar con la API de EventFlow.')
  }

  return BASE_URL
}

export async function apiData<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const payload = await apiRequest<{ data: T }>(path, options)
  return payload.data
}

export function newIdempotencyKey(): string {
  return crypto.randomUUID()
}
