import type { Event, EventStatus, RegistrationStatus, AttendanceStatus } from '../../types'
import { Badge, type BadgeTone } from './badge'

const EVENT_STATUS: Record<EventStatus, { label: string; tone: BadgeTone }> = {
  draft: { label: 'Borrador', tone: 'amber' },
  published: { label: 'Publicado', tone: 'green' },
  closed: { label: 'Cerrado', tone: 'neutral' },
  cancelled: { label: 'Cancelado', tone: 'red' },
}

const REGISTRATION_STATUS: Record<RegistrationStatus, { label: string; tone: BadgeTone }> = {
  confirmed: { label: 'Confirmada', tone: 'green' },
  waitlisted: { label: 'Lista de espera', tone: 'amber' },
  cancelled: { label: 'Cancelada', tone: 'red' },
}

const ATTENDANCE_LABEL: Record<AttendanceStatus, { label: string; tone: BadgeTone }> = {
  pending: { label: 'Pendiente', tone: 'neutral' },
  present: { label: 'Presente', tone: 'green' },
}

export function EventStatusBadge({ status }: { status: EventStatus }) {
  const s = EVENT_STATUS[status]
  return <Badge tone={s.tone}>{s.label}</Badge>
}

export function RegistrationStatusBadge({ status }: { status: RegistrationStatus }) {
  const s = REGISTRATION_STATUS[status]
  return <Badge tone={s.tone}>{s.label}</Badge>
}

export function AttendanceBadge({ status }: { status: AttendanceStatus }) {
  const s = ATTENDANCE_LABEL[status]
  return <Badge tone={s.tone}>{s.label}</Badge>
}

export function ModalityLabel({ modality }: { modality: Event['modality'] }) {
  const labels = { in_person: 'Presencial', virtual: 'Virtual', hybrid: 'Híbrido' } as const
  return <>{labels[modality]}</>
}
