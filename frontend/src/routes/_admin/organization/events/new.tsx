import { createFileRoute, Link } from '@tanstack/react-router'
import { useAdminOrg } from '../../../../app/layouts/AdminLayout'
import { useEventMutations } from '../../../../features/events/hooks/useEventMutations'
import { EventForm } from '../../../../features/events/components/EventForm'
import { PageHeading } from '../../../../shared/components/ui/heading'
import { ErrorState } from '../../../../shared/components/ui/states'
import type { EventFormValues } from '../../../../features/events/schemas/event'

export const Route = createFileRoute('/_admin/organization/events/new')({
  component: NewEventPage,
})

function NewEventPage() {
  const { membership } = useAdminOrg()
  const orgId = membership.organization.id
  const { pending, handleSave, handlePublish } = useEventMutations(orgId)

  if (!['owner', 'admin'].includes(membership.role)) {
    return <ErrorState message="No tienes permiso para crear eventos." />
  }

  return (
    <>
      <Link to="/organization/events" className="font-semibold text-primary">
        ← Eventos
      </Link>
      <div className="mt-4">
        <PageHeading title="Crear evento" sub="Completa la información del evento y configura las reservas." />
      </div>
      <EventForm
        pending={pending}
        onSave={(v: EventFormValues) => handleSave(undefined, v)}
        onPublish={(v: EventFormValues) => handlePublish(undefined, v)}
      />
    </>
  )
}
