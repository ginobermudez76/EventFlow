<?php

namespace App\Http\Resources;

use App\Models\Registration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Registration
 */
class RegistrationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => new EventResource($this->event),
            'participant' => new UserResource($this->participant),
            'status' => $this->status,
            'waitlist_position' => $this->waitlist_position,
            'attendance' => $this->relationLoaded('attendance')
                ? ($this->attendance !== null ? 'present' : 'pending')
                : ($this->attendance()->exists() ? 'present' : 'pending'),
            'registered_at' => $this->registered_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
        ];
    }
}
