import { apiRequest } from '../../../shared/api/client'
import { newIdempotencyKey } from '../../../shared/api/client'
import type { AttendanceEntry, Paginated, Registration } from '../../../shared/types'

export type AttendanceFilter = 'all' | 'pending' | 'present'

export function listEventAttendance(
  orgId: string,
  eventId: string,
  filter: AttendanceFilter,
): Promise<Paginated<AttendanceEntry>> {
  return apiRequest<Paginated<AttendanceEntry>>(
    `/organizations/${orgId}/events/${eventId}/attendance?filter=${filter}`,
  )
}

export function listEventReservations(
  orgId: string,
  eventId: string,
  params: { status?: string; q?: string; sort?: string },
): Promise<Paginated<Registration>> {
  const search = new URLSearchParams()
  if (params.status && params.status !== 'all') search.set('status', params.status)
  if (params.q) search.set('q', params.q)
  if (params.sort) search.set('sort', params.sort)
  const qs = search.toString()
  return apiRequest<Paginated<Registration>>(
    `/organizations/${orgId}/events/${eventId}/reservations${qs ? `?${qs}` : ''}`,
  )
}

export function markAttendance(
  orgId: string,
  eventId: string,
  input: { registrationId?: string; qrToken?: string },
  token: string,
): Promise<{ registration: Registration; attendance: string }> {
  return apiRequest<{ data: { registration: Registration; attendance: string } }>(
    `/organizations/${orgId}/events/${eventId}/attendance`,
    {
      method: 'POST',
      body: { registration_id: input.registrationId, qr_token: input.qrToken },
      token,
      headers: { 'Idempotency-Key': newIdempotencyKey() },
    },
  ).then((r) => r.data)
}
