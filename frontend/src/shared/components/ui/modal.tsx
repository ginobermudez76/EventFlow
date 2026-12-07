import { useEffect, useRef, type ReactNode } from 'react'

export function Modal({
  title,
  children,
  onClose,
  wide = false,
}: {
  title: string
  children: ReactNode
  onClose: () => void
  wide?: boolean
}) {
  const ref = useRef<HTMLElement>(null)

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose()
    }
    document.addEventListener('keydown', onKey)
    ref.current?.querySelector<HTMLElement>('button, [href], input, select, textarea')?.focus()
    return () => document.removeEventListener('keydown', onKey)
  }, [onClose])

  return (
    <div className="overlay" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <section
        ref={ref}
        role="dialog"
        aria-modal="true"
        aria-label={title}
        className={`surface w-full ${wide ? 'max-w-[640px]' : 'max-w-[480px]'} p-6`}
      >
        <div className="flex items-center justify-between gap-3">
          <h2>{title}</h2>
          <button type="button" className="btn secondary" aria-label="Cerrar" onClick={onClose}>
            ×
          </button>
        </div>
        {children}
      </section>
    </div>
  )
}
