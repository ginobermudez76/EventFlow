<?php

namespace App\Services\Events;

use App\Exceptions\ConflictException;
use App\Exceptions\DomainException;
use App\Models\Event;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Coordinates event creation, updates, and valid state transitions.
 */
final class EventLifecycleService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Organization $organization, array $data): Event
    {
        $slug = $this->uniqueSlug((string) $data['title']);

        $event = Event::create([
            'organization_id' => $organization->id,
            'title' => $data['title'],
            'slug' => $slug,
            'description' => $data['description'],
            'cover_image_url' => $data['cover_image_url'] ?? null,
            'status' => Event::STATUS_DRAFT,
            'modality' => $data['modality'],
            'visibility' => $data['visibility'],
            'location' => $data['location'] ?? null,
            'timezone' => $data['timezone'] ?? 'America/Guayaquil',
            'start_at' => $data['start_at'],
            'end_at' => $data['end_at'],
            'registration_opens_at' => $data['registration_opens_at'] ?? null,
            'registration_closes_at' => $data['registration_closes_at'] ?? null,
            'capacity' => $data['capacity'] ?? null,
            'confirmed_count' => 0,
            'waitlist_enabled' => $data['waitlist_enabled'] ?? false,
        ]);

        return $event->load('organization');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Event $event, array $data): Event
    {
        if ($event->status === Event::STATUS_CANCELLED) {
            throw new ConflictException(
                message: 'No se puede modificar un evento cancelado.',
                slug: 'event-cancelled',
                title: 'Event cancelled',
            );
        }

        $event->fill($data);

        if ($event->end_at <= $event->start_at) {
            throw new DomainException(
                message: 'La fecha de finalización debe ser posterior a la fecha de inicio.',
                slug: 'validation-error',
                problemTitle: 'Validation error',
                status: 422,
                errors: ['end_at' => ['La fecha de finalización debe ser posterior a la fecha de inicio.']],
            );
        }

        if ($event->registration_opens_at && $event->registration_closes_at && $event->registration_closes_at < $event->registration_opens_at) {
            throw new DomainException(
                message: 'El cierre de inscripciones debe ser igual o posterior a la apertura.',
                slug: 'validation-error',
                problemTitle: 'Validation error',
                status: 422,
                errors: ['registration_closes_at' => ['El cierre de inscripciones debe ser igual o posterior a la apertura.']],
            );
        }

        if ($event->capacity !== null && $event->capacity < $event->confirmed_count) {
            throw new ConflictException(
                message: 'La capacidad no puede ser menor a las reservas confirmadas actuales.',
                slug: 'capacity-below-confirmed',
                title: 'Capacity below confirmed count',
            );
        }

        $event->save();

        return $event->load('organization');
    }

    public function publish(Event $event): Event
    {
        if ($event->status !== Event::STATUS_DRAFT) {
            throw new ConflictException(
                message: 'Solo se puede publicar un evento en estado borrador.',
                slug: 'invalid-event-transition',
                title: 'Invalid event state transition',
            );
        }

        $event->status = Event::STATUS_PUBLISHED;
        $event->published_at = now();
        $event->save();

        return $event->load('organization');
    }

    public function close(Event $event): Event
    {
        if ($event->status !== Event::STATUS_PUBLISHED) {
            throw new ConflictException(
                message: 'Solo se pueden cerrar inscripciones de un evento publicado.',
                slug: 'invalid-event-transition',
                title: 'Invalid event state transition',
            );
        }

        $event->status = Event::STATUS_CLOSED;
        $event->save();

        return $event->load('organization');
    }

    public function cancel(Event $event): Event
    {
        if ($event->status === Event::STATUS_CANCELLED) {
            throw new ConflictException(
                message: 'El evento ya se encuentra cancelado.',
                slug: 'invalid-event-transition',
                title: 'Invalid event state transition',
            );
        }

        $event->status = Event::STATUS_CANCELLED;
        $event->cancelled_at = now();
        $event->save();

        return $event->load('organization');
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        if ($base === '') {
            $base = 'evento';
        }

        $slug = $base;
        $counter = 2;
        while ($this->slugExists($slug)) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    private function slugExists(string $slug): bool
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $row = DB::selectOne('SELECT app_event_slug_exists(?) AS exists', [$slug]);

            return (bool) ($row->exists ?? false);
        }

        return Event::query()->where('slug', $slug)->exists();
    }
}
