<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreMembershipRequest;
use App\Http\Requests\Organizations\UpdateMembershipRequest;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\EventFlowNotification;
use App\Services\Auditing\AuditLogger;
use App\Services\Cache\EventFlowCache;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OrganizationMembershipController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly EventFlowCache $cache,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $memberships = Membership::query()
            ->with('user')
            ->where('organization_id', $this->tenantContext->organization()->id)
            ->orderBy('created_at')
            ->paginate(min(max((int) $request->integer('per_page', 20), 1), 100));

        return response()->json([
            'data' => $memberships->getCollection()->map(fn (Membership $membership): array => $this->resource($membership)),
            'meta' => [
                'current_page' => $memberships->currentPage(),
                'last_page' => $memberships->lastPage(),
                'per_page' => $memberships->perPage(),
                'total' => $memberships->total(),
            ],
        ]);
    }

    public function store(StoreMembershipRequest $request): JsonResponse
    {
        $organization = $this->tenantContext->organization();
        $actor = $request->user();
        $actorMembership = $this->tenantContext->membership();
        $email = mb_strtolower($request->string('email')->toString());
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            throw new NotFoundHttpException('La cuenta debe registrarse antes de poder añadirla a la organización.');
        }

        $role = $request->string('role')->toString();
        if ($role === Membership::ROLE_ADMIN && $actorMembership->role !== Membership::ROLE_OWNER) {
            throw new AuthorizationException('Solo el propietario puede asignar el rol de administrador.');
        }

        $membership = DB::transaction(function () use ($actor, $organization, $user, $role): Membership {
            $membership = Membership::query()
                ->where('organization_id', $organization->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($membership?->status === 'active') {
                throw new ConflictException(
                    message: 'Esta cuenta ya pertenece a la organización.',
                    slug: 'membership-already-active',
                    title: 'Membership already active',
                );
            }

            if ($membership) {
                $before = ['role' => $membership->role, 'status' => $membership->status];
                $membership->update(['role' => $role, 'status' => 'active']);
            } else {
                $membership = Membership::create([
                    'user_id' => $user->id,
                    'organization_id' => $organization->id,
                    'role' => $role,
                    'status' => 'active',
                ]);
                $before = null;
            }

            $this->auditLogger->record(
                $actor,
                $organization,
                'membership.activated',
                $membership,
                before: $before,
                after: ['role' => $role, 'status' => 'active'],
            );

            DB::afterCommit(function () use ($user, $organization): void {
                $this->cache->invalidateOrganizationSummary($organization->id);
                $user->notify(new EventFlowNotification(
                    kind: 'membership.activated',
                    title: 'Te añadieron a una organización',
                    message: "Ahora formas parte de {$organization->name} en EventFlow.",
                    url: rtrim((string) config('eventflow.frontend_url'), '/').'/organization',
                    organizationId: $organization->id,
                ));
            });

            return $membership->load('user');
        });

        return response()->json(['data' => $this->resource($membership)], 201);
    }

    public function update(UpdateMembershipRequest $request, string $organization, string $membership): JsonResponse
    {
        $org = $this->tenantContext->organization();
        $actor = $request->user();
        $actorMembership = $this->tenantContext->membership();

        $updated = DB::transaction(function () use ($request, $org, $actor, $actorMembership, $membership): Membership {
            $record = Membership::query()
                ->whereKey($membership)
                ->where('organization_id', $org->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->role === Membership::ROLE_OWNER && $actorMembership->role !== Membership::ROLE_OWNER) {
                throw new AuthorizationException('Solo el propietario puede administrar al propietario de la organización.');
            }

            if ($actor->id === $record->user_id && $record->role === Membership::ROLE_OWNER) {
                throw new ConflictException(
                    message: 'No puedes cambiar tu propio rol de propietario desde esta operación.',
                    slug: 'owner-self-change-forbidden',
                    title: 'Owner self-change forbidden',
                );
            }

            $values = $request->validated();
            if (($values['role'] ?? null) === Membership::ROLE_ADMIN && $actorMembership->role !== Membership::ROLE_OWNER) {
                throw new AuthorizationException('Solo el propietario puede asignar el rol de administrador.');
            }

            $activeOwnerCount = Membership::query()
                ->where('organization_id', $org->id)
                ->where('role', Membership::ROLE_OWNER)
                ->where('status', 'active')
                ->count();

            if ($record->role === Membership::ROLE_OWNER
                && $activeOwnerCount <= 1
                && (($values['role'] ?? Membership::ROLE_OWNER) !== Membership::ROLE_OWNER || ($values['status'] ?? 'active') !== 'active')) {
                throw new ConflictException(
                    message: 'La organización debe conservar al menos un propietario activo.',
                    slug: 'organization-requires-owner',
                    title: 'Organization requires an owner',
                );
            }

            $before = ['role' => $record->role, 'status' => $record->status];
            $record->update($values);
            $this->auditLogger->record(
                $actor,
                $org,
                'membership.updated',
                $record,
                before: $before,
                after: ['role' => $record->role, 'status' => $record->status],
            );

            DB::afterCommit(function () use ($org): void {
                $this->cache->invalidateOrganizationSummary($org->id);
            });

            return $record->load('user');
        });

        return response()->json(['data' => $this->resource($updated)]);
    }

    public function destroy(Request $request, string $organization, string $membership): JsonResponse
    {
        $org = $this->tenantContext->organization();
        $actor = $request->user();
        $actorMembership = $this->tenantContext->membership();

        $updated = DB::transaction(function () use ($org, $actor, $actorMembership, $membership): Membership {
            $record = Membership::query()
                ->whereKey($membership)
                ->where('organization_id', $org->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->role === Membership::ROLE_OWNER && $actorMembership->role !== Membership::ROLE_OWNER) {
                throw new AuthorizationException('Solo el propietario puede suspender al propietario de la organización.');
            }

            if ($record->role === Membership::ROLE_OWNER
                && Membership::query()->where('organization_id', $org->id)->where('role', Membership::ROLE_OWNER)->where('status', 'active')->count() <= 1) {
                throw new ConflictException(
                    message: 'La organización debe conservar al menos un propietario activo.',
                    slug: 'organization-requires-owner',
                    title: 'Organization requires an owner',
                );
            }

            $before = ['role' => $record->role, 'status' => $record->status];
            $record->update(['status' => 'suspended']);
            $this->auditLogger->record(
                $actor,
                $org,
                'membership.suspended',
                $record,
                before: $before,
                after: ['role' => $record->role, 'status' => $record->status],
            );

            DB::afterCommit(function () use ($org): void {
                $this->cache->invalidateOrganizationSummary($org->id);
            });

            return $record->load('user');
        });

        return response()->json(['data' => $this->resource($updated)]);
    }

    /** @return array<string, mixed> */
    private function resource(Membership $membership): array
    {
        return [
            'id' => $membership->id,
            'user' => $membership->user ? [
                'id' => $membership->user->id,
                'name' => $membership->user->name,
                'email' => $membership->user->email,
            ] : null,
            'role' => $membership->role,
            'status' => $membership->status,
            'created_at' => $membership->created_at?->toIso8601String(),
        ];
    }
}
