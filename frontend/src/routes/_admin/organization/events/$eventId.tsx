import { createFileRoute, Link } from '@tanstack/react-router'
import { useQuery } from '@tanstack/react-query'
import { getOrganizationEvent } from '../../../../features/events/services/events'
import { listEventReservations } from '../../../../features/attendance/services/attendance'
import { queryKeys } from '../../../../shared/constants/queryKeys'
import { useAdminOrg } from '../../../../app/layouts/AdminLayout'
import { PageHeading } from '../../../../shared/components/ui/heading'
import { ButtonLink } from '../../../../shared/components/ui/button'
import { Badge } from '../../../../shared/components/ui/badge'
import { EventStatusBadge, ModalityLabel } from '../../../../shared/components/ui/status-badge'
import { ErrorState, LoadingRows, Meta } from '../../../../shared/components/ui/states'
import { formatEventDate, formatTimeRange } from '../../../../shared/utils/format'
import { RegistrationStatusBadge } from '../../../../shared/components/ui/status-badge'

export const Route = createFileRoute('/_admin/organization/events/$eventId')({
  component: AdminEventDetailPage,
})

function AdminEventDetailPage() {
  const { eventId } = Route.useParams()
  const { membership } = useAdminOrg()
  const orgId = membership.organization.id
  const canManage = membership.role !== 'operator'

  const { data: event, isLoading, isError, refetch } = useQuery({
    queryKey: queryKeys.organizations.event(orgId, eventId),
    queryFn: () => getOrganizationEvent(orgId, eventId),
  })

  const { data: reservations } = useQuery({
    queryKey: queryKeys.organizations.reservations(orgId, eventId, { status: 'confirmed', q: '', sort: 'recent' }),
    queryFn: () => listEventReservations(orgId, eventId, { status: 'confirmed', sort: 'recent' }),
    enabled: !!event,
  })

  if (isLoading) return <LoadingRows />
  if (isError || !event) return <ErrorState message="No pudimos cargar el evento." onRetry={() => refetch()} />

  const capacity = event.capacity ?? null
  const pct = capacity ? Math.min(100, Math.round((event.confirmed_count / capacity) * 100)) : 0
  const recent = (reservations?.data ?? []).slice(0, 5)

  return (
    <>
      <nav aria-label="Migas de pan" className="mb-2 text-sm">
        <Link to="/organization/events" className="font-semibold text-primary">
          Eventos
        </Link>
        <span className="text-muted"> / {event.title}</span>
      </nav>
      <PageHeading
        title={event.title}
        sub={event.organization.name}
        action={
          <div className="flex flex-wrap gap-2">
            {event.status === 'published' && (
              <ButtonLink to="/events/$slug" params={{ slug: event.slug }} variant="secondary">
                Ver página pública
              </ButtonLink>
            )}
            <ButtonLink
              to="/organization/events/$eventId/reservations"
              params={{ eventId }}
              variant="secondary"
            >
              Ver reservas
            </ButtonLink>
            {canManage && (event.status === 'draft' || event.status === 'published') && (
              <ButtonLink to="/organization/events/$eventId/edit" params={{ eventId }}>
                Editar
              </ButtonLink>
            )}
          </div>
        }
      />
      <div className="mb-5 flex flex-wrap items-center gap-3">
        <EventStatusBadge status={event.status} />
        <Badge tone="neutral">
          <ModalityLabel modality={event.modality} />
        </Badge>
      </div>

      {event.status === 'cancelled' && (
        <p role="alert" className="mb-5 rounded-lg border border-[#f3c1bc] bg-[#fef0ef] p-4 text-[#b42318]">
          Este evento fue cancelado{event.cancelled_at ? ` el ${formatEventDate(event.cancelled_at, event.timezone)}` : ''}.
          Las reservas existentes se conservan.
        </p>
      )}

      <div className="surface mb-6 grid gap-4 p-5 sm:grid-cols-3">
        <div>
          <p className="text-muted text-sm">Fecha</p>
          <p className="font-semibold">{formatEventDate(event.start_at, event.timezone)}</p>
        </div>
        <div>
          <p className="text-muted text-sm">Horario</p>
          <p className="font-semibold">{formatTimeRange(event.start_at, event.end_at, event.timezone)}</p>
        </div>
        <div>
          <p className="text-muted text-sm">Ventana de reservas</p>
          <p className="font-semibold">
            {event.registration_opens_at ? formatEventDate(event.registration_opens_at, event.timezone) : '—'}
            {' → '}
            {event.registration_closes_at ? formatEventDate(event.registration_closes_at, event.timezone) : '—'}
          </p>
        </div>
        <div>
          <p className="text-muted text-sm">Capacidad</p>
          <p className="font-semibold">{capacity ?? 'Ilimitada'}</p>
        </div>
        {event.location && (
          <div className="sm:col-span-2">
            <Meta icon="pin">{event.location}</Meta>
          </div>
        )}
      </div>

      <section className="surface mb-6 p-5">
        <h2>Ocupación</h2>
        <p className="mt-2 text-muted">
          <strong className="text-ink">{event.confirmed_count}</strong> de {capacity ?? '∞'} reservas confirmadas
        </p>
        {capacity != null && (
          <div className="mt-3 h-2 w-full overflow-hidden rounded-full bg-[#edf1f3]">
            <div className="h-full rounded-full bg-primary" style={{ width: `${pct}%` }} />
          </div>
        )}
      </section>

      <section className="surface p-5">
        <div className="mb-3 flex items-center justify-between">
          <h2>Reservas recientes</h2>
          <ButtonLink
            to="/organization/events/$eventId/reservations"
            params={{ eventId }}
            variant="secondary"
          >
            Ver todas
          </ButtonLink>
        </div>
        {recent.length === 0 ? (
          <p className="text-muted">Todavía no hay reservas confirmadas.</p>
        ) : (
          <ul className="grid gap-3">
            {recent.map((r) => (
              <li key={r.id} className="flex flex-wrap items-center gap-3 border-b border-line pb-3 last:border-0">
                <span className="avatar">{r.participant.name.split(' ').map((p) => p[0]).slice(0, 2).join('')}</span>
                <div className="min-w-0 flex-1">
                  <p className="font-semibold">{r.participant.name}</p>
                  <p className="text-sm text-muted">{formatEventDate(r.registered_at, event.timezone)}</p>
                </div>
                <RegistrationStatusBadge status={r.status} />
              </li>
            ))}
          </ul>
        )}
      </section>
    </>
  )
}
