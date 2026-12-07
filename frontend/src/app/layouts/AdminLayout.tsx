import { createContext, useContext, useMemo, useState } from 'react'
import { Link, Outlet, useNavigate, useRouterState } from '@tanstack/react-router'
import { useAuth } from '../providers/auth'
import type { Membership, Organization } from '../../shared/types'
import { Logo } from './PublicLayout'
import { Button } from '../../shared/components/ui/button'
import { Icon } from '../../shared/components/ui/icon'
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
    () => (session?.memberships ?? []).filter((m) => m.role === 'admin' || m.role === 'operator'),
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
      <div className="flex min-h-dvh flex-col items-center justify-center gap-4 p-6 text-center">
        <h1>Acceso denegado</h1>
        <p className="text-muted">Tu cuenta no tiene permisos de administración u operación en ninguna organización.</p>
        <Button variant="secondary" onClick={() => navigate({ to: '/events' })}>
          Volver a eventos
        </Button>
      </div>
    )
  }

  const isOperator = active.role === 'operator'
  const org = active.organization
  const roleLabel = isOperator ? 'Operador' : 'Administrador'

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
          <strong>{isActive('/organization/events') || pathname.includes('/events') ? 'Eventos' : 'Resumen'}</strong>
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
