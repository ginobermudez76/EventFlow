<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\MarkAttendanceRequest;
use App\Http\Resources\AttendanceEntryResource;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Idempotency\IdempotencyService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AttendanceService $attendanceService,
        private readonly IdempotencyService $idempotencyService,
    ) {}

    public function index(Request $request, string $organization, string $event): JsonResponse
    {
        if (! Str::isUuid($event)) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        $eventRecord = Event::query()
            ->where('id', $event)
            ->where('organization_id', $this->tenantContext->organization()->id)
            ->firstOrFail();

        $perPage = min(max((int) $request->integer('per_page', 20), 1), 100);

        $query = Registration::query()
            ->with(['event.organization', 'participant', 'attendance'])
            ->where('event_id', $eventRecord->id)
            ->where('status', Registration::STATUS_CONFIRMED)
            ->orderBy('registered_at');

        match ($request->string('filter')->toString()) {
            'pending' => $query->whereDoesntHave('attendance'),
            'present' => $query->whereHas('attendance'),
            default => null,
        };

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => AttendanceEntryResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(MarkAttendanceRequest $request, string $organization, string $event): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $org = $this->tenantContext->organization();
        $registrationId = $request->input('registration_id');
        $qrToken = $request->input('qr_token');

        return $this->idempotencyService->execute(
            $actor,
            $request,
            function () use ($actor, $org, $event, $registrationId, $qrToken, $request): array {
                $registration = $this->attendanceService->markPresent(
                    $actor,
                    $org,
                    $event,
                    is_string($registrationId) ? $registrationId : null,
                    is_string($qrToken) ? $qrToken : null,
                );

                return [
                    'status' => 200,
                    'body' => [
                        'data' => (new AttendanceEntryResource($registration))->resolve($request),
                    ],
                ];
            },
            required: true,
        );
    }
}
