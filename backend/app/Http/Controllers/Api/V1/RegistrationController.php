<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RegistrationResource;
use App\Models\Registration;
use App\Models\User;
use App\Services\Idempotency\IdempotencyService;
use App\Services\QrCodes\RegistrationQrCodeService;
use App\Services\Registrations\RegistrationService;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegistrationController extends Controller
{
    public function __construct(
        private readonly RegistrationService $registrationService,
        private readonly IdempotencyService $idempotencyService,
        private readonly RegistrationQrCodeService $qrCodeService,
        private readonly PostgresRlsContext $rlsContext,
    ) {}

    public function myRegistrations(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(max((int) $request->integer('per_page', 20), 1), 100);

        $paginator = $this->rlsContext->run($user->id, null, function () use ($user, $request, $perPage) {
            $query = Registration::query()
                ->with(['event.organization', 'participant', 'attendance'])
                ->where('user_id', $user->id)
                ->orderByDesc('registered_at');

            if ($status = $request->string('status')->trim()->toString()) {
                $query->where('status', $status);
            }

            return $query->paginate($perPage);
        });

        return response()->json([
            'data' => RegistrationResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request, string $event): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->idempotencyService->execute(
            $user,
            $request,
            function () use ($user, $event, $request): array {
                $registration = $this->registrationService->reserve($user, $event);

                return [
                    'status' => 201,
                    'body' => [
                        'data' => (new RegistrationResource($registration))->resolve($request),
                    ],
                ];
            },
            required: true,
        );
    }

    public function cancel(Request $request, string $registration): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->idempotencyService->execute(
            $user,
            $request,
            function () use ($user, $registration, $request): array {
                $updated = $this->registrationService->cancel($user, $registration);

                return [
                    'status' => 200,
                    'body' => [
                        'data' => (new RegistrationResource($updated))->resolve($request),
                    ],
                ];
            },
            required: false,
        );
    }

    public function qr(Request $request, string $registration): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $qr = $this->qrCodeService->issue($user, $registration);

        return response()->json(['data' => $qr], 201);
    }
}
