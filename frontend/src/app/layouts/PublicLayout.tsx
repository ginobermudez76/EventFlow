import { useEffect, useState } from 'react'
import { Link, Outlet, useNavigate, useRouterState } from '@tanstack/react-router'
import { useAuth } from '../providers/auth'
import { Button, ButtonLink } from '../../shared/components/ui/button'
import { Icon } from '../../shared/components/ui/icon'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { apiData, apiRequest } from '../../shared/api/client'
import type { EventNotification, Paginated } from '../../shared/types'

export function Logo() {
  return (
    <Link to="/events" className="inline-flex items-center gap-2 text-xl font-bold tracking-tight">
      <span className="rounded-lg bg-primary p-2 text-white">
        <Icon name="calendar" />
      </span>
      EventFlow
    </Link>
  )
}

export function PublicHeader() {
  const { session, signOut } = useAuth()
  const navigate = useNavigate()
  const pathname = useRouterState({ select: (s) => s.location.pathname })
  const [menu, setMenu] = useState(false)
  const [notificationsOpen, setNotificationsOpen] = useState(false)
  const queryClient = useQueryClient()
  const notifications = useQuery({
    queryKey: ['notifications'],
    queryFn: () => apiRequest<Paginated<EventNotification>>('/me/notifications'),
    enabled: !!session && notificationsOpen,
  })
  const markRead = useMutation({
    mutationFn: (id: string) => apiData(`/me/notifications/${id}/read`, { method: 'PATCH' }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['notifications'] }),
  })

  useEffect(() => setMenu(false), [pathname])
  const close = () => setMenu(false)

  return (
    <header className="public-header">
      <div className="wrap">
        <Logo />
        <nav
          className={`public-links ${menu ? 'open' : ''}`}
          aria-label="Navegación principal"
          onKeyDown={(e) => e.key === 'Escape' && close()}
        >
          <Link to="/events" className="nav-event" onClick={close}>
            Eventos
          </Link>
          <div className="account-links">
            {session ? (
              <>
                <Link to="/my/reservations" onClick={close}>
                  Mis reservas
                </Link>
                <div className="relative">
                  <Button variant="secondary" aria-expanded={notificationsOpen} onClick={() => setNotificationsOpen(!notificationsOpen)}>
                    <Icon name="inbox" /> Avisos
                    {(notifications.data?.data ?? []).filter((n) => !n.read_at).length > 0 && <span className="badge">{(notifications.data?.data ?? []).filter((n) => !n.read_at).length}</span>}
                  </Button>
                  {notificationsOpen && <div className="absolute right-0 top-full z-50 mt-2 w-[min(22rem,90vw)] rounded-xl border border-line bg-white p-3 shadow-xl">
                    <strong className="block px-2 py-1">Notificaciones</strong>
                    {notifications.isLoading ? <p className="p-2 text-sm text-muted">Cargando…</p> : (notifications.data?.data ?? []).length === 0 ? <p className="p-2 text-sm text-muted">No tienes notificaciones.</p> : <ul className="max-h-80 overflow-auto">{notifications.data?.data.map((n) => <li key={n.id} className={`border-t border-line p-2 ${n.read_at ? 'opacity-65' : ''}`}><button className="w-full text-left" onClick={() => !n.read_at && markRead.mutate(n.id)}><strong className="block">{n.data.title}</strong><span className="text-sm text-muted">{n.data.message}</span></button></li>)}</ul>}
                  </div>}
                </div>
                <span className="inline-flex items-center gap-2">
                  <span className="avatar">{initials(session.user.name)}</span>
                  {session.user.name}
                </span>
                <Button
                  variant="secondary"
                  onClick={async () => {
                    await signOut()
                    close()
                    navigate({ to: '/events' })
                  }}
                >
                  Cerrar sesión
                </Button>
              </>
            ) : (
              <>
                <Link to="/login" onClick={close}>
                  Iniciar sesión
                </Link>
                <ButtonLink to="/register">
                  Crear cuenta
                </ButtonLink>
              </>
            )}
          </div>
        </nav>
        <button
          className="public-menu btn secondary"
          aria-label="Menú"
          aria-expanded={menu}
          onClick={() => setMenu(!menu)}
        >
          <Icon name="menu" />
        </button>
      </div>
    </header>
  )
}

export function initials(name: string): string {
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0]!.toUpperCase())
    .join('')
}

export function PublicLayout() {
  return (
    <>
      <PublicHeader />
      <main className="wrap public-main">
        <Outlet />
      </main>
    </>
  )
}
