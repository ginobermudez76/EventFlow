import type { ReactNode } from 'react'

export type BadgeTone = 'green' | 'neutral' | 'red' | 'amber' | 'blue'

export function Badge({ children, tone = 'green' }: { children: ReactNode; tone?: BadgeTone }) {
  return (
    <span className={`badge ${tone}`}>
      <span className="size-1.5 rounded-full bg-current" />
      {children}
    </span>
  )
}
