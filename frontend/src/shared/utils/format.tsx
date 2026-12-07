const formatter = new Intl.DateTimeFormat('es-EC', {
  day: 'numeric',
  month: 'long',
  year: 'numeric',
  timeZone: 'America/Guayaquil',
})

const shortFormatter = new Intl.DateTimeFormat('es-EC', {
  day: 'numeric',
  month: 'short',
  timeZone: 'America/Guayaquil',
})

const timeFormatter = new Intl.DateTimeFormat('es-EC', {
  hour: '2-digit',
  minute: '2-digit',
  hour12: false,
  timeZone: 'America/Guayaquil',
})

const monthFormatter = new Intl.DateTimeFormat('es-EC', { month: 'short', timeZone: 'America/Guayaquil' })
const dayFormatter = new Intl.DateTimeFormat('es-EC', { day: '2-digit', timeZone: 'America/Guayaquil' })

export function formatEventDate(iso: string, timezone?: string): string {
  return new Intl.DateTimeFormat('es-EC', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: timezone || 'America/Guayaquil',
  }).format(new Date(iso))
}

export function formatDateTime(iso: string): string {
  return `${formatter.format(new Date(iso))} · ${timeFormatter.format(new Date(iso))}`
}

export function formatTimeRange(start: string, end: string, timezone?: string): string {
  const tz = timezone || 'America/Guayaquil'
  const s = new Intl.DateTimeFormat('es-EC', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: tz }).format(new Date(start))
  const e = new Intl.DateTimeFormat('es-EC', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: tz }).format(new Date(end))
  return `${s}–${e}`
}

export function formatShortDate(iso: string): string {
  return shortFormatter.format(new Date(iso))
}

export function DateBlock({ iso }: { iso: string }) {
  const d = new Date(iso)
  return (
    <div className="date">
      <span>{monthFormatter.format(d).replace('.', '').toUpperCase()}</span>
      <strong>{dayFormatter.format(d)}</strong>
    </div>
  )
}
