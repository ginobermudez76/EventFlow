import { useState } from 'react'
import { createFileRoute, Link, useNavigate, useSearch } from '@tanstack/react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  listOrganizationEvents,
  publishEvent,
  closeEvent,
  cancelEvent,
} from '../../../../features/events/services/events'
import { queryKeys } from '../../../../shared/constants/queryKeys'
import { useAdminOrg } from '../../../../app/layouts/AdminLayout'
import { useAuth } from '../../../../app/providers/auth'
import { ApiError } from '../../../../shared/api/client'
import { PageHeading } from '../../../../shared/components/ui/heading'
import { Button, ButtonLink } from '../../../../shared/components/ui/button'
import { Icon } from '../../../../shared/components/ui/icon'
import { Modal } from '../../../../shared/components/ui/modal'
import { EventStatusBadge } from '../../../../shared/components/ui/status-badge'
import { EmptyState, ErrorState, LoadingRows } from '../../../../shared/components/ui/states'
import { useToast } from '../../../../shared/components/ui/toast'
import { formatEventDate } from '../../../../shared/utils/format'
import type { EventListItem } from '../../../../shared/types'

export const Route = createFileRoute('/_admin/organization/events/')({
  component: OrganizationEventsPage,
})

interface EventsSearch {
  status?: string
  q?: string
}

const STATUS_FILTERS = ['Todos', 'Borrador', 'Publicado', 'Cerrado', 'Cancelado'] as const
const STATUS_TO_API: Record<string, string> = {
  Todos: 'all',
  Borrador: 'draft',
  Publicado: 'published',
  Cerrado: 'closed',
  Cancelado: 'cancelled',
}

function statusLabelToApi(label: string) {
  return STATUS_TO_API[label] ?? 'all'
}

function OrganizationEventsPage() {
  const { membership } = useAdminOrg()
  const { session } = useAuth()
  const orgId = membership.organization.id
  const canManage = membership.role !== 'operator'
  const search = useSearch({ strict: false }) as EventsSearch
  const navigate = useNavigate({ from: Route.fullPath })
  const queryClient = useQueryClient()
  const { notify } = useToast()

  const statusParam = search.status ?? 'all'
  const qParam = search.q ?? ''
  const hasFilters = !!qParam || statusParam !== 'all'

  const [q, setQ] = useState(qParam)
  const [filterLabel, setFilterLabel] = useState(
    Object.keys(STATUS_TO_API).find((k) => STATUS_TO_API[k] === statusParam) ?? 'Todos',
  )
  const [menuFor, setMenuFor] = useState<string | null>(null)
  const [confirm, setConfirm] = useState<{ action: 'publish' | 'close' | 'cancel'; event: EventListItem } | null>(null)

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: queryKeys.organizations.events(orgId, { status: statusParam, q: qParam }),
    queryFn: () => listOrganizationEvents(orgId, { status: statusParam, q: qParam }),
  })

  const transition = useMutation({
    mutationFn: ({ action, eventId }: { action: 'publish' | 'close' | 'cancel'; eventId: string }) => {
      const fn = action === 'publish' ? publishEvent : action === 'close' ? closeEvent : cancelEvent
      return fn(orgId, eventId, session!.token)
    },
    onSuccess: (_d, vars) => {
      notify(
        vars.action === 'publish' ? 'Evento publicado' : vars.action === 'close' ? 'Inscripciones cerradas' : 'Evento cancelado',
      )
      setConfirm(null)
      queryClient.invalidateQueries({ queryKey: ['organizations', orgId] })
    },
    onError: (err) => {
      notify(err instanceof ApiError ? err.problem.detail : 'No pudimos completar la acción.')
    },
  })

  const events = data?.data ?? []
  const filterOptions = STATUS_FILTERS.filter((s) => s !== 'Todos' || true)

  const applySearch = (e?: React.FormEvent) => {
    e?.preventDefault()
    navigate({
      search: { status: statusLabelToApi(filterLabel), q: q || undefined },
      replace: true,
    })
  }

  const clearFilters = () => {
    setQ('')
    setFilterLabel('Todos')
    navigate({ search: {}, replace: true })
  }

  return (
    <>
      <PageHeading
        title="Eventos"
        sub={membership.organization.name}
        action={canManage ? <ButtonLink to="/organization/events/new">＋ Crear evento</ButtonLink> : undefined}
      />
      <div className="surface">
        <form className="controls" onSubmit={applySearch}>
          <label className="search">
            <Icon name="search" />
            <input
              aria-label="Buscar por título"
              placeholder="Buscar por título"
              value={q}
              onChange={(e) => setQ(e.target.value)}
            />
          </label>
          <select
            aria-label="Filtrar por estado"
            value={filterLabel}
            onChange={(e) => {
              setFilterLabel(e.target.value)
              navigate({ search: { status: statusLabelToApi(e.target.value), q: q || undefined }, replace: true })
            }}
          >
            {filterOptions.map((s) => (
              <option key={s}>{s}</option>
            ))}
          </select>
        </form>

        {isLoading && <LoadingRows />}
        {isError && <ErrorState message="No pudimos cargar los eventos." onRetry={() => refetch()} />}
        {!isLoading && !isError && events.length === 0 && (
          <div className="p-5">
            <EmptyState
              message={hasFilters ? 'Ningún resultado con los filtros.' : 'Aún no hay eventos.'}
              actionLabel={hasFilters ? 'Limpiar filtros' : canManage ? 'Crear evento' : undefined}
              actionTo={canManage && !hasFilters ? '/organization/events/new' : undefined}
              onAction={clearFilters}
            />
          </div>
        )}

        {!isLoading && !isError && events.length > 0 && (
          <div className="event-table">
            <div className="table-head">
              <span>Evento</span>
              <span>Fecha</span>
              <span>Reservas / capacidad</span>
              <span>Estado</span>
              <span>Acciones</span>
            </div>
            {events.map((e) => (
              <EventRow
                key={e.id}
                event={e}
                canManage={canManage}
                menuOpen={menuFor === e.id}
                onMenu={() => setMenuFor(menuFor === e.id ? null : e.id)}
                onAction={(action) => {
                  setMenuFor(null)
                  setConfirm({ action, event: e })
                }}
              />
            ))}
          </div>
        )}
      </div>

      {confirm && (
        <ConfirmModal
          action={confirm.action}
          event={confirm.event}
          pending={transition.isPending}
          onClose={() => setConfirm(null)}
          onConfirm={() => transition.mutate({ action: confirm.action, eventId: confirm.event.id })}
        />
      )}
    </>
  )
}

function EventRow({
  event: e,
  canManage,
  menuOpen,
  onMenu,
  onAction,
}: {
  event: EventListItem
  canManage: boolean
  menuOpen: boolean
  onMenu: () => void
  onAction: (action: 'publish' | 'close' | 'cancel') => void
}) {
  const capacity = e.capacity ?? '∞'
  const editable = e.status === 'draft' || e.status === 'published'
  const publishable = e.status === 'draft' && canManage
  const closable = e.status === 'published' && canManage
  const cancellable = e.status !== 'cancelled' && canManage

  return (
    <div className="table-row relative">
      <div>
        <strong>{e.title}</strong>
        <p className="text-sm text-muted">{e.organization.name}</p>
      </div>
      <span>{formatEventDate(e.start_at, e.timezone)}</span>
      <span>
        {e.confirmed_count} / {capacity}
      </span>
      <EventStatusBadge status={e.status} />
      <div>
        <button
          className="btn secondary"
          aria-label={`Acciones de ${e.title}`}
          aria-expanded={menuOpen}
          aria-haspopup="menu"
          onClick={onMenu}
          onKeyDown={(ev) => ev.key === 'Escape' && onMenu()}
        >
          …
        </button>
        {menuOpen && (
          <div className="popover" role="menu">
            <Link className="btn" to="/organization/events/$eventId" params={{ eventId: e.id }} role="menuitem">
              Ver detalle
            </Link>
            {canManage && editable && (
              <Link className="btn" to="/organization/events/$eventId/edit" params={{ eventId: e.id }} role="menuitem">
                Editar
              </Link>
            )}
            <Link className="btn" to="/organization/events/$eventId/reservations" params={{ eventId: e.id }} role="menuitem">
              Ver reservas
            </Link>
            {publishable && (
              <button className="btn" role="menuitem" onClick={() => onAction('publish')}>
                Publicar
              </button>
            )}
            {closable && (
              <button className="btn" role="menuitem" onClick={() => onAction('close')}>
                Cerrar inscripciones
              </button>
            )}
            {cancellable && (
              <button className="btn outline-red" role="menuitem" onClick={() => onAction('cancel')}>
                Cancelar evento
              </button>
            )}
          </div>
        )}
      </div>
    </div>
  )
}

function ConfirmModal({
  action,
  event,
  pending,
  onClose,
  onConfirm,
}: {
  action: 'publish' | 'close' | 'cancel'
  event: EventListItem
  pending: boolean
  onClose: () => void
  onConfirm: () => void
}) {
  const copy = {
    publish: {
      title: '¿Publicar este evento?',
      body: `${event.title} · ${formatEventDate(event.start_at, event.timezone)}. El evento será visible para los participantes.`,
      confirm: 'Publicar evento',
      danger: false,
    },
    close: {
      title: '¿Cerrar inscripciones?',
      body: `No se aceptarán nuevas reservas para ${event.title}. Las reservas existentes se conservan.`,
      confirm: 'Cerrar inscripciones',
      danger: false,
    },
    cancel: {
      title: '¿Cancelar este evento?',
      body: `${event.title} será cancelado. Las reservas existentes se conservan y los participantes verán el evento como cancelado. Esta acción no se puede deshacer.`,
      confirm: 'Sí, cancelar evento',
      danger: true,
    },
  }[action]

  return (
    <Modal title={copy.title} onClose={onClose}>
      <p className="mt-4 text-muted">{copy.body}</p>
      <div className="mt-6 flex flex-wrap justify-end gap-2">
        <Button variant="secondary" onClick={onClose} disabled={pending}>
          Volver
        </Button>
        <Button variant={copy.danger ? 'danger' : 'primary'} onClick={onConfirm} disabled={pending}>
          {pending ? 'Procesando…' : copy.confirm}
        </Button>
      </div>
    </Modal>
  )
}
