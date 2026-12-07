export const queryKeys = {
  events: {
    all: ['events'] as const,
    catalog: (filters: Record<string, string>) => ['events', 'catalog', filters] as const,
    detail: (slug: string) => ['events', 'detail', slug] as const,
  },
  organizations: {
    mine: ['organizations', 'mine'] as const,
    summary: (orgId: string) => ['organizations', orgId, 'summary'] as const,
    events: (orgId: string, filters: Record<string, string>) =>
      ['organizations', orgId, 'events', filters] as const,
    event: (orgId: string, eventId: string) =>
      ['organizations', orgId, 'events', 'detail', eventId] as const,
    reservations: (orgId: string, eventId: string, filters: Record<string, string>) =>
      ['organizations', orgId, 'events', eventId, 'reservations', filters] as const,
    attendance: (orgId: string, eventId: string, filter: string) =>
      ['organizations', orgId, 'events', eventId, 'attendance', filter] as const,
  },
  registrations: {
    mine: (status: string) => ['registrations', 'mine', status] as const,
  },
} as const
