import { apiData, apiRequest } from '../../../shared/api/client'
import type { Paginated, Registration, RegistrationQr, RegistrationStatus } from '../../../shared/types'

export function listMyRegistrations(status?: RegistrationStatus | 'all'): Promise<Paginated<Registration>> {
  const qs = status && status !== 'all' ? `?status=${status}` : ''
  return apiRequest<Paginated<Registration>>(`/me/registrations${qs}`)
}

export function cancelRegistration(registrationId: string, token: string): Promise<Registration> {
  return apiData<Registration>(`/registrations/${registrationId}/cancel`, {
    method: 'POST',
    token,
    headers: { 'Idempotency-Key': crypto.randomUUID() },
  })
}

export function issueRegistrationQr(registrationId: string, token: string): Promise<RegistrationQr> {
  return apiData<RegistrationQr>(`/registrations/${registrationId}/qr`, { method: 'POST', token })
}
