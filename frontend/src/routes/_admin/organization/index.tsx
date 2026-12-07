import { createFileRoute } from '@tanstack/react-router'
import { useQuery } from '@tanstack/react-query'
import { getOrganizationSummary } from '../../../features/tenancy/services/organizations'
import { queryKeys } from '../../../shared/constants/queryKeys'
import { useAdminOrg } from '../../../app/layouts/AdminLayout'
import { PageHeading } from '../../../shared/components/ui/heading'
import { ButtonLink } from '../../../shared/components/ui/button'
import { Badge } from '../../../shared/components/ui/badge'
import { Icon } from '../../../shared/components/ui/icon'
import { DateBlock } from '../../../shared/utils/format'
import { formatEventDate, formatTimeRange } from '../../../shared/utils/format'
import { LoadingRows, ErrorState } from '../../../shared/components/ui/states'

export const Route = createFileRoute('/_admin/organization/')({
  component: OrganizationSummaryPage,
})

function StatCard({ label, value, icon }: { label: string; value: number; icon: string }) {
  return (
    <div className="surface p-5">
      <span className="icon-box">
        <Icon name={icon} />
      </span>
      <p className="mt-4 font-medium text-muted">{label}</p>
      <p className="mt-1 text-3xl font-bold">{value}</p>
    </div>
  )
}

function OrganizationSummaryPage() {
  const { membership } = useAdminOrg()
  const orgId = membership.organization.id
  const isOperator = membership.role === 'operator'

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: queryKeys.organizations.summary(orgId),
    queryFn: () => getOrganizationSummary(orgId),
  })

  return (
    <>
      <PageHeading
        title="Resumen"
        sub={membership.organization.name}
        action={
          !isOperator ? (
            <ButtonLink to="/organization/events/new">Crear evento</ButtonLink>
          ) : undefined
        }
      />
      {isLoading && <LoadingRows rows={3} />}
      {isError && <ErrorState message="No pudimos cargar el resumen." onRetry={() => refetch()} />}
      {data && (
        <>
          <div className="grid gap-4 sm:grid-cols-3">
            <StatCard label="Eventos publicados" value={data.published_events} icon="calendar" />
            <StatCard label="Próximos eventos" value={data.upcoming_events} icon="clock" />
            <StatCard label="Reservas activas" value={data.active_registrations} icon="users" />
          </div>
          <div className="surface mt-7">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line p-5">
              <h2>Próximos eventos</h2>
              {!isOperator && (
                <ButtonLink to="/organization/events" variant="secondary">
                  Ver reservas
                </ButtonLink>
              )}
            </div>
            {data.upcoming.length === 0 ? (
              <div className="p-5">
                <p className="mb-4 text-muted">Aún no hay eventos próximos.</p>
                {!isOperator && (
                  <ButtonLink to="/organization/events/new" variant="secondary">
                    Crear primer evento
                  </ButtonLink>
                )}
              </div>
            ) : (
              data.upcoming.map((e) => (
                <div key={e.id} className="flex flex-wrap items-center gap-4 p-5">
                  <DateBlock iso={e.start_at} />
                  <div className="flex-1">
                    <h3>{e.title}</h3>
                    <p className="text-muted">
                      {formatTimeRange(e.start_at, e.end_at)} · {formatEventDate(e.start_at)}
                    </p>
                  </div>
                  <Badge tone={e.status === 'published' ? 'green' : 'neutral'}>
                    {e.status === 'published' ? 'Publicado' : e.status}
                  </Badge>
                  <ButtonLink to="/organization/events/$eventId" params={{ eventId: e.id }} variant="secondary">
                    Ver evento
                  </ButtonLink>
                </div>
              ))
            )}
          </div>
          {isOperator && (
            <div className="mt-5">
              <ButtonLink to="/organization/events" variant="secondary">
                Registrar asistencia
              </ButtonLink>
            </div>
          )}
        </>
      )}
    </>
  )
}
