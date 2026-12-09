import { useState } from 'react'
import { createFileRoute, Link, useRouter } from '@tanstack/react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { getEventBySlug, createRegistration } from '../../../features/events/services/events'
import { listMyRegistrations } from '../../../features/registrations/services/registrations'
import { queryKeys } from '../../../shared/constants/queryKeys'
import { useAuth } from '../../../app/providers/auth'
import { ApiError } from '../../../shared/api/client'
import { Button, ButtonLink } from '../../../shared/components/ui/button'
import { Badge } from '../../../shared/components/ui/badge'
import { Modal } from '../../../shared/components/ui/modal'
import { EventPhoto } from '../../../shared/components/ui/photo'
import { ErrorState, LoadingCards, Meta } from '../../../shared/components/ui/states'
import { ModalityLabel } from '../../../shared/components/ui/status-badge'
import { formatEventDate, formatTimeRange } from '../../../shared/utils/format'

export const Route = createFileRoute('/_public/events/$slug')({
  component: EventDetailPage,
})

type ModalKind = 'reserve' | 'success' | ''

function EventDetailPage() {
  const { slug } = Route.useParams()
  const { session } = useAuth()
  const router = useRouter()
  const queryClient = useQueryClient()
  const [modal, setModal] = useState<ModalKind>('')
  const [modalError, setModalError] = useState('')
  const [successRegistration, setSuccessRegistration] = useState<Awaited<ReturnType<typeof createRegistration>> | null>(null)

  const { data: event, isLoading, isError, refetch } = useQuery({
    queryKey: queryKeys.events.detail(slug),
    queryFn: () => getEventBySlug(slug),
    retry: false,
  })

  const { data: mine, isLoading: mineLoading } = useQuery({
    queryKey: queryKeys.registrations.mine('all'),
    queryFn: () => listMyRegistrations('all'),
    enabled: !!session,
    staleTime: 30_000,
  })

  const reserve = useMutation({
    mutationFn: () => createRegistration(event!.id, session!.token),
    onSuccess: (registration) => {
      setModalError('')
      setSuccessRegistration(registration)
      setModal('success')
      queryClient.invalidateQueries({ queryKey: queryKeys.events.detail(slug) })
      queryClient.invalidateQueries({ queryKey: ['registrations'] })
    },
    onError: (err) => {
      setModalError(err instanceof ApiError ? err.problem.detail : 'No pudimos completar la reserva. Intenta nuevamente.')
    },
  })

  if (isLoading) {
    return (
      <div className="wrap public-main">
        <LoadingCards count={1} />
      </div>
    )
  }
  if (isError || !event) {
    return (
      <div className="wrap public-main">
        <ErrorState message="No encontramos este evento." onRetry={() => refetch()} />
        <ButtonLink to="/events" variant="secondary">Volver a eventos</ButtonLink>
      </div>
    )
  }

  const spotsLeft = event.capacity != null ? event.capacity - event.confirmed_count : null
  const soldOut = spotsLeft !== null && spotsLeft <= 0
  const closed = event.status === 'cancelled' || event.status === 'closed'
  const windowClosed =
    (event.registration_closes_at && new Date(event.registration_closes_at) < new Date()) ||
    (event.registration_opens_at && new Date(event.registration_opens_at) > new Date())
  const canReserve = event.status === 'published' && !soldOut && !windowClosed
  const canJoinWaitlist = event.status === 'published' && soldOut && event.waitlist_enabled && !windowClosed
  const canRequestSpot = canReserve || canJoinWaitlist
  const myRegistration = mine?.data.find(
    (r) => r.event.id === event.id && (r.status === 'confirmed' || r.status === 'waitlisted'),
  )

  const onReserveClick = () => {
    if (!session) {
      router.history.push(`/login?next=${encodeURIComponent(`/events/${event.slug}`)}`)
      return
    }
    setModalError('')
    setModal('reserve')
  }

  return (
    <>
      <Link to="/events" className="mb-5 inline-flex font-semibold text-primary">
        ← Volver a eventos
      </Link>
      <div className="detail">
        <article>
          <EventPhoto className="aspect-video rounded-xl" />
          <div className="mt-6 flex flex-wrap items-center gap-3">
            <span className="font-semibold text-primary">{event.organization.name}</span>
            <Badge tone="neutral">
              <ModalityLabel modality={event.modality} />
            </Badge>
            {event.status === 'cancelled' && <Badge tone="red">Cancelado</Badge>}
            {event.status === 'closed' && <Badge tone="neutral">Cerrado</Badge>}
          </div>
          <h1 className="mt-3">{event.title}</h1>
          <div className="mt-5 grid gap-3">
            <Meta icon="calendar">
              {formatEventDate(event.start_at, event.timezone)}
            </Meta>
            <Meta icon="clock">
              {formatTimeRange(event.start_at, event.end_at, event.timezone)} · {event.timezone}
            </Meta>
            {event.location && (
              <Meta icon="pin">{event.location}</Meta>
            )}
            {event.modality === 'virtual' && <Meta icon="pin">Modalidad virtual</Meta>}
          </div>
          <div className="mt-6 border-t border-line pt-5">
            <h2>Acerca del evento</h2>
            <p className="mt-3 whitespace-pre-line text-muted">{event.description}</p>
          </div>
          {event.registration_closes_at && (
            <p className="mt-4 text-sm text-muted">
              Cierre de inscripciones: {formatEventDate(event.registration_closes_at, event.timezone)}
            </p>
          )}
        </article>
        <aside className="surface booking p-5 sm:p-6">
          {event.status === 'published' && !closed && (
            <Badge tone={canReserve ? 'green' : canJoinWaitlist ? 'amber' : 'neutral'}>
              {canReserve ? 'Inscripciones abiertas' : canJoinWaitlist ? 'Lista de espera abierta' : soldOut ? 'Sin cupos' : 'Inscripciones cerradas'}
            </Badge>
          )}
          {closed && <Badge tone="red">{event.status === 'cancelled' ? 'Evento cancelado' : 'Inscripciones cerradas'}</Badge>}
          <h2 className="mt-4">Reserva tu cupo</h2>
          {soldOut ? (
              <p className="my-3 text-muted">{canJoinWaitlist ? 'No quedan cupos. Puedes unirte a la lista y el equipo podrá promoverte manualmente si se libera uno.' : 'Ya no quedan cupos.'}</p>
          ) : (
            <p className="my-3 text-muted">
              <strong className="text-ink">{spotsLeft ?? 'Cupos ilimitados'}</strong>{' '}
              {spotsLeft === 1 ? 'cupo disponible' : 'cupos disponibles'}
            </p>
          )}
          {event.status === 'cancelled' && (
            <p className="my-3 text-[#b42318]">Este evento fue cancelado. Las reservas existentes se conservan en tu historial.</p>
          )}
          {session && !mineLoading && myRegistration && (
            <div className="mt-4 grid gap-3">
              <Badge tone={myRegistration.status === 'confirmed' ? 'green' : 'amber'}>
                {myRegistration.status === 'confirmed' ? 'Ya tienes una reserva' : 'Estás en la lista de espera'}
              </Badge>
              {myRegistration.status === 'waitlisted' && myRegistration.waitlist_position != null && (
                <p className="text-muted">Tu posición es {myRegistration.waitlist_position}.</p>
              )}
              <ButtonLink to="/my/reservations" variant="secondary">
                Ver mis reservas
              </ButtonLink>
            </div>
          )}
          {canRequestSpot && !(session && !mineLoading && myRegistration) && (
            <Button onClick={onReserveClick} disabled={reserve.isPending}>
              {reserve.isPending ? 'Procesando…' : canJoinWaitlist ? 'Unirme a la lista de espera' : 'Reservar mi cupo'}
            </Button>
          )}
        </aside>
      </div>

      {modal === 'reserve' && (
        <Modal title="Confirma tu reserva" onClose={() => setModal('')}>
          <div className="mt-4 grid gap-2">
            <strong>{event.title}</strong>
            <p className="text-muted">
              {event.organization.name} · {formatEventDate(event.start_at, event.timezone)}. La reserva está sujeta a
              disponibilidad.
            </p>
          </div>
          {modalError && (
            <p role="alert" className="mt-3 text-[#b42318]">
              {modalError}
            </p>
          )}
          <div className="mt-6 flex flex-wrap justify-end gap-2">
            <Button variant="secondary" onClick={() => setModal('')}>
              Volver
            </Button>
            <Button onClick={() => reserve.mutate()} disabled={reserve.isPending}>
              {reserve.isPending ? 'Reservando…' : 'Confirmar reserva'}
            </Button>
          </div>
        </Modal>
      )}

      {modal === 'success' && (
        <Modal title={successRegistration?.status === 'waitlisted' ? 'Te uniste a la lista de espera' : 'Reserva confirmada'} onClose={() => setModal('')}>
          <div className="mt-4 grid gap-2">
            <p className="flex items-center gap-2 font-semibold text-[#106147]">
              {successRegistration?.status === 'waitlisted' ? <Badge tone="amber">Lista de espera</Badge> : <Badge tone="green">Confirmada</Badge>}
            </p>
            <strong>{event.title}</strong>
            <p className="text-muted">{formatEventDate(event.start_at, event.timezone)}</p>
            {successRegistration?.status === 'waitlisted' && <p className="text-muted">Tu posición actual es {successRegistration.waitlist_position ?? 'pendiente'}. Te notificaremos si se libera un cupo.</p>}
          </div>
          <div className="mt-6 flex flex-wrap justify-end gap-2">
            <Button variant="secondary" onClick={() => setModal('')}>
              Volver al evento
            </Button>
            <ButtonLink to="/my/reservations">Ver mis reservas</ButtonLink>
          </div>
        </Modal>
      )}
    </>
  )
}
