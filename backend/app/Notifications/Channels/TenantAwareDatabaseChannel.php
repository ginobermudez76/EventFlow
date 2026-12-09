<?php

namespace App\Notifications\Channels;

use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Writes queued database notifications inside an isolated transaction-local RLS context.
 */
class TenantAwareDatabaseChannel extends DatabaseChannel
{
    public function __construct(private readonly PostgresRlsContext $rlsContext) {}

    public function send(mixed $notifiable, Notification $notification): mixed
    {
        $notifiableId = method_exists($notifiable, 'getKey') ? $notifiable->getKey() : null;
        $userId = is_string($notifiableId) ? $notifiableId : null;

        $organizationId = property_exists($notification, 'organizationId') && is_string($notification->organizationId)
            ? $notification->organizationId
            : null;

        return $this->rlsContext->run(
            $userId,
            $organizationId,
            fn () => parent::send($notifiable, $notification),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload(mixed $notifiable, Notification $notification): array
    {
        $payload = parent::buildPayload($notifiable, $notification);

        if (! isset($payload['id']) || ! is_string($payload['id']) || $payload['id'] === '') {
            $payload['id'] = (string) Str::uuid();
        }

        $payload['organization_id'] = property_exists($notification, 'organizationId') && is_string($notification->organizationId)
            ? $notification->organizationId
            : null;

        return $payload;
    }
}
