<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\Cache\EventFlowCache;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PublicEventController extends Controller
{
    public function __construct(
        private readonly EventFlowCache $cache,
        private readonly PostgresRlsContext $rlsContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->integer('per_page', 20), 1), 100);
        $page = max((int) $request->integer('page', 1), 1);
        $search = $request->string('q')->trim()->toString();
        $modality = $request->string('modality')->trim()->toString();
        $sort = $request->string('sort')->toString();

        $normalized = [
            'page' => $page,
            'per_page' => $perPage,
            'q' => mb_strtolower($search),
            'modality' => $modality,
            'sort' => $sort !== '' ? $sort : 'start_at',
        ];

        $payload = $this->cache->rememberPublicCatalog(
            $normalized,
            fn (): array => $this->rlsContext->run(null, null, function () use ($perPage, $search, $modality, $sort, $request): array {
                $query = Event::query()
                    ->with('organization')
                    ->where('status', Event::STATUS_PUBLISHED)
                    ->where('visibility', 'public');

                if ($search !== '') {
                    $like = '%'.mb_strtolower($search).'%';
                    $query->where(function ($q) use ($like): void {
                        $q->whereRaw('LOWER(title) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(description) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(location, \'\')) LIKE ?', [$like]);
                    });
                }

                if ($modality !== '') {
                    $query->where('modality', $modality);
                }

                match ($sort) {
                    '-start_at' => $query->orderByDesc('start_at'),
                    'title' => $query->orderBy('title'),
                    default => $query->orderBy('start_at'),
                };

                $paginator = $query->paginate($perPage);

                return [
                    'data' => EventResource::collection($paginator->items())->resolve($request),
                    'meta' => [
                        'current_page' => $paginator->currentPage(),
                        'last_page' => $paginator->lastPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                    ],
                ];
            }),
        );

        return response()->json($payload);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $data = $this->cache->rememberPublicEventBySlug(
            $slug,
            fn (): ?array => $this->rlsContext->run(null, null, function () use ($slug, $request): ?array {
                $event = Event::query()
                    ->with('organization')
                    ->where('slug', $slug)
                    ->where('status', Event::STATUS_PUBLISHED)
                    ->whereIn('visibility', ['public', 'unlisted'])
                    ->first();

                return $event ? (new EventResource($event))->resolve($request) : null;
            }),
        );

        if ($data === null) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        return response()->json([
            'data' => $data,
        ]);
    }
}
