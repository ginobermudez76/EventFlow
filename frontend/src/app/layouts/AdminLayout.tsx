import { createContext, useContext, useMemo, useState } from 'react'
import { Link, Outlet, useNavigate, useRouterState } from '@tanstack/react-router'
import { useAuth } from '../providers/auth'
import type { Membership, Organization } from '../../shared/types'
import { Logo } from './PublicLayout'
import { Button } from '../../shared/components/ui/button'
import { Icon } from '../../shared/components/ui/icon'
import { apiData } from '../../shared/api/client'
import { initials } from './PublicLayout'

interface AdminOrg {
  membership: Membership & { organization: Organization }
}

const AdminOrgContext = createContext<AdminOrg | null>(null)

export function useAdminOrg(): AdminOrg {
  const ctx = useContext(AdminOrgContext)
  if (!ctx) throw new Error('useAdminOrg debe usarse dentro de AdminLayout')
  return ctx
}

const NAV = [
  { label: 'Resumen', to: '/organization', icon: 'grid' },
  { label: 'Eventos', to: '/organization/events', icon: 'calendar' },
  { label: 'Reservas', icon: 'users', section: 'reservations' },
  { label: 'Asistencia', icon: 'check', section: 'attendance' },
] as const

export function AdminLayout() {
  const { session, signOut, loading } = useAuth()
  const navigate = useNavigate()
  const pathname = useRouterState({ select: (s) => s.location.pathname })
  const [menu, setMenu] = useState(false)

  const staffMemberships = useMemo(
    () => (session?.memberships ?? []).filter((m) => ['owner', 'admin', 'operator'].includes(m.role)),
    [session],
  )
  const [selectedOrgId, setSelectedOrgId] = useState<string | null>(null)
  const active =
    staffMemberships.find((m) => m.organization.id === selectedOrgId) ?? staffMemberships[0] ?? null

  if (loading) {
    return (
      <div className="flex min-h-dvh items-center justify-center">
        <div className="skeleton h-10 w-48" />
      </div>
    )
  }

  if (!session) {
    return (
      <div className="flex min-h-dvh flex-col items-center justify-center gap-4 p-6 text-center">
        <h1>Inicia sesión para continuar</h1>
        <p className="text-muted">Necesitas una cuenta con rol de organización para acceder al panel.</p>
        <Button onClick={() => navigate({ to: '/login', search: { next: pathname } })}>Iniciar sesión</Button>
      </div>
    )
  }

  if (!active) {
    return (
      <OrganizationSetup onDone={async () => { await navigate({ to: '/organization' }) }} />
    )
  }

  const isOperator = active.role === 'operator'
  const org = active.organization
  const roleLabel = isOperator ? 'Operador' : active.role === 'owner' ? 'Propietario' : 'Administrador'

  const isActive = (to: string) => pathname === to || pathname.startsWith(`${to}/`)

  return (
    <AdminOrgContext.Provider value={{ membership: active }}>
      <div className="admin-shell min-h-dvh">
        <header className="mobile-top">
          <button
            className="btn secondary"
            aria-label="Abrir menú"
            aria-expanded={menu}
            onClick={() => setMenu(!menu)}
          >
            <Icon name="menu" />
          </button>
          <strong>{pathname.startsWith('/organization/members') ? 'Miembros' : isActive('/organization/events') || pathname.includes('/events') ? 'Eventos' : 'Resumen'}</strong>
          <span className="avatar">{initials(session.user.name)}</span>
        </header>
        {menu && <button className="scrim" aria-label="Cerrar menú" onClick={() => setMenu(false)} />}
        <aside className={`sidebar ${menu ? 'open' : ''}`} onKeyDown={(e) => e.key === 'Escape' && setMenu(false)}>
          <Logo />
          {staffMemberships.length > 1 ? (
            <select
              aria-label="Organización activa"
              className="mt-6 w-full"
              value={org.id}
              onChange={(e) => setSelectedOrgId(e.target.value)}
            >
              {staffMemberships.map((m) => (
                <option key={m.organization.id} value={m.organization.id}>
                  {m.organization.name}
                </option>
              ))}
            </select>
          ) : (
            <p className="mt-8 border-y border-line py-4 text-sm font-semibold">{org.name}</p>
          )}
          <nav className="mt-5 grid gap-1">
            {NAV.map((n) =>
              'to' in n ? (
                <Link
                  key={n.label}
                  to={n.to}
                  className={isActive(n.to) ? 'active' : ''}
                  aria-current={isActive(n.to) ? 'page' : undefined}
                  onClick={() => setMenu(false)}
                >
                  <Icon name={n.icon} />
                  {n.label}
                </Link>
              ) : (
                <AdminEventNavItem key={n.label} label={n.label} icon={n.icon} section={n.section} pathname={pathname} />
              ),
            )}
            {(active.role === 'owner' || active.role === 'admin') && <Link to="/organization/members" className={isActive('/organization/members') ? 'active' : ''} aria-current={isActive('/organization/members') ? 'page' : undefined} onClick={() => setMenu(false)}><Icon name="users" />Miembros</Link>}
          </nav>
          <div className="mt-auto border-t border-line pt-4">
            <div className="flex items-center gap-3">
              <span className="avatar">{initials(session.user.name)}</span>
              <div className="min-w-0">
                <strong className="block truncate">{session.user.name}</strong>
                <span className="text-muted text-sm">{roleLabel}</span>
              </div>
            </div>
            <Button
              variant="secondary"
              className="mt-2 w-full"
              onClick={async () => {
                await signOut()
                navigate({ to: '/events' })
              }}
            >
              <Icon name="logout" /> Cerrar sesión
            </Button>
          </div>
        </aside>
        <main className="admin-main">
          <Outlet />
        </main>
      </div>
    </AdminOrgContext.Provider>
  )
}

function OrganizationSetup({ onDone }: { onDone: () => Promise<void> }) {
  const { refreshSession, signOut } = useAuth()
  const [name, setName] = useState('')
  const [error, setError] = useState('')
  const [pending, setPending] = useState(false)
  return <div className="flex min-h-dvh items-center justify-center p-6"><form className="surface w-full max-w-lg space-y-4 p-7" onSubmit={async (event) => {
    event.preventDefault(); setPending(true); setError('')
    try { await apiData('/organizations', { method: 'POST', body: { name: name.trim() } }); await refreshSession(); await onDone() }
    catch (e) { setError(e instanceof Error ? e.message : 'No pudimos crear la organización.') }
    finally { setPending(false) }
  }}><Logo /><h1 className="mt-5 text-2xl font-bold">Crea tu organización</h1><p className="text-muted">Todavía no tienes un espacio de organización. Créalo para empezar a administrar eventos.</p><label className="grid gap-2">Nombre de la organización<input required minLength={2} maxLength={150} value={name} onChange={(e) => setName(e.target.value)} /></label>{error && <p role="alert" className="text-red-700">{error}</p>}<div className="flex gap-2"><Button type="submit" disabled={pending || !name.trim()}>{pending ? 'Creando…' : 'Crear organización'}</Button><Button type="button" variant="secondary" onClick={() => signOut()} disabled={pending}>Cerrar sesión</Button></div></form></div>
}

function AdminEventNavItem({
  label,
  icon,
  section,
  pathname,
}: {
  label: string
  icon: string
  section: 'reservations' | 'attendance'
  pathname: string
}) {
  // Reservas/Asistencia requieren un evento; sin contexto de evento llevan al listado.
  const match = pathname.match(/\/organization\/events\/([^/]+)\/(reservations|attendance)/)
  const eventId = match?.[1]
  const active = match?.[2] === section
  if (!eventId) {
    return (
      <Link to="/organization/events" className={active ? 'active' : ''}>
        <Icon name={icon} />
        {label}
      </Link>
    )
  }
  if (section === 'attendance') {
    return (
      <Link
        to="/organization/events/$eventId/attendance"
        params={{ eventId }}
        className={active ? 'active' : ''}
        aria-current={active ? 'page' : undefined}
      >
        <Icon name={icon} />
        {label}
      </Link>
    )
  }
  return (
    <Link
      to="/organization/events/$eventId/reservations"
      params={{ eventId }}
      className={active ? 'active' : ''}
      aria-current={active ? 'page' : undefined}
    >
      <Icon name={icon} />
      {label}
    </Link>
  )
}
