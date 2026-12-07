import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useNavigate } from '@tanstack/react-router'
import {
  createOrganizationEvent,
  updateOrganizationEvent,
  publishEvent,
  type EventFormPayload,
} from '../services/events'
import { formValuesToPayload, type EventFormValues } from '../schemas/event'
import { useAuth } from '../../../app/providers/auth'
import { useToast } from '../../../shared/components/ui/toast'
import { ApiError } from '../../../shared/api/client'
import type { Event } from '../../../shared/types'

export function useEventMutations(orgId: string) {
  const { session } = useAuth()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { notify } = useToast()

  const invalidate = () => queryClient.invalidateQueries({ queryKey: ['organizations', orgId] })

  const onError = (err: unknown) => {
    notify(err instanceof ApiError ? err.problem.detail : 'No pudimos guardar el evento.')
  }

  const createDraft = useMutation({
    mutationFn: (payload: EventFormPayload) => createOrganizationEvent(orgId, payload, session!.token),
    onSuccess: invalidate,
    onError,
  })

  const update = useMutation({
    mutationFn: ({ eventId, payload }: { eventId: string; payload: Partial<EventFormPayload> }) =>
      updateOrganizationEvent(orgId, eventId, payload, session!.token),
    onSuccess: invalidate,
    onError,
  })

  const publish = useMutation({
    mutationFn: (eventId: string) => publishEvent(orgId, eventId, session!.token),
    onSuccess: invalidate,
    onError,
  })

  const pending = createDraft.isPending || update.isPending || publish.isPending

  const save = async (event: Event | undefined, values: EventFormValues): Promise<Event | undefined> => {
    const payload = formValuesToPayload(values)
    if (!event) return createDraft.mutateAsync(payload)
    return update.mutateAsync({ eventId: event.id, payload })
  }

  const handleSave = async (event: Event | undefined, values: EventFormValues) => {
    try {
      await save(event, values)
      notify(event?.status === 'published' ? 'Cambios guardados' : 'Borrador guardado')
      if (!event) navigate({ to: '/organization/events' })
    } catch {
      // el error ya se notificó vía onError de la mutación
    }
  }

  const handlePublish = async (event: Event | undefined, values: EventFormValues) => {
    try {
      const saved = await save(event, values)
      const id = saved?.id ?? event?.id
      if (id) await publish.mutateAsync(id)
      notify('Evento publicado')
      if (id) {
        navigate({ to: '/organization/events/$eventId', params: { eventId: id } })
      } else {
        navigate({ to: '/organization/events' })
      }
    } catch {
      // notificado
    }
  }

  return { pending, handleSave, handlePublish }
}
