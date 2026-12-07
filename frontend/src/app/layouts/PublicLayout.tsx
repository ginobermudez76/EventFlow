import { useEffect, useState } from 'react'
import { Link, Outlet, useNavigate, useRouterState } from '@tanstack/react-router'
import { useAuth } from '../providers/auth'
import { Button, ButtonLink } from '../../shared/components/ui/button'
import { Icon } from '../../shared/components/ui/icon'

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
