import { apiData } from '../../../shared/api/client'
import type { Organization, OrganizationSummary } from '../../../shared/types'

export function listMyOrganizations(): Promise<Organization[]> {
  return apiData<Organization[]>('/organizations')
}

export function getOrganizationSummary(orgId: string): Promise<OrganizationSummary> {
  return apiData<OrganizationSummary>(`/organizations/${orgId}/summary`)
}
