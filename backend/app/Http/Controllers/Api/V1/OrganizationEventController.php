<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Events\StoreEventRequest;
use App\Http\Requests\Events\UpdateEventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\User;
use App\Services\Auditing\AuditLogger;
use App\Services\Cache\EventFlowCache;
use App\Services\Events\EventLifecycleService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OrganizationEventController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EventLifecycleService $lifecycleService,
        private readonly AuditLogger $auditLogger,
        private readonly EventFlowCache $cache,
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
        $organization = $this->tenantContext->organization();
        /** @var User $actor */
        $actor = $request->user();
        $event = DB::transaction(function () use ($request, $organization, $actor): Event {
            $created = $this->lifecycleService->create($organization, $request->validated());
            $this->auditLogger->record($actor, $organization, 'event.created', $created, after: $created->only(['title', 'status', 'modality', 'visibility', 'capacity']));

            DB::afterCommit(function () use ($organization): void {
                $this->cache->invalidateOrganizationSummary($organization->id);
            });

            return $created;
        });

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
        $before = $record->only(['title', 'status', 'modality', 'visibility', 'capacity', 'start_at', 'end_at']);
        /** @var User $actor */
        $actor = $request->user();
        $updated = DB::transaction(function () use ($record, $request, $actor, $before): Event {
            $updated = $this->lifecycleService->update($record, $request->validated());
            $this->auditLogger->record($actor, $updated->organization, 'event.updated', $updated, before: $before, after: $updated->only(array_keys($before)));

            DB::afterCommit(function () use ($updated): void {
                $this->cache->invalidatePublicCatalog();
                $this->cache->invalidateOrganizationSummary($updated->organization_id);
            });

            return $updated;
        });

        return response()->json([
            'data' => new EventResource($updated),
        ]);
    }

    public function publish(Request $request, string $organization, string $event): JsonResponse
    {
        $record = $this->findTenantEvent($event);
        $updated = DB::transaction(function () use ($record, $request): Event {
            $updated = $this->lifecycleService->publish($record);
            $this->auditLogger->record($request->user(), $updated->organization, 'event.published', $updated, before: ['status' => 'draft'], after: ['status' => $updated->status]);

            DB::afterCommit(function () use ($updated): void {
                $this->cache->invalidatePublicCatalog();
                $this->cache->invalidateOrganizationSummary($updated->organization_id);
            });

            return $updated;
        });

        return response()->json([
            'data' => new EventResource($updated),
        ]);
    }

    public function close(Request $request, string $organization, string $event): JsonResponse
    {
        $record = $this->findTenantEvent($event);
        $updated = DB::transaction(function () use ($record, $request): Event {
            $updated = $this->lifecycleService->close($record);
            $this->auditLogger->record($request->user(), $updated->organization, 'event.closed', $updated, before: ['status' => 'published'], after: ['status' => $updated->status]);

            DB::afterCommit(function () use ($updated): void {
                $this->cache->invalidatePublicCatalog();
                $this->cache->invalidateOrganizationSummary($updated->organization_id);
            });

            return $updated;
        });

        return response()->json([
            'data' => new EventResource($updated),
        ]);
    }

    public function cancel(Request $request, string $organization, string $event): JsonResponse
    {
        $record = $this->findTenantEvent($event);
        $before = ['status' => $record->status];
        $updated = DB::transaction(function () use ($record, $request, $before): Event {
            $updated = $this->lifecycleService->cancel($record);
            $this->auditLogger->record($request->user(), $updated->organization, 'event.cancelled', $updated, before: $before, after: ['status' => $updated->status]);

            DB::afterCommit(function () use ($updated): void {
                $this->cache->invalidatePublicCatalog();
                $this->cache->invalidateOrganizationSummary($updated->organization_id);
            });

            return $updated;
        });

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
