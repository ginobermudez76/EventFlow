<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->integer('per_page', 20), 1), 100);

        $query = Event::query()
            ->with('organization')
            ->where('status', Event::STATUS_PUBLISHED)
            ->where('visibility', 'public');

        if ($search = $request->string('q')->trim()->toString()) {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(location, \'\')) LIKE ?', [$like]);
            });
        }

        if ($modality = $request->string('modality')->trim()->toString()) {
            $query->where('modality', $modality);
        }

        match ($request->string('sort')->toString()) {
            '-start_at' => $query->orderByDesc('start_at'),
            'title' => $query->orderBy('title'),
            default => $query->orderBy('start_at'),
        };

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

    public function show(string $slug): JsonResponse
    {
        $event = Event::query()
            ->with('organization')
            ->where('slug', $slug)
            ->where('status', Event::STATUS_PUBLISHED)
            ->whereIn('visibility', ['public', 'unlisted'])
            ->firstOrFail();

        return response()->json([
            'data' => new EventResource($event),
        ]);
    }
}
