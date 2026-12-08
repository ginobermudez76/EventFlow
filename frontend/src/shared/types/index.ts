export type Role = 'superadmin' | 'owner' | 'admin' | 'operator' | 'participant'

export interface User {
  id: string
  first_name: string
  last_name: string
  email: string
  name: string
}

export interface Organization {
  id: string
  name: string
  slug: string
}

export interface Membership {
  organization: Organization
  role: Exclude<Role, 'superadmin'>
}

export type EventStatus = 'draft' | 'published' | 'closed' | 'cancelled'
export type EventModality = 'in_person' | 'virtual' | 'hybrid'
export type EventVisibility = 'public' | 'private' | 'unlisted'

export interface Event {
  id: string
  organization: Organization
  title: string
  slug: string
  description: string
  cover_image_url: string | null
  status: EventStatus
  modality: EventModality
  visibility: EventVisibility
  location: string | null
  timezone: string
  start_at: string
  end_at: string
  registration_opens_at: string | null
  registration_closes_at: string | null
  capacity: number | null
  waitlist_enabled: boolean
  confirmed_count: number
  published_at: string | null
  cancelled_at: string | null
}

export type RegistrationStatus = 'confirmed' | 'waitlisted' | 'cancelled'
export type AttendanceStatus = 'pending' | 'present'

export interface Registration {
  id: string
  event: Event
  participant: User
  status: RegistrationStatus
  attendance: AttendanceStatus
  registered_at: string
  cancelled_at: string | null
  waitlist_position: number | null
}

export interface RegistrationQr { token: string; expires_at: string }
export interface EventNotification {
  id: string
  data: { kind: string; title: string; message: string; url: string; event_id?: string; registration_id?: string }
  read_at: string | null
  created_at: string
}

export interface OrganizationSummary {
  organization: Organization
  published_events: number
  upcoming_events: number
  active_registrations: number
  upcoming: Pick<Event, 'id' | 'title' | 'slug' | 'status' | 'start_at' | 'end_at' | 'modality' | 'location'>[]
}

export interface EventListItem extends Event {
  reservations_count: number
}

export interface AttendanceEntry {
  registration: Registration
  attendance: AttendanceStatus
}

export interface ApiProblem {
  type: string
  title: string
  status: number
  detail: string
  instance?: string
  errors?: Record<string, string[]>
}

export interface Paginated<T> {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}
