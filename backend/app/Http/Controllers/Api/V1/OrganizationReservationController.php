<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RegistrationResource;
use App\Models\Event;
use App\Models\Registration;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OrganizationReservationController extends Controller
{
    public function __construct(private readonly TenantContext $tenantContext) {}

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
            ->where('event_id', $eventRecord->id);

        if ($status = $request->string('status')->trim()->toString()) {
            $query->where('status', $status);
        }

        if ($search = $request->string('q')->trim()->toString()) {
            $like = '%'.mb_strtolower($search).'%';
            $query->whereHas('participant', function ($q) use ($like): void {
                $q->whereRaw('LOWER(first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
            });
        }

        match ($request->string('sort')->toString()) {
            'registered_at' => $query->orderBy('registered_at'),
            default => $query->orderByDesc('registered_at'),
        };

        $paginator = $query->paginate($perPage);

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
}
