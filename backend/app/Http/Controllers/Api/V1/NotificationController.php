<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class NotificationController extends Controller
{
    public function __construct(private readonly PostgresRlsContext $rlsContext) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $notifications = $this->rlsContext->run(
            $user->id,
            null,
            fn () => $user->notifications()
                ->latest()
                ->paginate(min(max((int) $request->integer('per_page', 20), 1), 100)),
        );

        return response()->json([
            'data' => $notifications->getCollection()->map(fn ($notification): array => [
                'id' => $notification->id,
                'data' => $notification->data,
                'read_at' => $notification->read_at?->toIso8601String(),
                'created_at' => $notification->created_at?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
            ],
        ]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $user = $request->user();

        $payload = $this->rlsContext->run($user->id, null, function () use ($user, $notification): array {
            $record = $user->notifications()->whereKey($notification)->first();
            if (! $record) {
                throw new NotFoundHttpException('La notificación solicitada no existe.');
            }

            $record->markAsRead();

            return [
                'id' => $record->id,
                'read_at' => $record->fresh()->read_at?->toIso8601String(),
            ];
        });

        return response()->json(['data' => $payload]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->rlsContext->run(
            $user->id,
            null,
            fn () => $user->unreadNotifications()->update(['read_at' => now()]),
        );

        return response()->json(['data' => ['updated' => true]]);
    }
}
