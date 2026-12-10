import { useState } from 'react'
import { createFileRoute, Link, useNavigate, useSearch } from '@tanstack/react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { getOrganizationEvent } from '../../../../features/events/services/events'
import { listEventReservations } from '../../../../features/attendance/services/attendance'
import { queryKeys } from '../../../../shared/constants/queryKeys'
import { useAdminOrg } from '../../../../app/layouts/AdminLayout'
import { useAuth } from '../../../../app/providers/auth'
import { apiData } from '../../../../shared/api/client'
import { PageHeading } from '../../../../shared/components/ui/heading'
import { Button, ButtonLink } from '../../../../shared/components/ui/button'
import { Icon } from '../../../../shared/components/ui/icon'
import { EventStatusBadge, RegistrationStatusBadge, AttendanceBadge } from '../../../../shared/components/ui/status-badge'
import { EmptyState, ErrorState, LoadingRows } from '../../../../shared/components/ui/states'
import { formatEventDate } from '../../../../shared/utils/format'
import { useToast } from '../../../../shared/components/ui/toast'
import type { Registration } from '../../../../shared/types'

export const Route = createFileRoute('/_admin/organization/events/$eventId_/reservations')({
  component: EventReservationsPage,
})

interface ReservationsSearch {
  status?: string
  q?: string
  sort?: string
}

const STATUS_TABS = ['Todas', 'Confirmadas', 'Lista de espera', 'Canceladas'] as const

const statusToApiLabel = (label: string) =>
  label === 'Confirmadas' ? 'confirmed' : label === 'Lista de espera' ? 'waitlisted' : label === 'Canceladas' ? 'cancelled' : 'all'

function EventReservationsPage() {
  const { eventId } = Route.useParams()
  const search = useSearch({ strict: false }) as ReservationsSearch
  const navigate = useNavigate({ from: Route.fullPath })
  const { membership } = useAdminOrg()
  const { session } = useAuth()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const orgId = membership.organization.id
  const isOperator = membership.role === 'operator'

  const statusParam = search.status ?? 'all'
  const qParam = search.q ?? ''
  const sortParam = search.sort ?? 'recent'
  const hasFilters = !!qParam || statusParam !== 'all'

  const [q, setQ] = useState(qParam)
  const [statusLabel, setStatusLabel] = useState<string>(
    STATUS_TABS.find((t) => statusToApiLabel(t) === statusParam) ?? 'Todas',
  )

  const { data: event } = useQuery({
    queryKey: queryKeys.organizations.event(orgId, eventId),
    queryFn: () => getOrganizationEvent(orgId, eventId),
  })

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: queryKeys.organizations.reservations(orgId, eventId, { status: statusParam, q: qParam, sort: sortParam }),
    queryFn: () => listEventReservations(orgId, eventId, { status: statusParam, q: qParam, sort: sortParam }),
  })
  const promote = useMutation({
    mutationFn: (registrationId: string) => apiData(`/organizations/${orgId}/events/${eventId}/waitlist/${registrationId}/promote`, { method: 'POST', token: session!.token }),
    onSuccess: () => { notify('Participante promovido a reserva confirmada'); queryClient.invalidateQueries({ queryKey: ['organizations', orgId] }) },
    onError: (error) => notify(error instanceof Error ? error.message : 'No se pudo promover a la persona.'),
  })

  const registrations = data?.data ?? []
  const confirmed = registrations.filter((r) => r.status === 'confirmed').length
  const waitlisted = registrations.filter((r) => r.status === 'waitlisted').length
  const cancelled = registrations.filter((r) => r.status === 'cancelled').length

  return (
    <>
      <nav aria-label="Migas de pan" className="mb-2 text-sm">
        <Link to="/organization/events" className="font-semibold text-primary">Eventos</Link>
        <span className="text-muted"> / </span>
        <Link to="/organization/events/$eventId" params={{ eventId }} className="font-semibold text-primary">
          {event?.title ?? 'Evento'}
        </Link>
        <span className="text-muted"> / Reservas</span>
      </nav>
      <PageHeading
        title="Reservas"
        sub={event?.title ?? ''}
        action={
          <ButtonLink to="/organization/events/$eventId" params={{ eventId }} variant="secondary">
            Volver al evento
          </ButtonLink>
        }
      />
      <div className="mb-5 flex flex-wrap items-center gap-3">
        {event && <EventStatusBadge status={event.status} />}
        {event && (
          <span className="flex items-center gap-2 text-muted">
            <Icon name="calendar" size={16} />
            {formatEventDate(event.start_at, event.timezone)} · {event.timezone}
          </span>
        )}
      </div>

      <div className="mb-6">
        <div className="grid gap-4 sm:grid-cols-4">
          <div className="surface p-5">
            <p className="font-medium text-muted">Confirmadas</p>
            <p className="mt-1 text-3xl font-bold">{confirmed}</p>
          </div>
          <div className="surface p-5">
            <p className="font-medium text-muted">Lista de espera</p>
            <p className="mt-1 text-3xl font-bold">{waitlisted}</p>
          </div>
          <div className="surface p-5">
            <p className="font-medium text-muted">Canceladas</p>
            <p className="mt-1 text-3xl font-bold">{cancelled}</p>
          </div>
          <div className="surface p-5">
            <p className="font-medium text-muted">Capacidad</p>
            <p className="mt-1 text-3xl font-bold">{event?.capacity ?? '∞'}</p>
          </div>
        </div>
      </div>

      <div className="surface">
        <form
          className="controls"
          onSubmit={(e) => {
            e.preventDefault()
            navigate({
              search: { status: statusToApiLabel(statusLabel), q: q || undefined, sort: sortParam },
              replace: true,
            })
          }}
        >
          <label className="search">
            <Icon name="search" />
            <input
              aria-label="Buscar por nombre o correo"
              placeholder="Buscar por nombre o correo"
              value={q}
              onChange={(e) => setQ(e.target.value)}
            />
          </label>
          <select
            aria-label="Filtrar por estado"
            value={statusLabel}
            onChange={(e) => {
              setStatusLabel(e.target.value)
              navigate({
                search: { status: statusToApiLabel(e.target.value), q: q || undefined, sort: sortParam },
                replace: true,
              })
            }}
          >
            {STATUS_TABS.map((t) => (
              <option key={t}>{t}</option>
            ))}
          </select>
          <select
            aria-label="Orden"
            value={sortParam}
            onChange={(e) =>
              navigate({
                search: { status: statusParam, q: q || undefined, sort: e.target.value },
                replace: true,
              })
            }
          >
            <option value="recent">Más recientes</option>
            <option value="name">Nombre</option>
          </select>
          <Button type="submit" variant="secondary">
            Buscar
          </Button>
        </form>

        {isLoading && <LoadingRows />}
        {isError && <ErrorState message="No pudimos cargar las reservas." onRetry={() => refetch()} />}
        {!isLoading && !isError && registrations.length === 0 && (
          <div className="p-5">
            <EmptyState
              message={hasFilters ? 'No hay coincidencias con los filtros.' : 'Este evento aún no tiene reservas.'}
              actionLabel={hasFilters ? 'Limpiar filtros' : undefined}
              onAction={() => navigate({ search: {}, replace: true })}
            />
          </div>
        )}

        {!isLoading && !isError && registrations.length > 0 && (
          <div className="people">
            <div className="table-head">
              {['Participante', 'Correo', 'Fecha de reserva', 'Estado', 'Asistencia / acción'].map((l) => (
                <span key={l}>{l}</span>
              ))}
            </div>
            {registrations.map((r) => (
              <ReservationRow key={r.id} registration={r} isOperator={isOperator} eventId={eventId} promoting={promote.isPending} onPromote={() => promote.mutate(r.id)} />
            ))}
          </div>
        )}
      </div>
    </>
  )
}

function ReservationRow({
  registration: r,
  isOperator,
  eventId,
  onPromote,
  promoting,
}: {
  registration: Registration
  isOperator: boolean
  eventId: string
  onPromote: () => void
  promoting: boolean
}) {
  return (
    <div className="table-row">
      <div className="flex items-center gap-3">
        <span className="avatar">{r.participant.name.split(' ').map((p) => p[0]).slice(0, 2).join('')}</span>
        <strong>{r.participant.name}</strong>
      </div>
      <span className="text-muted">{r.participant.email}</span>
      <span>{formatEventDate(r.registered_at)}</span>
      <RegistrationStatusBadge status={r.status} />
      <div className="flex items-center gap-2">
        <AttendanceBadge status={r.attendance} />
        {r.status === 'waitlisted' && <Button variant="secondary" onClick={onPromote} disabled={promoting || r.waitlist_position !== 1}>{r.waitlist_position === 1 ? 'Promover' : `Posición ${r.waitlist_position ?? '—'}`}</Button>}
        {isOperator && r.status === 'confirmed' && r.attendance !== 'present' && (
          <ButtonLink
            to="/organization/events/$eventId/attendance"
            params={{ eventId }}
            variant="secondary"
          >
            Registrar asistencia
          </ButtonLink>
        )}
      </div>
    </div>
  )
}
