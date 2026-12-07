import { useState } from 'react'
import { createFileRoute, Link, useNavigate } from '@tanstack/react-router'
import { useQuery } from '@tanstack/react-query'
import { listPublishedEvents } from '../../../features/events/services/events'
import { queryKeys } from '../../../shared/constants/queryKeys'
import { Button } from '../../../shared/components/ui/button'
import { Badge } from '../../../shared/components/ui/badge'
import { Icon } from '../../../shared/components/ui/icon'
import { EventPhoto } from '../../../shared/components/ui/photo'
import { EmptyState, ErrorState, LoadingCards } from '../../../shared/components/ui/states'
import { ModalityLabel } from '../../../shared/components/ui/status-badge'
import { DateBlock, formatEventDate } from '../../../shared/utils/format'
import type { EventListItem } from '../../../shared/types'

interface EventsSearch {
  q?: string
  modality?: string
}

export const Route = createFileRoute('/_public/events/')({
  validateSearch: (search: Record<string, unknown>): EventsSearch => ({
    q: typeof search.q === 'string' ? search.q : undefined,
    modality: typeof search.modality === 'string' ? search.modality : undefined,
  }),
  component: EventsPage,
})

function EventsPage() {
  const search = Route.useSearch()
  const navigate = useNavigate()
  const [q, setQ] = useState(search.q ?? '')
  const [query, setQuery] = useState(search.q ?? '')
  const [modality, setModality] = useState(search.modality ?? '')

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: queryKeys.events.catalog({ q: query, modality }),
    queryFn: () => listPublishedEvents({ q: query, modality }),
  })

  const events = data?.data ?? []

  const applyFilters = (e: React.FormEvent) => {
    e.preventDefault()
    setQuery(q)
    navigate({
      to: '/events',
      search: { q: q || undefined, modality: modality || undefined },
      replace: true,
    })
  }

  return (
    <>
      <section className="hero">
        <div>
          <h1>Encuentra tu próximo evento</h1>
          <p className="mt-3 text-muted">Explora eventos de organizaciones y reserva tu cupo.</p>
        </div>
        <EventPhoto className="hero-photo" />
      </section>

      <form className="surface catalog-controls" onSubmit={applyFilters}>
        <label className="search">
          <Icon name="search" />
          <input
            aria-label="Buscar por nombre o tema"
            placeholder="Buscar por nombre o tema"
            value={q}
            onChange={(e) => setQ(e.target.value)}
          />
        </label>
        <select aria-label="Modalidad" value={modality} onChange={(e) => { setModality(e.target.value); }}>
          <option value="">Todas las modalidades</option>
          <option value="in_person">Presencial</option>
          <option value="virtual">Virtual</option>
          <option value="hybrid">Híbrido</option>
        </select>
        <Button type="submit">Buscar</Button>
      </form>

      <div className="my-6 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2>Eventos disponibles</h2>
          <p className="mt-1 text-muted">
            {isLoading ? 'Cargando…' : `${events.length} ${events.length === 1 ? 'evento encontrado' : 'eventos encontrados'}`}
          </p>
        </div>
        <select aria-label="Orden" defaultValue="upcoming">
          <option value="upcoming">Próximos primero</option>
        </select>
      </div>

      {isLoading && <LoadingCards />}
      {isError && <ErrorState message="No pudimos cargar los eventos." onRetry={() => refetch()} />}
      {!isLoading && !isError && events.length === 0 && (
        <EmptyState
          message={query || modality ? 'No hay coincidencias con los filtros.' : 'Aún no hay eventos publicados.'}
          actionLabel={query || modality ? 'Limpiar filtros' : 'Volver a intentarlo'}
          onAction={() => {
            setQ('')
            setQuery('')
            setModality('')
            navigate({ to: '/events', search: {}, replace: true })
          }}
        />
      )}

      {!isLoading && !isError && events.length > 0 && (
        <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
          {events.map((event) => (
            <EventCard key={event.id} event={event} />
          ))}
        </div>
      )}
    </>
  )
}

export function EventCard({ event }: { event: EventListItem }) {
  const spotsLeft = event.capacity != null ? event.capacity - event.confirmed_count : null
  const open = spotsLeft === null || spotsLeft > 0
  return (
    <article className="surface overflow-hidden">
      <Link to="/events/$slug" params={{ slug: event.slug }} aria-label={`Ver ${event.title}`} className="relative block">
        <EventPhoto className="aspect-[2/1]" />
        <span className="absolute left-4 top-4">
          <Badge tone={open ? 'green' : 'neutral'}>{open ? 'Inscripciones abiertas' : 'Sin cupos'}</Badge>
        </span>
      </Link>
      <div className="p-5">
        <div className="flex items-start gap-3">
          <DateBlock iso={event.start_at} />
          <div>
            <p className="text-sm font-semibold text-primary">{event.organization.name}</p>
            <h2 className="mt-1">{event.title}</h2>
          </div>
        </div>
        <div className="mt-4">
          <p className="flex items-center gap-2 text-muted">
            <Icon name="pin" size={16} />
            {event.location ?? <ModalityLabel modality={event.modality} />} · <ModalityLabel modality={event.modality} />
          </p>
        </div>
        <p className="mt-3 text-muted line-clamp-2">{event.description}</p>
        <p className="mt-2 text-sm text-muted">{formatEventDate(event.start_at, event.timezone)}</p>
        <Link to="/events/$slug" params={{ slug: event.slug }} className="mt-4 inline-flex min-h-11 items-center gap-2 font-semibold text-primary">
          Ver evento <Icon name="arrow" />
        </Link>
      </div>
    </article>
  )
}
