<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RegistrationResource;
use App\Services\Registrations\RegistrationService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WaitlistController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly RegistrationService $registrationService,
    ) {}

    public function promote(Request $request, string $organization, string $event, string $registration): JsonResponse
    {
        $updated = $this->registrationService->promote(
            $this->tenantContext->organization(),
            $request->user(),
            $event,
            $registration,
        );

        return response()->json(['data' => new RegistrationResource($updated)]);
    }
}
