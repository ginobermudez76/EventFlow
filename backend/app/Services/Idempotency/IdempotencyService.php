<?php

namespace App\Services\Idempotency;

use App\Exceptions\ConflictException;
use App\Models\IdempotencyKey;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Guarantees idempotent execution of critical mutations via Idempotency-Key.
 */
final class IdempotencyService
{
    /**
     * @param  callable(): array{status: int, body: array<string, mixed>}  $operation
     */
    public function execute(User $user, Request $request, callable $operation, bool $required = true): JsonResponse
    {
        $rawKey = $request->header('Idempotency-Key');

        if (! is_string($rawKey) || trim($rawKey) === '') {
            if ($required) {
                throw ValidationException::withMessages([
                    'Idempotency-Key' => ['El encabezado Idempotency-Key es obligatorio.'],
                ]);
            }

            $result = DB::transaction($operation);

            return response()->json($result['body'], $result['status']);
        }

        $key = trim($rawKey);
        if (! Str::isUuid($key)) {
            throw ValidationException::withMessages([
                'Idempotency-Key' => ['El encabezado Idempotency-Key debe ser un UUIDv4 válido.'],
            ]);
        }

        $method = $request->method();
        $path = $request->path();
        $requestHash = hash('sha256', json_encode($request->all(), JSON_THROW_ON_ERROR));

        $existing = IdempotencyKey::query()
            ->where('user_id', $user->id)
            ->where('key', $key)
            ->where('method', $method)
            ->where('path', $path)
            ->first();

        if ($existing) {
            if ($existing->expires_at->isPast()) {
                $existing->delete();
            } else {
                if ($existing->request_hash !== $requestHash) {
                    throw new ConflictException(
                        message: 'La clave de idempotencia ya fue utilizada con un contenido distinto.',
                        slug: 'idempotency-key-conflict',
                        title: 'Idempotency key conflict',
                    );
                }

                return response()->json($existing->response_body, $existing->response_status);
            }
        }

        try {
            return DB::transaction(function () use ($user, $key, $method, $path, $requestHash, $operation): JsonResponse {
                $result = $operation();

                IdempotencyKey::create([
                    'user_id' => $user->id,
                    'key' => $key,
                    'method' => $method,
                    'path' => $path,
                    'request_hash' => $requestHash,
                    'response_status' => $result['status'],
                    'response_body' => $result['body'],
                    'expires_at' => now()->addHours(24),
                ]);

                return response()->json($result['body'], $result['status']);
            });
        } catch (QueryException $e) {
            $sqlState = $e->errorInfo[0] ?? null;
            if ($sqlState === '23505') {
                $concurrent = IdempotencyKey::query()
                    ->where('user_id', $user->id)
                    ->where('key', $key)
                    ->where('method', $method)
                    ->where('path', $path)
                    ->first();

                if ($concurrent && $concurrent->expires_at->isFuture()) {
                    if ($concurrent->request_hash !== $requestHash) {
                        throw new ConflictException(
                            message: 'La clave de idempotency ya fue utilizada con un contenido distinto.',
                            slug: 'idempotency-key-conflict',
                            title: 'Idempotency key conflict',
                        );
                    }

                    return response()->json($concurrent->response_body, $concurrent->response_status);
                }
            }

            throw $e;
        }
    }
}
