<?php

namespace App\Services\Auditing;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;

class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        ?User $actor,
        ?Organization $organization,
        string $action,
        Model $subject,
        ?array $before = null,
        ?array $after = null,
    ): AuditLog {
        $correlationId = Context::get('correlation_id');

        return AuditLog::create([
            'organization_id' => $organization?->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'before' => $before,
            'after' => $after,
            'correlation_id' => is_string($correlationId) ? $correlationId : null,
        ]);
    }
}
