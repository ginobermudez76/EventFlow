<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\User;
use App\Services\Tenancy\PostgresRlsContext;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Resolves the target organization from an authenticated user's active membership,
 * enforces optional tenant role requirements, and scopes DB queries via PostgresRlsContext.
 */
class ResolveTenantMembership
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PostgresRlsContext $rlsContext,
    ) {}

    /**
     * @throws AuthenticationException
     * @throws AuthorizationException
     */
    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthenticationException('Debes iniciar sesión para realizar esta operación.');
        }

        $orgParam = $request->route('organization');
        $orgId = $orgParam instanceof Organization ? $orgParam->id : (string) $orgParam;

        if (! Str::isUuid($orgId)) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        [$organization, $membership] = $this->rlsContext->run($user->id, null, function () use ($user, $orgId): array {
            $organization = Organization::query()
                ->where('id', $orgId)
                ->where('status', 'active')
                ->first();

            if (! $organization) {
                return [null, null];
            }

            $membership = $user->activeMemberships()
                ->where('organization_id', $organization->id)
                ->first();

            return [$organization, $membership];
        });

        if (! $organization) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        if (! $membership) {
            throw new AuthorizationException('No tienes permisos para operar sobre esta organización.');
        }

        if ($allowedRoles !== [] && ! $membership->hasAnyRole($allowedRoles)) {
            throw new AuthorizationException('Tu rol en la organización no permite realizar esta operación.');
        }

        $this->tenantContext->set($organization, $membership);

        if ($request->routeIs('organizations.summary')) {
            return $next($request);
        }

        return $this->rlsContext->run($user->id, $organization->id, fn (): Response => $next($request));
    }
}
