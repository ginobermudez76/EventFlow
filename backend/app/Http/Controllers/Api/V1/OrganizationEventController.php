<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Events\StoreEventRequest;
use App\Http\Requests\Events\UpdateEventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\Events\EventLifecycleService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OrganizationEventController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EventLifecycleService $lifecycleService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $org = $this->tenantContext->organization();
        $perPage = min(max((int) $request->integer('per_page', 20), 1), 100);

        $query = Event::query()
            ->with('organization')
            ->where('organization_id', $org->id)
            ->orderByDesc('created_at');

        if ($status = $request->string('status')->trim()->toString()) {
            $query->where('status', $status);
        }

        if ($search = $request->string('q')->trim()->toString()) {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$like]);
            });
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => EventResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreEventRequest $request): JsonResponse
    {
        $event = $this->lifecycleService->create(
            $this->tenantContext->organization(),
            $request->validated(),
        );

        return response()->json([
            'data' => new EventResource($event),
        ], 201);
    }

    public function show(string $organization, string $event): JsonResponse
    {
        $record = $this->findTenantEvent($event);

        return response()->json([
            'data' => new EventResource($record),
        ]);
    }

    public function update(UpdateEventRequest $request, string $organization, string $event): JsonResponse
    {
        $record = $this->findTenantEvent($event);
        $updated = $this->lifecycleService->update($record, $request->validated());

        return response()->json([
            'data' => new EventResource($updated),
        ]);
    }

    public function publish(string $organization, string $event): JsonResponse
    {
        $record = $this->findTenantEvent($event);
        $updated = $this->lifecycleService->publish($record);

        return response()->json([
            'data' => new EventResource($updated),
        ]);
    }

    public function close(string $organization, string $event): JsonResponse
    {
        $record = $this->findTenantEvent($event);
        $updated = $this->lifecycleService->close($record);

        return response()->json([
            'data' => new EventResource($updated),
        ]);
    }

    public function cancel(string $organization, string $event): JsonResponse
    {
        $record = $this->findTenantEvent($event);
        $updated = $this->lifecycleService->cancel($record);

        return response()->json([
            'data' => new EventResource($updated),
        ]);
    }

    private function findTenantEvent(string $eventId): Event
    {
        if (! Str::isUuid($eventId)) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        return Event::query()
            ->with('organization')
            ->where('id', $eventId)
            ->where('organization_id', $this->tenantContext->organization()->id)
            ->firstOrFail();
    }
}
