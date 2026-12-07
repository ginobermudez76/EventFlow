import type {
  AttendanceEntry,
  Event,
  Membership,
  Organization,
  Registration,
  User,
} from '../../types'

const DB_KEY = 'eventflow-mock-db-v2'

interface MockUser extends User {
  password: string
  global_role: 'superadmin' | null
  memberships: Membership[]
}

interface MockDb {
  users: MockUser[]
  sessions: Record<string, string>
  events: Event[]
  registrations: Registration[]
  idempotency: Record<string, { payload_hash: string; response: unknown }>
}

const ORG: Organization = { id: 'org-cte', name: 'Comunidad Tech Ecuador', slug: 'comunidad-tech-ecuador' }

function daysFromNow(days: number, hour = 9): string {
  const d = new Date('2027-06-18T09:00:00-05:00')
  d.setDate(d.getDate() + days)
  d.setHours(hour, 0, 0, 0)
  return d.toISOString()
}

function seed(): MockDb {
  const valeria: MockUser = {
    id: 'usr-valeria',
    first_name: 'Valeria',
    last_name: 'Gómez',
    name: 'Valeria Gómez',
    email: 'valeria.gomez@correo.com',
    password: 'demo1234',
    global_role: null,
    memberships: [{ organization: ORG, role: 'participant' }],
  }
  const admin: MockUser = {
    id: 'usr-admin',
    first_name: 'Andrés',
    last_name: 'Molina',
    name: 'Andrés Molina',
    email: 'admin@comunidadtechecuador.ec',
    password: 'demo1234',
    global_role: null,
    memberships: [{ organization: ORG, role: 'admin' }],
  }
  const operator: MockUser = {
    id: 'usr-operator',
    first_name: 'Carla',
    last_name: 'Vásquez',
    name: 'Carla Vásquez',
    email: 'operador@comunidadtechecuador.ec',
    password: 'demo1234',
    global_role: null,
    memberships: [{ organization: ORG, role: 'operator' }],
  }

  const base = {
    organization: ORG,
    cover_image_url: '/evento.jpg',
    timezone: 'America/Guayaquil',
    registration_opens_at: '2026-01-01T00:00:00-05:00',
    cancelled_at: null,
  }

  const events: Event[] = [
    {
      ...base,
      id: 'evt-innovacion',
      title: 'Encuentro de Innovación Digital',
      slug: 'encuentro-de-innovacion-digital',
      description:
        'Un encuentro presencial de Comunidad Tech Ecuador para explorar la innovación digital. Tendremos charlas, talleres prácticos y espacios deNetworking entre profesionales y estudiantes.',
      status: 'published',
      modality: 'in_person',
      visibility: 'public',
      location: 'Centro de Convenciones, Quito',
      start_at: '2027-06-18T09:00:00-05:00',
      end_at: '2027-06-18T17:00:00-05:00',
      registration_closes_at: '2027-06-10T23:59:00-05:00',
      capacity: 120,
      confirmed_count: 42,
      published_at: '2027-01-15T10:00:00-05:00',
    },
    {
      ...base,
      id: 'evt-react',
      title: 'Taller de React Avanzado',
      slug: 'taller-de-react-avanzado',
      description: 'Taller presencial de un día sobre patrones avanzados en React: composición, estado del servidor y rendimiento.',
      status: 'published',
      modality: 'in_person',
      visibility: 'public',
      location: 'Campus Norte, Guayaquil',
      start_at: daysFromNow(22),
      end_at: daysFromNow(22, 17),
      registration_closes_at: daysFromNow(15, 23),
      capacity: 40,
      confirmed_count: 12,
      published_at: '2027-02-01T09:00:00-05:00',
    },
    {
      ...base,
      id: 'evt-datos',
      title: 'Meetup de Datos Abiertos',
      slug: 'meetup-de-datos-abiertos',
      description: 'Encuentro virtual mensual para compartir proyectos y recursos de datos abiertos en Ecuador.',
      status: 'published',
      modality: 'virtual',
      visibility: 'public',
      location: null,
      start_at: daysFromNow(37, 18),
      end_at: daysFromNow(37, 20),
      registration_closes_at: daysFromNow(36, 23),
      capacity: 200,
      confirmed_count: 87,
      published_at: '2027-02-10T09:00:00-05:00',
    },
    {
      ...base,
      id: 'evt-hackathon',
      title: 'Hackathon Verde',
      slug: 'hackathon-verde',
      description: 'Hackathon de fin de semana con equipos multidisciplinarios para proponer soluciones sostenibles.',
      status: 'draft',
      modality: 'hybrid',
      visibility: 'public',
      location: 'Parque La Carolina, Quito',
      start_at: daysFromNow(60, 8),
      end_at: daysFromNow(61, 20),
      registration_closes_at: null,
      capacity: 150,
      confirmed_count: 0,
      published_at: null,
    },
    {
      ...base,
      id: 'evt-ciber',
      title: 'Conferencia de Ciberseguridad',
      slug: 'conferencia-de-ciberseguridad',
      description: 'Conferencia sobre seguridad informática y concientización para equipos tecnológicos.',
      status: 'closed',
      modality: 'in_person',
      visibility: 'public',
      location: 'Hotel Hilton, Guayaquil',
      start_at: daysFromNow(-10, 9),
      end_at: daysFromNow(-10, 18),
      registration_closes_at: daysFromNow(-20, 23),
      capacity: 300,
      confirmed_count: 210,
      published_at: '2026-11-01T09:00:00-05:00',
    },
    {
      ...base,
      id: 'evt-migracion',
      title: 'Jornada de Migración a la Nube',
      slug: 'jornada-de-migracion-a-la-nube',
      description: 'Evento cancelado por reorganización de agenda del organizador.',
      status: 'cancelled',
      modality: 'virtual',
      visibility: 'public',
      location: null,
      start_at: daysFromNow(45, 15),
      end_at: daysFromNow(45, 17),
      registration_closes_at: daysFromNow(44, 23),
      capacity: 100,
      confirmed_count: 30,
      published_at: '2027-02-20T09:00:00-05:00',
      cancelled_at: '2027-03-01T12:00:00-05:00',
    },
  ]

  const registrations: Registration[] = [
    {
      id: 'reg-1',
      event: events[0],
      participant: { id: valeria.id, first_name: valeria.first_name, last_name: valeria.last_name, name: valeria.name, email: valeria.email },
      status: 'confirmed',
      attendance: 'pending',
      registered_at: '2027-02-01T15:30:00-05:00',
      cancelled_at: null,
    },
    {
      id: 'reg-2',
      event: events[1],
      participant: { id: valeria.id, first_name: valeria.first_name, last_name: valeria.last_name, name: valeria.name, email: valeria.email },
      status: 'confirmed',
      attendance: 'pending',
      registered_at: '2027-02-20T10:00:00-05:00',
      cancelled_at: null,
    },
    {
      id: 'reg-3',
      event: events[4],
      participant: { id: valeria.id, first_name: valeria.first_name, last_name: valeria.last_name, name: valeria.name, email: valeria.email },
      status: 'cancelled',
      attendance: 'pending',
      registered_at: '2026-11-10T09:00:00-05:00',
      cancelled_at: '2026-11-20T18:00:00-05:00',
    },
  ]

  return {
    users: [valeria, admin, operator],
    sessions: {},
    events,
    registrations,
    idempotency: {},
  }
}

let db: MockDb | null = null

function load(): MockDb {
  if (db) return db
  try {
    const raw = localStorage.getItem(DB_KEY)
    db = raw ? (JSON.parse(raw) as MockDb) : seed()
  } catch {
    db = seed()
  }
  persist()
  return db!
}

function persist() {
  if (db) localStorage.setItem(DB_KEY, JSON.stringify(db))
}

export function resetMockDb() {
  localStorage.removeItem(DB_KEY)
  db = null
  load()
}

// ---------- helpers ----------

function json(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function problem(status: number, detail: string, title?: string, errors?: Record<string, string[]>): Response {
  return new Response(
    JSON.stringify({
      type: 'about:blank',
      title: title ?? 'Error',
      status,
      detail,
      ...(errors ? { errors } : {}),
    }),
    { status, headers: { 'Content-Type': 'application/problem+json' } },
  )
}

const ok = (data: unknown, status = 200) => json(status, { data })

function authUser(req: Request): { user: MockUser } | Response {
  const header = req.headers.get('Authorization') ?? ''
  const token = header.replace(/^Bearer\s+/i, '')
  const userId = load().sessions[token]
  if (!userId) return problem(401, 'La sesión no es válida o expiró.', 'Unauthorized')
  const user = load().users.find((u) => u.id === userId)
  if (!user) return problem(401, 'La sesión no es válida o expiró.', 'Unauthorized')
  return { user }
}

function membershipIn(user: MockUser, orgId: string): Membership | null {
  return user.memberships.find((m) => m.organization.id === orgId) ?? null
}

function publicUser(u: MockUser | User): User {
  return { id: u.id, first_name: u.first_name, last_name: u.last_name, name: u.name, email: u.email }
}

function normalize(s: string): string {
  return s.toLocaleLowerCase('es').normalize('NFD').replace(/\p{Diacritic}/gu, '')
}

function eventCapacityLeft(e: Event): number | null {
  if (e.capacity == null) return null
  return e.capacity - e.confirmed_count
}

function canReserve(e: Event, now = new Date()): { ok: boolean; reason?: string } {
  if (e.status !== 'published') return { ok: false, reason: 'Este evento no admite reservas.' }
  if (e.registration_opens_at && new Date(e.registration_opens_at) > now)
    return { ok: false, reason: 'Las inscripciones aún no están abiertas.' }
  if (e.registration_closes_at && new Date(e.registration_closes_at) < now)
    return { ok: false, reason: 'El plazo de inscripción ya cerró.' }
  const left = eventCapacityLeft(e)
  if (left !== null && left <= 0) return { ok: false, reason: 'No hay cupos disponibles para este evento.' }
  return { ok: true }
}

// ---------- router ----------

export async function mockFetch(input: RequestInfo | URL, init?: RequestInit): Promise<Response> {
  const req = new Request(input, init)
  const url = new URL(req.url)
  const path = url.pathname.replace(/^\/api\/v1/, '') || '/'
  const method = req.method.toUpperCase()
  const body = req.body ? await req.json().catch(() => ({})) : {}
  const database = load()

  // Auth
  if (method === 'POST' && path === '/auth/login') {
    const { email, password } = body as { email?: string; password?: string }
    const user = database.users.find((u) => normalize(u.email) === normalize(email ?? ''))
    if (!user || user.password !== password) {
      return problem(401, 'Correo electrónico o contraseña incorrectos.', 'Credenciales inválidas')
    }
    const token = `mock.${user.id}.${crypto.randomUUID()}`
    database.sessions[token] = user.id
    persist()
    return ok({ user: publicUser(user), token, memberships: user.memberships })
  }

  if (method === 'POST' && path === '/auth/register') {
    const { first_name, last_name, email, password } = body as Record<string, string>
    const errors: Record<string, string[]> = {}
    if (!first_name?.trim()) errors.first_name = ['El nombre es obligatorio.']
    if (!last_name?.trim()) errors.last_name = ['El apellido es obligatorio.']
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email ?? '')) errors.email = ['Ingresa un correo válido.']
    if ((password ?? '').length < 8) errors.password = ['La contraseña debe tener al menos 8 caracteres.']
    if (Object.keys(errors).length) return problem(422, 'Los datos enviados no son válidos.', 'Validation failed', errors)
    if (database.users.some((u) => normalize(u.email) === normalize(email!))) {
      return problem(422, 'Los datos enviados no son válidos.', 'Validation failed', { email: ['Este correo ya está registrado.'] })
    }
    const user: MockUser = {
      id: `usr-${crypto.randomUUID()}`,
      first_name: first_name!.trim(),
      last_name: last_name!.trim(),
      name: `${first_name!.trim()} ${last_name!.trim()}`,
      email: email!.toLowerCase(),
      password: password!,
      global_role: null,
      memberships: [],
    }
    database.users.push(user)
    const token = `mock.${user.id}.${crypto.randomUUID()}`
    database.sessions[token] = user.id
    persist()
    return ok({ user: publicUser(user), token, memberships: [] }, 201)
  }

  if (method === 'POST' && path === '/auth/logout') {
    const header = req.headers.get('Authorization') ?? ''
    delete database.sessions[header.replace(/^Bearer\s+/i, '')]
    persist()
    return new Response(null, { status: 204 })
  }

  const auth = authUser(req)
  const isAuthError = auth instanceof Response
  const user = isAuthError ? null : auth.user

  if (method === 'GET' && path === '/me' && user) {
    return ok({ user: publicUser(user), memberships: user.memberships, global_role: user.global_role })
  }

  if (method === 'GET' && path === '/organizations' && user) {
    return ok(user.memberships.map((m) => ({ ...m.organization, role: m.role })))
  }

  // Public events catalog
  if (method === 'GET' && path === '/events') {
    const q = normalize(url.searchParams.get('q') ?? '')
    const modality = url.searchParams.get('modality')
    const status = url.searchParams.get('status') ?? 'published'
    let list = database.events.filter((e) => (status === 'all' ? true : e.status === status))
    if (status === 'published') list = list.filter((e) => e.visibility === 'public')
    if (q) list = list.filter((e) => normalize(`${e.title} ${e.description}`).includes(q))
    if (modality && modality !== 'all') list = list.filter((e) => e.modality === modality || e.modality === 'hybrid')
    list = [...list].sort((a, b) => a.start_at.localeCompare(b.start_at))
    return json(200, {
      data: list.map((e) => ({ ...e, reservations_count: e.confirmed_count })),
      meta: { current_page: 1, last_page: 1, per_page: list.length, total: list.length },
    })
  }

  const eventMatch = path.match(/^\/events\/([^/]+)$/)
  if (method === 'GET' && eventMatch) {
    const e = database.events.find((x) => x.slug === eventMatch[1] || x.id === eventMatch[1])
    if (!e || (e.visibility !== 'public' && e.status !== 'published' && !user)) return problem(404, 'Evento no encontrado.')
    return ok({ ...e, reservations_count: e.confirmed_count })
  }

  // Create reservation
  const regCreate = path.match(/^\/events\/([^/]+)\/registrations$/)
  if (method === 'POST' && regCreate) {
    if (!user) return problem(401, 'Debes iniciar sesión para reservar.', 'Unauthenticated')
    const e = database.events.find((x) => x.id === regCreate[1] || x.slug === regCreate[1])
    if (!e) return problem(404, 'Evento no encontrado.')
    const idemKey = req.headers.get('Idempotency-Key')
    const payloadHash = JSON.stringify({ event: e.id, user: user.id })
    if (idemKey && database.idempotency[idemKey]) {
      const prev = database.idempotency[idemKey]
      if (prev.payload_hash !== payloadHash) return problem(409, 'La clave de idempotencia ya fue utilizada con otro contenido.')
      return ok(prev.response, 201)
    }
    const check = canReserve(e)
    if (!check.ok) return problem(409, check.reason!, 'Registration capacity reached')
    const dup = database.registrations.find(
      (r) => r.event.id === e.id && r.participant.id === user.id && r.status === 'confirmed',
    )
    if (dup) return problem(409, 'Ya tienes una reserva activa para este evento.')
    const registration: Registration = {
      id: `reg-${crypto.randomUUID()}`,
      event: { ...e },
      participant: publicUser(user),
      status: 'confirmed',
      attendance: 'pending',
      registered_at: new Date().toISOString(),
      cancelled_at: null,
    }
    database.registrations.push(registration)
    e.confirmed_count += 1
    persist()
    if (idemKey) database.idempotency[idemKey] = { payload_hash: payloadHash, response: registration }
    return ok(registration, 201)
  }

  // My registrations
  if (method === 'GET' && path === '/me/registrations') {
    if (!user) return problem(401, 'Debes iniciar sesión.', 'Unauthenticated')
    const status = url.searchParams.get('status')
    let list = database.registrations.filter((r) => r.participant.id === user.id)
    if (status && status !== 'all') list = list.filter((r) => r.status === status)
    return json(200, {
      data: list.sort((a, b) => b.registered_at.localeCompare(a.registered_at)),
      meta: { current_page: 1, last_page: 1, per_page: list.length, total: list.length },
    })
  }

  const regCancel = path.match(/^\/registrations\/([^/]+)\/cancel$/)
  if (method === 'POST' && regCancel) {
    if (!user) return problem(401, 'Debes iniciar sesión.', 'Unauthenticated')
    const r = database.registrations.find((x) => x.id === regCancel[1])
    if (!r || r.participant.id !== user.id) return problem(404, 'Reserva no encontrada.')
    if (r.status === 'cancelled') return ok(r)
    r.status = 'cancelled'
    r.cancelled_at = new Date().toISOString()
    const e = database.events.find((x) => x.id === r.event.id)
    if (e) e.confirmed_count = Math.max(0, e.confirmed_count - 1)
    persist()
    return ok(r)
  }

  // ---- Organization context ----
  const orgMatch = path.match(/^\/organizations\/([^/]+)(\/.*)?$/)
  if (!orgMatch) return problem(404, 'Ruta no encontrada.')
  const [, orgId, rest = ''] = orgMatch
  if (!user) return problem(401, 'Debes iniciar sesión.', 'Unauthenticated')
  const membership = membershipIn(user, orgId)
  if (!membership) return problem(404, 'Organización no encontrada.')
  const isStaff = membership.role === 'admin' || membership.role === 'operator'

  if (method === 'GET' && rest === '/summary') {
    const published = database.events.filter((e) => e.organization.id === orgId && e.status === 'published')
    const upcoming = published
      .filter((e) => new Date(e.end_at) >= new Date())
      .sort((a, b) => a.start_at.localeCompare(b.start_at))
    const activeRegs = database.registrations.filter(
      (r) => r.event.organization.id === orgId && r.status === 'confirmed',
    ).length
    return ok({
      organization: ORG,
      published_events: published.length,
      upcoming_events: upcoming.length,
      active_registrations: activeRegs,
      upcoming: upcoming.slice(0, 5).map((e) => ({
        id: e.id, title: e.title, slug: e.slug, status: e.status,
        start_at: e.start_at, end_at: e.end_at, modality: e.modality, location: e.location,
      })),
    })
  }

  if (method === 'GET' && rest === '/events') {
    if (!isStaff) return problem(403, 'No tienes permiso para esta acción.')
    const status = url.searchParams.get('status')
    const q = normalize(url.searchParams.get('q') ?? '')
    let list = database.events.filter((e) => e.organization.id === orgId)
    if (status && status !== 'all') list = list.filter((e) => e.status === status)
    if (q) list = list.filter((e) => normalize(e.title).includes(q))
    list = [...list].sort((a, b) => a.start_at.localeCompare(b.start_at))
    return json(200, {
      data: list.map((e) => ({ ...e, reservations_count: e.confirmed_count })),
      meta: { current_page: 1, last_page: 1, per_page: list.length, total: list.length },
    })
  }

  if (method === 'POST' && rest === '/events') {
    if (membership.role !== 'admin') return problem(403, 'No tienes permiso para esta acción.')
    const b = body as Record<string, unknown>
    const errors: Record<string, string[]> = {}
    if (!String(b.title ?? '').trim()) errors.title = ['El título es obligatorio.']
    if (!b.start_at || !b.end_at) errors.start_at = ['Las fechas son obligatorias.']
    else if (new Date(String(b.end_at)) <= new Date(String(b.start_at)))
      errors.end_at = ['La fecha de fin debe ser posterior al inicio.']
    if (b.capacity != null && Number(b.capacity) < 1) errors.capacity = ['La capacidad debe ser al menos 1.']
    if (Object.keys(errors).length) return problem(422, 'Los datos enviados no son válidos.', 'Validation failed', errors)
    const slug = normalize(String(b.title)).replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')
    const event: Event = {
      id: `evt-${crypto.randomUUID()}`,
      organization: ORG,
      title: String(b.title).trim(),
      slug: `${slug}-${crypto.randomUUID().slice(0, 4)}`,
      description: String(b.description ?? ''),
      cover_image_url: null,
      status: 'draft',
      modality: (b.modality as Event['modality']) ?? 'in_person',
      visibility: (b.visibility as Event['visibility']) ?? 'public',
      location: (b.location as string) || null,
      timezone: 'America/Guayaquil',
      start_at: new Date(String(b.start_at)).toISOString(),
      end_at: new Date(String(b.end_at)).toISOString(),
      registration_opens_at: b.registration_opens_at ? new Date(String(b.registration_opens_at)).toISOString() : null,
      registration_closes_at: b.registration_closes_at ? new Date(String(b.registration_closes_at)).toISOString() : null,
      capacity: b.capacity != null && b.capacity !== '' ? Number(b.capacity) : null,
      confirmed_count: 0,
      published_at: null,
      cancelled_at: null,
    }
    database.events.push(event)
    persist()
    return ok({ ...event, reservations_count: 0 }, 201)
  }

  const orgEventMatch = rest.match(/^\/events\/([^/]+)(\/.*)?$/)
  if (orgEventMatch) {
    const [, eventId, sub = ''] = orgEventMatch
    const e = database.events.find((x) => x.id === eventId && x.organization.id === orgId)
    if (!e) return problem(404, 'Evento no encontrado.')

    if (method === 'GET' && sub === '') {
      if (!isStaff) return problem(403, 'No tienes permiso para esta acción.')
      return ok({ ...e, reservations_count: e.confirmed_count })
    }

    if (method === 'PATCH' && sub === '') {
      if (membership.role !== 'admin') return problem(403, 'No tienes permiso para esta acción.')
      const b = body as Record<string, unknown>
      if (b.title != null) e.title = String(b.title)
      if (b.description != null) e.description = String(b.description)
      if (b.location != null) e.location = String(b.location) || null
      if (b.modality != null) e.modality = b.modality as Event['modality']
      if (b.visibility != null) e.visibility = b.visibility as Event['visibility']
      if (b.start_at != null) e.start_at = new Date(String(b.start_at)).toISOString()
      if (b.end_at != null) e.end_at = new Date(String(b.end_at)).toISOString()
      if (b.capacity !== undefined) e.capacity = b.capacity === null || b.capacity === '' ? null : Number(b.capacity)
      if (b.registration_opens_at !== undefined)
        e.registration_opens_at = b.registration_opens_at ? new Date(String(b.registration_opens_at)).toISOString() : null
      if (b.registration_closes_at !== undefined)
        e.registration_closes_at = b.registration_closes_at ? new Date(String(b.registration_closes_at)).toISOString() : null
      persist()
      return ok({ ...e, reservations_count: e.confirmed_count })
    }

    if (method === 'POST' && sub === '/publish') {
      if (membership.role !== 'admin') return problem(403, 'No tienes permiso para esta acción.')
      if (e.status !== 'draft') return problem(409, 'Solo los borradores pueden publicarse.')
      e.status = 'published'
      e.published_at = new Date().toISOString()
      persist()
      return ok({ ...e, reservations_count: e.confirmed_count })
    }

    if (method === 'POST' && sub === '/close') {
      if (membership.role !== 'admin') return problem(403, 'No tienes permiso para esta acción.')
      if (e.status !== 'published') return problem(409, 'Solo los eventos publicados pueden cerrarse.')
      e.status = 'closed'
      persist()
      return ok({ ...e, reservations_count: e.confirmed_count })
    }

    if (method === 'POST' && sub === '/cancel') {
      if (membership.role !== 'admin') return problem(403, 'No tienes permiso para esta acción.')
      if (e.status === 'cancelled') return ok({ ...e, reservations_count: e.confirmed_count })
      e.status = 'cancelled'
      e.cancelled_at = new Date().toISOString()
      persist()
      return ok({ ...e, reservations_count: e.confirmed_count })
    }

    if (method === 'GET' && sub === '/reservations') {
      if (!isStaff) return problem(403, 'No tienes permiso para esta acción.')
      const status = url.searchParams.get('status')
      const q = normalize(url.searchParams.get('q') ?? '')
      const sort = url.searchParams.get('sort') ?? 'recent'
      let list = database.registrations.filter((r) => r.event.id === e.id)
      if (status && status !== 'all') list = list.filter((r) => r.status === status)
      if (q) list = list.filter((r) => normalize(`${r.participant.name} ${r.participant.email}`).includes(q))
      list = [...list].sort((a, b) =>
        sort === 'name' ? a.participant.name.localeCompare(b.participant.name) : b.registered_at.localeCompare(a.registered_at),
      )
      return json(200, {
        data: list,
        meta: { current_page: 1, last_page: 1, per_page: list.length, total: list.length },
      })
    }

    if (method === 'GET' && sub === '/attendance') {
      if (!isStaff) return problem(403, 'No tienes permiso para esta acción.')
      const filter = url.searchParams.get('filter') ?? 'all'
      let list = database.registrations.filter((r) => r.event.id === e.id && r.status === 'confirmed')
      if (filter === 'pending') list = list.filter((r) => r.attendance !== 'present')
      if (filter === 'present') list = list.filter((r) => r.attendance === 'present')
      const entries: AttendanceEntry[] = list.map((r) => ({ registration: r, attendance: r.attendance }))
      return json(200, {
        data: entries.sort((a, b) => a.registration.participant.name.localeCompare(b.registration.participant.name)),
        meta: { current_page: 1, last_page: 1, per_page: entries.length, total: entries.length },
      })
    }

    if (method === 'POST' && sub === '/attendance') {
      if (!isStaff) return problem(403, 'No tienes permiso para esta acción.')
      const registrationId = String((body as { registration_id?: string }).registration_id ?? '')
      const r = database.registrations.find((x) => x.id === registrationId && x.event.id === e.id)
      if (!r) return problem(404, 'Reserva no encontrada.')
      if (r.status !== 'confirmed') return problem(409, 'Solo las reservas confirmadas pueden registrar asistencia.')
      if (r.attendance === 'present') return ok({ registration: r, attendance: 'present' })
      const idemKey = req.headers.get('Idempotency-Key')
      r.attendance = 'present'
      persist()
      if (idemKey) database.idempotency[idemKey] = { payload_hash: registrationId, response: { registration: r, attendance: 'present' } }
      return ok({ registration: r, attendance: 'present' }, 201)
    }
  }

  return problem(404, 'Ruta no encontrada.')
}
