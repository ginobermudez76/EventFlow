import { useEffect, useRef, useState } from 'react'
import { createFileRoute, Link, useNavigate, useSearch } from '@tanstack/react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { getOrganizationEvent } from '../../../../features/events/services/events'
import {
  listEventAttendance,
  markAttendance,
  type AttendanceFilter,
} from '../../../../features/attendance/services/attendance'
import { queryKeys } from '../../../../shared/constants/queryKeys'
import { useAdminOrg } from '../../../../app/layouts/AdminLayout'
import { useAuth } from '../../../../app/providers/auth'
import { ApiError } from '../../../../shared/api/client'
import { PageHeading } from '../../../../shared/components/ui/heading'
import { Button, ButtonLink } from '../../../../shared/components/ui/button'
import { Modal } from '../../../../shared/components/ui/modal'
import { Icon } from '../../../../shared/components/ui/icon'
import { AttendanceBadge, RegistrationStatusBadge } from '../../../../shared/components/ui/status-badge'
import { EmptyState, ErrorState, LoadingRows, Meta } from '../../../../shared/components/ui/states'
import { useToast } from '../../../../shared/components/ui/toast'
import { formatEventDate, formatTimeRange } from '../../../../shared/utils/format'
import type { AttendanceEntry } from '../../../../shared/types'

export const Route = createFileRoute('/_admin/organization/events/$eventId_/attendance')({
  component: AttendancePage,
})

interface AttendanceSearch {
  filter?: AttendanceFilter
  q?: string
}

const FILTERS: { label: string; value: AttendanceFilter }[] = [
  { label: 'Todos', value: 'all' },
  { label: 'Pendientes', value: 'pending' },
  { label: 'Presentes', value: 'present' },
]

function AttendancePage() {
  const { eventId } = Route.useParams()
  const search = useSearch({ strict: false }) as AttendanceSearch
  const navigate = useNavigate({ from: Route.fullPath })
  const { membership } = useAdminOrg()
  const { session } = useAuth()
  const orgId = membership.organization.id
  const queryClient = useQueryClient()
  const { notify } = useToast()

  const filterParam = search.filter ?? 'all'
  const [q, setQ] = useState(search.q ?? '')
  const [toMark, setToMark] = useState<AttendanceEntry | null>(null)

  const { data: event } = useQuery({
    queryKey: queryKeys.organizations.event(orgId, eventId),
    queryFn: () => getOrganizationEvent(orgId, eventId),
  })

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: queryKeys.organizations.attendance(orgId, eventId, filterParam),
    queryFn: () => listEventAttendance(orgId, eventId, filterParam),
  })

  const mark = useMutation({
    mutationFn: (input: { registrationId?: string; qrToken?: string }) => markAttendance(orgId, eventId, input, session!.token),
    onSuccess: () => {
      setToMark(null)
      notify('Asistencia registrada')
      queryClient.invalidateQueries({ queryKey: ['organizations', orgId, 'events', eventId] })
    },
    onError: (err) => {
      if (err instanceof ApiError && err.status === 409) {
        notify('La asistencia ya estaba registrada')
        queryClient.invalidateQueries({ queryKey: ['organizations', orgId, 'events', eventId] })
        setToMark(null)
      } else {
        notify(err instanceof ApiError ? err.problem.detail : 'No pudimos registrar la asistencia.')
      }
    },
  })

  const entries = (data?.data ?? []).filter((e) => {
    if (!q) return true
    const term = q.toLocaleLowerCase('es').normalize('NFD').replace(/\p{Diacritic}/gu, '')
    return `${e.registration.participant.name} ${e.registration.participant.email}`
      .toLocaleLowerCase('es')
      .normalize('NFD')
      .replace(/\p{Diacritic}/gu, '')
      .includes(term)
  })

  const present = (data?.data ?? []).filter((e) => e.attendance === 'present').length
  const confirmed = event?.confirmed_count ?? 0

  return (
    <>
      <nav aria-label="Migas de pan" className="mb-2 text-sm">
        <Link to="/organization/events" className="font-semibold text-primary">Eventos</Link>
        <span className="text-muted"> / </span>
        <Link to="/organization/events/$eventId" params={{ eventId }} className="font-semibold text-primary">
          {event?.title ?? 'Evento'}
        </Link>
        <span className="text-muted"> / Asistencia</span>
      </nav>
      <PageHeading
        title="Asistencia"
        sub={event ? `${event.title} · ${formatEventDate(event.start_at, event.timezone)}` : ''}
        action={
          <ButtonLink to="/organization/events/$eventId/reservations" params={{ eventId }} variant="secondary">
            Ver reservas
          </ButtonLink>
        }
      />
      {event && (
        <div className="mb-5 flex flex-wrap items-center gap-3 text-muted">
          <Meta icon="calendar">
            {formatEventDate(event.start_at, event.timezone)} · {formatTimeRange(event.start_at, event.end_at, event.timezone)}
          </Meta>
        </div>
      )}

      <div className="surface mb-6 flex items-center gap-4 p-5">
        <span className="icon-box">
          <Icon name="check" />
        </span>
        <div>
          <p className="text-muted">Asistieron / Reservas confirmadas</p>
          <p className="text-3xl font-bold">
            {present} / {confirmed}
          </p>
        </div>
      </div>

      <QrAttendanceScanner onScan={(qrToken) => mark.mutate({ qrToken })} pending={mark.isPending} />

      <div className="surface">
        <form
          className="controls"
          onSubmit={(e) => {
            e.preventDefault()
            navigate({ search: { filter: filterParam, q: q || undefined }, replace: true })
          }}
        >
          <label className="search">
            <Icon name="search" />
            <input
              aria-label="Buscar participante"
              placeholder="Buscar por nombre o correo"
              value={q}
              onChange={(e) => setQ(e.target.value)}
            />
          </label>
          <select
            aria-label="Filtrar asistencia"
            value={filterParam}
            onChange={(e) =>
              navigate({
                search: { filter: e.target.value as AttendanceFilter, q: q || undefined },
                replace: true,
              })
            }
          >
            {FILTERS.map((f) => (
              <option key={f.value} value={f.value}>
                {f.label}
              </option>
            ))}
          </select>
          <Button type="submit" variant="secondary">
            Buscar
          </Button>
        </form>

        {isLoading && <LoadingRows />}
        {isError && <ErrorState message="No pudimos cargar la asistencia." onRetry={() => refetch()} />}
        {!isLoading && !isError && entries.length === 0 && (
          <div className="p-5">
            <EmptyState message="No hay participantes para mostrar con estos filtros." />
          </div>
        )}

        {!isLoading && !isError && entries.length > 0 && (
          <div className="people att-table">
            <div className="table-head">
              {['Participante', 'Estado de reserva', 'Asistencia', ''].map((l) => (
                <span key={l}>{l}</span>
              ))}
            </div>
            {entries.map((entry) => (
              <AttendanceRow
                key={entry.registration.id}
                entry={entry}
                onMark={() => setToMark(entry)}
                pending={mark.isPending}
              />
            ))}
          </div>
        )}
      </div>

      {toMark && (
        <Modal title="Confirmar asistencia" onClose={() => setToMark(null)}>
          <div className="mt-4 grid gap-2">
            <strong>{toMark.registration.participant.name}</strong>
            <p className="text-muted">{event?.title}</p>
          </div>
          <div className="mt-6 flex flex-wrap justify-end gap-2">
            <Button variant="secondary" onClick={() => setToMark(null)} disabled={mark.isPending}>
              Volver
            </Button>
            <Button onClick={() => mark.mutate({ registrationId: toMark.registration.id })} disabled={mark.isPending}>
              {mark.isPending ? 'Registrando…' : 'Confirmar asistencia'}
            </Button>
          </div>
        </Modal>
      )}
    </>
  )
}

interface NativeBarcodeDetector {
  detect(source: HTMLVideoElement): Promise<Array<{ rawValue: string }>>
}

interface NativeBarcodeDetectorConstructor {
  new (options?: { formats: string[] }): NativeBarcodeDetector
}

function QrAttendanceScanner({ onScan, pending }: { onScan: (token: string) => void; pending: boolean }) {
  const [open, setOpen] = useState(false)
  const [error, setError] = useState('')
  const [manualToken, setManualToken] = useState('')
  const videoRef = useRef<HTMLVideoElement>(null)
  const onScanRef = useRef(onScan)

  useEffect(() => { onScanRef.current = onScan }, [onScan])

  useEffect(() => {
    if (!open) return
    const Detector = (window as Window & { BarcodeDetector?: NativeBarcodeDetectorConstructor }).BarcodeDetector
    if (!Detector || !navigator.mediaDevices?.getUserMedia) {
      setError('Este navegador no permite escanear con cámara. Puedes pegar el contenido del QR a continuación.')
      return
    }
    let alive = true
    let stream: MediaStream | null = null
    let frame = 0
    const detector = new Detector({ formats: ['qr_code'] })
    const scan = async () => {
      const video = videoRef.current
      if (!alive || !video || video.readyState < HTMLMediaElement.HAVE_CURRENT_DATA) { frame = requestAnimationFrame(scan); return }
      try {
        const codes = await detector.detect(video)
        if (codes[0]?.rawValue) { onScanRef.current(codes[0].rawValue); setOpen(false); return }
      } catch { /* Frames without a readable QR are expected while scanning. */ }
      frame = requestAnimationFrame(scan)
    }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
      .then((media) => { stream = media; if (videoRef.current) { videoRef.current.srcObject = media; void videoRef.current.play() }; void scan() })
      .catch(() => setError('No se pudo abrir la cámara. Revisa los permisos o usa el campo manual.'))
    return () => { alive = false; cancelAnimationFrame(frame); stream?.getTracks().forEach((track) => track.stop()) }
  }, [open])

  return <section className="surface mb-6 p-5"><div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="font-semibold">Registrar con código QR</h2><p className="text-sm text-muted">El código se valida contra este evento y solo puede usarse una vez.</p></div><Button variant="secondary" onClick={() => { setError(''); setOpen(!open) }}>{open ? 'Cerrar cámara' : 'Abrir cámara'}</Button></div>{open && <video ref={videoRef} className="mt-4 max-h-72 w-full rounded-xl bg-black object-contain" muted playsInline />}{error && <p className="mt-3 text-sm text-amber-800">{error}</p>}<form className="mt-4 flex flex-wrap gap-2" onSubmit={(e) => { e.preventDefault(); const value = manualToken.trim(); if (value) { onScan(value); setManualToken('') } }}><input className="min-w-0 flex-1" aria-label="Contenido del código QR" placeholder="Pega el contenido del QR" value={manualToken} onChange={(e) => setManualToken(e.target.value)} /><Button type="submit" disabled={pending || !manualToken.trim()}>{pending ? 'Validando…' : 'Validar QR'}</Button></form></section>
}

function AttendanceRow({
  entry,
  onMark,
  pending,
}: {
  entry: AttendanceEntry
  onMark: () => void
  pending: boolean
}) {
  const r = entry.registration
  const canMark = r.status === 'confirmed' && r.attendance !== 'present'
  return (
    <div className="table-row items-center">
      <div className="flex items-center gap-3">
        <span className="avatar">{r.participant.name.split(' ').map((p) => p[0]).slice(0, 2).join('')}</span>
        <div>
          <strong>{r.participant.name}</strong>
          <p className="text-sm text-muted">{r.participant.email}</p>
        </div>
      </div>
      <RegistrationStatusBadge status={r.status} />
      <AttendanceBadge status={r.attendance} />
      <div>
        {canMark && (
          <Button variant="secondary" onClick={onMark} disabled={pending}>
            Registrar asistencia
          </Button>
        )}
      </div>
    </div>
  )
}
