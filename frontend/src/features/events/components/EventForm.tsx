import { useEffect } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import {
  eventFormSchema,
  eventToFormValues,
  type EventFormValues,
} from '../schemas/event'
import { Button, ButtonLink } from '../../../shared/components/ui/button'
import { Field, Select, TextArea, TextInput } from '../../../shared/components/ui/field'
import type { Event } from '../../../shared/types'

export function EventForm({
  event,
  onSave,
  onPublish,
  onPreview,
  pending,
}: {
  event?: Event
  onSave: (values: EventFormValues) => void
  onPublish: (values: EventFormValues) => void
  onPreview?: () => void
  pending: boolean
}) {
  const published = event?.status === 'published'

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<EventFormValues>({
    resolver: zodResolver(eventFormSchema),
    defaultValues: eventToFormValues(event),
  })

  useEffect(() => {
    reset(eventToFormValues(event))
  }, [event, reset])

  const primarySubmit = handleSubmit(published ? onSave : onPublish)
  const draftSubmit = handleSubmit(onSave)

  return (
    <form className="surface form-panel" onSubmit={primarySubmit} noValidate>
      <section>
        <h2>Información del evento</h2>
        <Field label="Título" error={errors.title?.message}>
          <TextInput {...register('title')} />
        </Field>
        <Field label="Descripción" error={errors.description?.message}>
          <TextArea {...register('description')} />
        </Field>
        <label className="upload">
          Imagen de portada (opcional)
          <input type="file" accept="image/*" />
        </label>
        <div className="form-grid">
          <Field label="Modalidad" error={errors.modality?.message}>
            <Select {...register('modality')}>
              <option value="in_person">Presencial</option>
              <option value="virtual">Virtual</option>
              <option value="hybrid">Híbrido</option>
            </Select>
          </Field>
          <Field label="Visibilidad" error={errors.visibility?.message}>
            <Select {...register('visibility')}>
              <option value="public">Público</option>
              <option value="unlisted">No listado</option>
              <option value="private">Privado</option>
            </Select>
          </Field>
          <Field label="Ubicación" error={errors.location?.message} hint="Obligatoria para eventos presenciales o híbridos.">
            <TextInput {...register('location')} placeholder="Ciudad, sede" />
          </Field>
        </div>
      </section>

      <section>
        <h2>Fecha y hora</h2>
        <div className="form-grid">
          <Field label="Inicio" error={errors.start_at?.message}>
            <TextInput type="datetime-local" {...register('start_at')} />
          </Field>
          <Field label="Fin" error={errors.end_at?.message}>
            <TextInput type="datetime-local" {...register('end_at')} />
          </Field>
        </div>
        <p className="text-muted">Zona horaria: America/Guayaquil</p>
      </section>

      <section>
        <h2>Reservas y capacidad</h2>
        <div className="form-grid">
          <Field label="Apertura de reservas" error={errors.registration_opens_at?.message}>
            <TextInput type="datetime-local" {...register('registration_opens_at')} />
          </Field>
          <Field label="Cierre de reservas" error={errors.registration_closes_at?.message}>
            <TextInput type="datetime-local" {...register('registration_closes_at')} />
          </Field>
        </div>
        <Field
          label="Número máximo de cupos"
          error={errors.capacity?.message}
          hint="El sistema no aceptará reservas por encima de este límite. Déjalo vacío para capacidad ilimitada."
        >
          <TextInput type="number" min={1} {...register('capacity')} />
        </Field>
        <label className="mt-4 flex items-start gap-3 rounded-xl border border-line p-4">
          <input type="checkbox" {...register('waitlist_enabled')} className="mt-1" />
          <span><strong>Activar lista de espera</strong><span className="block text-sm text-muted">Cuando se llene el evento, las nuevas solicitudes quedarán en cola y el equipo podrá promoverlas manualmente.</span></span>
        </label>
      </section>

      <div className="form-actions">
        {!published && (
          <Button type="button" variant="secondary" disabled={pending} onClick={draftSubmit}>
            Guardar borrador
          </Button>
        )}
        {onPreview && (
          <Button type="button" variant="secondary" disabled={pending} onClick={onPreview}>
            Vista previa
          </Button>
        )}
        <Button type="submit" disabled={pending}>
          {pending ? 'Procesando…' : published ? 'Guardar cambios' : 'Publicar evento'}
        </Button>
        <ButtonLink to="/organization/events" variant="secondary">
          Cancelar
        </ButtonLink>
      </div>
    </form>
  )
}
