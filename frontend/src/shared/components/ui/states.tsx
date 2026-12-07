import type { ReactNode } from 'react'
import { Button, ButtonLink } from './button'
import { Icon } from './icon'

export function EmptyState({
  message,
  actionLabel,
  onAction,
  actionTo,
}: {
  message: string
  actionLabel?: string
  onAction?: () => void
  actionTo?: '/events' | '/login' | '/organization/events/new'
}) {
  return (
    <div className="surface my-4 p-8 text-center">
      <p className="mb-4">{message}</p>
      {actionLabel &&
        (actionTo ? (
          <ButtonLink to={actionTo} variant="secondary">
            {actionLabel}
          </ButtonLink>
        ) : (
          <Button variant="secondary" onClick={onAction}>
            {actionLabel}
          </Button>
        ))}
    </div>
  )
}

export function ErrorState({ message, onRetry }: { message: string; onRetry?: () => void }) {
  return (
    <div className="surface my-4 p-8 text-center" role="alert">
      <p className="mb-4">{message}</p>
      {onRetry && (
        <Button variant="secondary" onClick={onRetry}>
          Reintentar
        </Button>
      )}
    </div>
  )
}

export function LoadingRows({ rows = 4 }: { rows?: number }) {
  return (
    <div className="surface p-5" aria-busy="true" aria-label="Cargando">
      {Array.from({ length: rows }).map((_, i) => (
        <div key={i} className="skeleton mb-3 h-14 w-full" />
      ))}
    </div>
  )
}

export function LoadingCards({ count = 3 }: { count?: number }) {
  return (
    <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3" aria-busy="true" aria-label="Cargando">
      {Array.from({ length: count }).map((_, i) => (
        <div key={i} className="surface overflow-hidden">
          <div className="skeleton aspect-[2/1] rounded-none" />
          <div className="p-5">
            <div className="skeleton h-5 w-2/3" />
            <div className="skeleton mt-3 h-4 w-1/2" />
            <div className="skeleton mt-3 h-4 w-full" />
          </div>
        </div>
      ))}
    </div>
  )
}

export function Meta({ icon, children }: { icon: string; children: ReactNode }) {
  return (
    <div className="flex items-center gap-2 text-muted">
      <span className="text-primary">
        <Icon name={icon} />
      </span>
      {children}
    </div>
  )
}
