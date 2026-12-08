import { apiData, apiRequest, newIdempotencyKey } from '../../../shared/api/client'
import type { Event, EventListItem, Paginated, Registration } from '../../../shared/types'

export interface EventCatalogParams {
  q?: string
  modality?: string
  sort?: string
}

export interface EventFormPayload {
  title: string
  description: string
  modality: string
  visibility: string
  location: string | null
  start_at: string
  end_at: string
  registration_opens_at: string | null
  registration_closes_at: string | null
  capacity: number | null
  waitlist_enabled: boolean
}

export function listPublishedEvents(params: EventCatalogParams): Promise<Paginated<EventListItem>> {
  const search = new URLSearchParams({ status: 'published' })
  if (params.q) search.set('q', params.q)
  if (params.modality) search.set('modality', params.modality)
  return apiRequest<Paginated<EventListItem>>(`/events?${search.toString()}`)
}

export function getEventBySlug(slug: string): Promise<EventListItem> {
  return apiData<EventListItem>(`/events/${slug}`)
}

export function listOrganizationEvents(
  orgId: string,
  params: { status?: string; q?: string },
): Promise<Paginated<EventListItem>> {
  const search = new URLSearchParams()
  if (params.status && params.status !== 'all') search.set('status', params.status)
  if (params.q) search.set('q', params.q)
  const qs = search.toString()
  return apiRequest<Paginated<EventListItem>>(`/organizations/${orgId}/events${qs ? `?${qs}` : ''}`)
}

export function getOrganizationEvent(orgId: string, eventId: string): Promise<EventListItem> {
  return apiData<EventListItem>(`/organizations/${orgId}/events/${eventId}`)
}

export function createOrganizationEvent(orgId: string, payload: EventFormPayload, token: string): Promise<Event> {
  return apiData<Event>(`/organizations/${orgId}/events`, {
    method: 'POST',
    body: payload,
    token,
  })
}

export function updateOrganizationEvent(
  orgId: string,
  eventId: string,
  payload: Partial<EventFormPayload>,
  token: string,
): Promise<Event> {
  return apiData<Event>(`/organizations/${orgId}/events/${eventId}`, {
    method: 'PATCH',
    body: payload,
    token,
  })
}

function transition(orgId: string, eventId: string, action: 'publish' | 'close' | 'cancel', token: string) {
  return apiData<Event>(`/organizations/${orgId}/events/${eventId}/${action}`, {
    method: 'POST',
    token,
  })
}

export const publishEvent = (orgId: string, eventId: string, token: string) =>
  transition(orgId, eventId, 'publish', token)
export const closeEvent = (orgId: string, eventId: string, token: string) =>
  transition(orgId, eventId, 'close', token)
export const cancelEvent = (orgId: string, eventId: string, token: string) =>
  transition(orgId, eventId, 'cancel', token)

export function createRegistration(eventId: string, token: string): Promise<Registration> {
  return apiData<Registration>(`/events/${eventId}/registrations`, {
    method: 'POST',
    token,
    headers: { 'Idempotency-Key': newIdempotencyKey() },
  })
}
