import { lazy, Suspense, useState } from 'react'
import { createFileRoute } from '@tanstack/react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { listMyRegistrations, cancelRegistration } from '../../../features/registrations/services/registrations'
import { queryKeys } from '../../../shared/constants/queryKeys'
import { useAuth } from '../../../app/providers/auth'
import { ApiError } from '../../../shared/api/client'
import { PageHeading } from '../../../shared/components/ui/heading'
import { Button, ButtonLink } from '../../../shared/components/ui/button'
import { Modal } from '../../../shared/components/ui/modal'
import { DateBlock } from '../../../shared/utils/format'
import { RegistrationStatusBadge, ModalityLabel } from '../../../shared/components/ui/status-badge'
import { EmptyState, ErrorState, LoadingRows, Meta } from '../../../shared/components/ui/states'
import { useToast } from '../../../shared/components/ui/toast'
import { formatEventDate } from '../../../shared/utils/format'
import { issueRegistrationQr } from '../../../features/registrations/services/registrations'
import type { Registration, RegistrationStatus } from '../../../shared/types'

export const Route = createFileRoute('/_public/my/reservations')({
  component: MyReservationsPage,
})

const QRCodeSVG = lazy(() => import('qrcode.react').then(({ QRCodeSVG: Component }) => ({ default: Component })))

const TABS: { label: string; value: RegistrationStatus | 'all' }[] = [
  { label: 'Próximas', value: 'confirmed' },
  { label: 'Lista de espera', value: 'waitlisted' },
  { label: 'Canceladas', value: 'cancelled' },
  { label: 'Todas', value: 'all' },
]

function MyReservationsPage() {
  const { session } = useAuth()
  const [tab, setTab] = useState<RegistrationStatus | 'all'>('confirmed')
  const [toCancel, setToCancel] = useState<Registration | null>(null)
  const queryClient = useQueryClient()
  const { notify } = useToast()

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: queryKeys.registrations.mine(tab),
    queryFn: () => listMyRegistrations(tab),
    enabled: !!session,
  })

  const cancel = useMutation({
    mutationFn: (id: string) => cancelRegistration(id, session!.token),
    onSuccess: () => {
      setToCancel(null)
      notify('Reserva cancelada')
      queryClient.invalidateQueries({ queryKey: ['registrations'] })
      queryClient.invalidateQueries({ queryKey: ['events'] })
    },
    onError: (err) => {
      notify(err instanceof ApiError ? err.problem.detail : 'No pudimos cancelar la reserva.')
    },
  })

  if (!session) {
    return (
      <EmptyState
        message="Inicia sesión para consultar tus reservas."
        actionLabel="Iniciar sesión"
        actionTo="/login"
      />
    )
  }

  const reservations = data?.data ?? []

  return (
    <>
      <PageHeading title="Mis reservas" sub="Consulta tus próximos eventos y tu historial" />
      <div className="tabs" role="tablist">
        {TABS.map((t) => (
          <button key={t.value} role="tab" aria-pressed={tab === t.value} onClick={() => setTab(t.value)}>
            {t.label}
          </button>
        ))}
      </div>

      {isLoading && <LoadingRows />}
      {isError && <ErrorState message="No pudimos cargar tus reservas." onRetry={() => refetch()} />}
      {!isLoading && !isError && reservations.length === 0 && (
        <EmptyState message="Todavía no tienes reservas" actionLabel="Explorar eventos" actionTo="/events" />
      )}

      {!isLoading && !isError && reservations.length > 0 && (
        <div className="mt-5 grid gap-4">
          {reservations.map((r) => (
            <ReservationCard key={r.id} registration={r} onCancel={() => setToCancel(r)} />
          ))}
        </div>
      )}

      {toCancel && (
        <Modal title="¿Cancelar esta reserva?" onClose={() => setToCancel(null)}>
          <div className="mt-4 grid gap-2">
            <strong>{toCancel.event.title}</strong>
            <p className="text-muted">{toCancel.event.organization.name} · {formatEventDate(toCancel.event.start_at, toCancel.event.timezone)}</p>
            <p className="text-muted">El cupo quedará disponible para otra persona.</p>
          </div>
          <div className="mt-6 flex flex-wrap justify-end gap-2">
            <Button variant="secondary" onClick={() => setToCancel(null)} disabled={cancel.isPending}>
              Conservar reserva
            </Button>
            <Button
              variant="danger"
              disabled={cancel.isPending}
              onClick={() => cancel.mutate(toCancel.id)}
            >
              {cancel.isPending ? 'Cancelando…' : 'Sí, cancelar reserva'}
            </Button>
          </div>
        </Modal>
      )}
    </>
  )
}

function ReservationCard({ registration: r, onCancel }: { registration: Registration; onCancel: () => void }) {
  const canceled = r.status === 'cancelled'
  const { session } = useAuth()
  const [qrToken, setQrToken] = useState<{ token: string; expires_at: string } | null>(null)
  const [qrError, setQrError] = useState('')
  const qr = useMutation({ mutationFn: () => issueRegistrationQr(r.id, session!.token), onSuccess: setQrToken, onError: (error) => setQrError(error instanceof Error ? error.message : 'No pudimos generar el código.') })
  return (
    <div className={`surface flex flex-wrap items-center gap-5 p-5 ${canceled ? 'opacity-70' : ''}`}>
      <DateBlock iso={r.event.start_at} />
      <div className="min-w-0 flex-1">
        <h2>{r.event.title}</h2>
        <p className="my-2 text-muted">{r.event.organization.name}</p>
        <Meta icon="pin">
          <ModalityLabel modality={r.event.modality} />
          {r.event.location ? ` · ${r.event.location}` : ''}
        </Meta>
        <p className="mt-1 text-sm text-muted">{formatEventDate(r.event.start_at, r.event.timezone)}</p>
      </div>
      <RegistrationStatusBadge status={r.status} />
      <div className="flex flex-wrap gap-2">
        <ButtonLink to="/events/$slug" params={{ slug: r.event.slug }} variant="secondary">
          Ver evento
        </ButtonLink>
        {!canceled && (
          <Button variant="outline-red" onClick={onCancel}>
            Cancelar reserva
          </Button>
        )}
        {r.status === 'confirmed' && <Button variant="secondary" onClick={() => { setQrError(''); qr.mutate() }} disabled={qr.isPending}>{qr.isPending ? 'Generando QR…' : qrToken ? 'Renovar QR' : 'Mostrar QR'}</Button>}
      </div>
      {r.status === 'waitlisted' && <p className="w-full text-sm text-muted">Posición en la lista: {r.waitlist_position ?? 'pendiente'}. Te avisaremos si te promueven.</p>}
      {qrError && <p role="alert" className="w-full text-sm text-red-700">{qrError}</p>}
      {qrToken && <div className="w-full border-t border-line pt-4"><div className="flex flex-wrap items-center gap-4"><Suspense fallback={<div className="skeleton h-[152px] w-[152px]" />}><QRCodeSVG value={qrToken.token} size={152} level="M" aria-label="Código QR de acceso al evento" /></Suspense><div><strong>Tu código de asistencia</strong><p className="mt-1 text-sm text-muted">Válido hasta {new Date(qrToken.expires_at).toLocaleString('es-EC')}</p><p className="mt-2 max-w-xl break-all font-mono text-xs text-muted">El código es de un solo uso. Preséntalo al equipo del evento.</p></div></div></div>}
    </div>
  )
}
