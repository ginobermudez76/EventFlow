import { useState } from 'react'
import { createFileRoute } from '@tanstack/react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useAdminOrg } from '../../../app/layouts/AdminLayout'
import { useAuth } from '../../../app/providers/auth'
import { apiData, apiRequest } from '../../../shared/api/client'
import type { Paginated } from '../../../shared/types'
import { PageHeading } from '../../../shared/components/ui/heading'
import { Button } from '../../../shared/components/ui/button'
import { useToast } from '../../../shared/components/ui/toast'
import { LoadingRows, ErrorState, EmptyState } from '../../../shared/components/ui/states'

export const Route = createFileRoute('/_admin/organization/members')({ component: OrganizationMembersPage })

interface Member {
  id: string
  user: { id: string; name: string; email: string } | null
  role: 'owner' | 'admin' | 'operator' | 'participant'
  status: 'active' | 'suspended'
  created_at: string | null
}

function OrganizationMembersPage() {
  const { membership } = useAdminOrg()
  const { session } = useAuth()
  const { notify } = useToast()
  const client = useQueryClient()
  const [email, setEmail] = useState('')
  const [role, setRole] = useState<'admin' | 'operator'>('operator')
  const orgId = membership.organization.id
  const canAssignAdmin = membership.role === 'owner'
  const members = useQuery({ queryKey: ['organizations', orgId, 'members'], queryFn: () => apiRequest<Paginated<Member>>(`/organizations/${orgId}/memberships`) })
  const refresh = () => client.invalidateQueries({ queryKey: ['organizations', orgId, 'members'] })
  const add = useMutation({
    mutationFn: () => apiData<Member>(`/organizations/${orgId}/memberships`, { method: 'POST', token: session!.token, body: { email: email.trim(), role } }),
    onSuccess: () => { setEmail(''); notify('Miembro añadido'); void refresh() },
    onError: (error) => notify(error instanceof Error ? error.message : 'No se pudo añadir la cuenta.'),
  })
  const update = useMutation({
    mutationFn: ({ id, values }: { id: string; values: { role?: string; status?: string } }) => apiData<Member>(`/organizations/${orgId}/memberships/${id}`, { method: 'PATCH', token: session!.token, body: values }),
    onSuccess: () => { notify('Membresía actualizada'); void refresh() },
    onError: (error) => notify(error instanceof Error ? error.message : 'No se pudo actualizar la membresía.'),
  })
  const suspend = useMutation({
    mutationFn: (id: string) => apiData<Member>(`/organizations/${orgId}/memberships/${id}`, { method: 'DELETE', token: session!.token }),
    onSuccess: () => { notify('Acceso suspendido'); void refresh() },
    onError: (error) => notify(error instanceof Error ? error.message : 'No se pudo suspender el acceso.'),
  })

  return <>
    <PageHeading title="Miembros" sub={`Administra los accesos de ${membership.organization.name}`} />
    <form className="surface mb-6 grid gap-3 p-5 sm:grid-cols-[1fr_12rem_auto]" onSubmit={(e) => { e.preventDefault(); add.mutate() }}>
      <label className="grid gap-1 text-sm font-medium">Correo de cuenta registrada<input required type="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder="persona@ejemplo.com" /></label>
      <label className="grid gap-1 text-sm font-medium">Rol<select value={role} onChange={(e) => setRole(e.target.value as typeof role)}><option value="operator">Operador</option>{canAssignAdmin && <option value="admin">Administrador</option>}</select></label>
      <div className="flex items-end"><Button type="submit" disabled={add.isPending || !email.trim()}>{add.isPending ? 'Añadiendo…' : 'Añadir miembro'}</Button></div>
      <p className="text-sm text-muted sm:col-span-3">La persona debe tener una cuenta EventFlow. Los administradores pueden asignar operadores; solo el propietario puede asignar administradores.</p>
    </form>
    <div className="surface">
      {members.isLoading && <LoadingRows />}
      {members.isError && <div className="p-5"><ErrorState message="No pudimos cargar los miembros." onRetry={() => void members.refetch()} /></div>}
      {!members.isLoading && !members.isError && (members.data?.data.length ?? 0) === 0 && <EmptyState message="Aún no hay miembros." />}
      {!members.isLoading && !members.isError && <div className="people"><div className="table-head"><span>Persona</span><span>Rol</span><span>Estado</span><span>Acciones</span></div>{members.data?.data.map((member) => <div className="table-row" key={member.id}><div><strong>{member.user?.name ?? 'Cuenta eliminada'}</strong><p className="text-sm text-muted">{member.user?.email}</p></div><select aria-label={`Rol de ${member.user?.name}`} value={member.role} disabled={member.role === 'owner' || (member.role === 'admin' && !canAssignAdmin) || update.isPending} onChange={(e) => update.mutate({ id: member.id, values: { role: e.target.value } })}><option value="owner">Propietario</option><option value="admin">Administrador</option><option value="operator">Operador</option><option value="participant">Participante</option></select><span>{member.status === 'active' ? 'Activo' : 'Suspendido'}</span><Button variant="secondary" disabled={member.role === 'owner' || suspend.isPending} onClick={() => member.status === 'active' ? suspend.mutate(member.id) : update.mutate({ id: member.id, values: { status: 'active' } })}>{member.status === 'active' ? 'Suspender' : 'Reactivar'}</Button></div>)}</div>}
    </div>
  </>
}
