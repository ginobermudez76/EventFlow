import { createFileRoute, Link, useNavigate } from '@tanstack/react-router'
import { useQuery } from '@tanstack/react-query'
import { getOrganizationEvent } from '../../../../features/events/services/events'
import { queryKeys } from '../../../../shared/constants/queryKeys'
import { useAdminOrg } from '../../../../app/layouts/AdminLayout'
import { useEventMutations } from '../../../../features/events/hooks/useEventMutations'
import { EventForm } from '../../../../features/events/components/EventForm'
import { PageHeading } from '../../../../shared/components/ui/heading'
import { ErrorState, LoadingRows } from '../../../../shared/components/ui/states'
import { useAuth } from '../../../../app/providers/auth'
import type { EventFormValues } from '../../../../features/events/schemas/event'

export const Route = createFileRoute('/_admin/organization/events/$eventId_/edit')({
  component: EditEventPage,
})

function EditEventPage() {
  const { eventId } = Route.useParams()
  const { membership } = useAdminOrg()
  const { session } = useAuth()
  const navigate = useNavigate()
  const orgId = membership.organization.id
  const { pending, handleSave, handlePublish } = useEventMutations(orgId)

  const { data: event, isLoading, isError, refetch } = useQuery({
    queryKey: queryKeys.organizations.event(orgId, eventId),
    queryFn: () => getOrganizationEvent(orgId, eventId),
    enabled: !!session,
  })

  if (!['owner', 'admin'].includes(membership.role)) {
    return (
      <ErrorState message="No tienes permiso para editar eventos." />
    )
  }

  if (isLoading) return <LoadingRows />
  if (isError || !event) {
    return <ErrorState message="No pudimos cargar el evento." onRetry={() => refetch()} />
  }

  return (
    <>
      <Link
        to="/organization/events/$eventId"
        params={{ eventId }}
        className="font-semibold text-primary"
      >
        ← {event.title}
      </Link>
      <div className="mt-4">
        <PageHeading
          title="Editar evento"
          sub={event.status === 'published' ? 'Evento publicado' : 'Borrador'}
        />
      </div>
      <EventForm
        event={event}
        pending={pending}
        onPreview={() => navigate({ to: '/events/$slug', params: { slug: event.slug } })}
        onSave={(v: EventFormValues) => handleSave(event, v)}
        onPublish={(v: EventFormValues) => handlePublish(event, v)}
      />
    </>
  )
}
