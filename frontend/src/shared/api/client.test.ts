import { afterEach, describe, expect, it, vi } from 'vitest'

describe('apiRequest', () => {
  afterEach(() => {
    vi.unstubAllEnvs()
    vi.unstubAllGlobals()
    vi.resetModules()
  })

  it('uses real fetch when VITE_API_URL is set and parses RFC 9457 errors', async () => {
    vi.stubEnv('VITE_API_URL', 'http://localhost:8000/api/v1/')

    const fetchMock = vi.fn().mockResolvedValue(
      new Response(
        JSON.stringify({
          type: 'https://api.eventflow.example/problems/registration-capacity-reached',
          title: 'Registration capacity reached',
          status: 409,
          detail: 'No hay cupos disponibles para este evento.',
        }),
        { status: 409, headers: { 'Content-Type': 'application/problem+json' } },
      ),
    )
    vi.stubGlobal('fetch', fetchMock)

    const { apiRequest, ApiError } = await import('./client')

    await expect(
      apiRequest('/events/evt-1/registrations', { method: 'POST', token: 'jwt-token' }),
    ).rejects.toBeInstanceOf(ApiError)

    expect(fetchMock).toHaveBeenCalledTimes(1)
    expect(fetchMock.mock.calls[0][0]).toBe('http://localhost:8000/api/v1/events/evt-1/registrations')
    expect((fetchMock.mock.calls[0][1] as RequestInit).headers).toMatchObject({
      Accept: 'application/json',
      Authorization: 'Bearer jwt-token',
    })
  })
})
