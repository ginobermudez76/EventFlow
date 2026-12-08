import { z } from 'zod'

const toLocalInput = (iso: string | null | undefined) => {
  if (!iso) return ''
  const d = new Date(iso)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

export const eventFormSchema = z
  .object({
    title: z.string().min(3, 'El título debe tener al menos 3 caracteres'),
    description: z.string().min(10, 'Describe el evento en al menos 10 caracteres'),
    modality: z.enum(['in_person', 'virtual', 'hybrid']),
    visibility: z.enum(['public', 'private', 'unlisted']),
    location: z.string(),
    start_at: z.string().min(1, 'La fecha de inicio es obligatoria'),
    end_at: z.string().min(1, 'La fecha de fin es obligatoria'),
    registration_opens_at: z.string(),
    registration_closes_at: z.string(),
    capacity: z.string(),
    waitlist_enabled: z.boolean(),
  })
  .superRefine((v, ctx) => {
    if (v.start_at && v.end_at && new Date(v.end_at) <= new Date(v.start_at)) {
      ctx.addIssue({ code: 'custom', path: ['end_at'], message: 'El fin debe ser posterior al inicio' })
    }
    if (v.capacity && (!/^\d+$/.test(v.capacity) || Number(v.capacity) < 1)) {
      ctx.addIssue({ code: 'custom', path: ['capacity'], message: 'La capacidad debe ser un entero mayor a 0' })
    }
  })
export type EventFormValues = z.infer<typeof eventFormSchema>

export function eventToFormValues(e?: {
  title: string
  description: string
  modality: string
  visibility: string
  location: string | null
  start_at: string
  end_at: string
  registration_opens_at: string | null
  registration_closes_at: string | null
  capacity: number | null
}): EventFormValues {
  if (!e) {
    return {
      title: '',
      description: '',
      modality: 'in_person',
      visibility: 'public',
      location: '',
      start_at: '',
      end_at: '',
      registration_opens_at: '',
      registration_closes_at: '',
      capacity: '',
      waitlist_enabled: false,
    }
  }
  return {
    title: e.title,
    description: e.description,
    modality: e.modality as EventFormValues['modality'],
    visibility: e.visibility as EventFormValues['visibility'],
    location: e.location ?? '',
    start_at: toLocalInput(e.start_at),
    end_at: toLocalInput(e.end_at),
    registration_opens_at: toLocalInput(e.registration_opens_at),
    registration_closes_at: toLocalInput(e.registration_closes_at),
    capacity: e.capacity != null ? String(e.capacity) : '',
    waitlist_enabled: 'waitlist_enabled' in e ? Boolean(e.waitlist_enabled) : false,
  }
}

export function formValuesToPayload(v: EventFormValues) {
  return {
    title: v.title.trim(),
    description: v.description.trim(),
    modality: v.modality,
    visibility: v.visibility,
    location: v.modality === 'virtual' ? null : v.location.trim() || null,
    start_at: new Date(v.start_at).toISOString(),
    end_at: new Date(v.end_at).toISOString(),
    registration_opens_at: v.registration_opens_at ? new Date(v.registration_opens_at).toISOString() : null,
    registration_closes_at: v.registration_closes_at ? new Date(v.registration_closes_at).toISOString() : null,
    capacity: v.capacity ? Number(v.capacity) : null,
    waitlist_enabled: v.waitlist_enabled,
  }
}
