<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Builds RFC 9457 Problem Details JSON responses (`application/problem+json`).
 */
final class ProblemDetailsResponse
{
    /**
     * @param  array<string, list<string>>|null  $errors
     * @param  array<string, string>  $headers
     */
    public static function make(
        Request $request,
        int $status,
        string $type,
        string $title,
        string $detail,
        ?array $errors = null,
        array $headers = [],
    ): JsonResponse {
        $correlationId = $request->attributes->get('correlation_id');
        if (! is_string($correlationId) || $correlationId === '') {
            $correlationId = (string) Str::uuid();
        }

        $payload = [
            'type' => $type,
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => $request->getRequestUri(),
            'correlation_id' => $correlationId,
        ];

        if ($errors !== null && $errors !== []) {
            $payload['errors'] = $errors;
        }

        return response()
            ->json($payload, $status, array_merge($headers, [
                'Content-Type' => 'application/problem+json',
                'X-Correlation-Id' => $correlationId,
            ]));
    }
}
