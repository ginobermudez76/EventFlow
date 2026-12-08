<?php

namespace App\Services\Registrations;

use App\Exceptions\ConflictException;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Handles transactional reservations and idempotent cancellations with row-level locking.
 */
final class RegistrationService
{
    public function reserve(User $participant, string $eventId): Registration
    {
        if (! Str::isUuid($eventId)) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        return DB::transaction(function () use ($participant, $eventId): Registration {
            $event = Event::query()
                ->where('id', $eventId)
                ->lockForUpdate()
                ->first();

            if (! $event) {
                throw new NotFoundHttpException('El evento solicitado no existe.');
            }

            if ($event->status !== Event::STATUS_PUBLISHED) {
                throw new ConflictException(
                    message: 'El evento no está disponible para recibir reservas.',
                    slug: 'event-not-open',
                    title: 'Event not open for registration',
                );
            }

            $now = now();
            if ($event->registration_opens_at && $now->lt($event->registration_opens_at)) {
                throw new ConflictException(
                    message: 'La ventana de inscripción aún no ha abierto.',
                    slug: 'registration-window-closed',
                    title: 'Registration window closed',
                );
            }

            if ($event->registration_closes_at && $now->gt($event->registration_closes_at)) {
                throw new ConflictException(
                    message: 'La ventana de inscripción ya cerró.',
                    slug: 'registration-window-closed',
                    title: 'Registration window closed',
                );
            }

            $alreadyActive = Registration::query()
                ->where('event_id', $event->id)
                ->where('user_id', $participant->id)
                ->where('status', Registration::STATUS_CONFIRMED)
                ->exists();

            if ($alreadyActive) {
                throw new ConflictException(
                    message: 'Ya tienes una reserva activa para este evento.',
                    slug: 'duplicate-registration',
                    title: 'Duplicate active registration',
                );
            }

            if ($event->capacity !== null && $event->confirmed_count >= $event->capacity) {
                throw new ConflictException(
                    message: 'No hay cupos disponibles para este evento.',
                    slug: 'registration-capacity-reached',
                    title: 'Registration capacity reached',
                );
            }

            $registration = Registration::create([
                'event_id' => $event->id,
                'user_id' => $participant->id,
                'status' => Registration::STATUS_CONFIRMED,
                'registered_at' => $now,
            ]);

            $event->increment('confirmed_count');

            return $registration->load(['event.organization', 'participant', 'attendance']);
        });
    }

    public function cancel(User $actor, string $registrationId): Registration
    {
        if (! Str::isUuid($registrationId)) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        return DB::transaction(function () use ($actor, $registrationId): Registration {
            $registration = Registration::query()
                ->where('id', $registrationId)
                ->lockForUpdate()
                ->first();

            if (! $registration) {
                throw new NotFoundHttpException('La reserva solicitada no existe.');
            }

            if ($registration->user_id !== $actor->id) {
                throw new AuthorizationException('No tienes permisos para cancelar esta reserva.');
            }

            if ($registration->status === Registration::STATUS_CANCELLED) {
                return $registration->load(['event.organization', 'participant', 'attendance']);
            }

            $event = Event::query()
                ->where('id', $registration->event_id)
                ->lockForUpdate()
                ->firstOrFail();

            $registration->status = Registration::STATUS_CANCELLED;
            $registration->cancelled_at = now();
            $registration->save();

            if ($event->confirmed_count > 0) {
                $event->decrement('confirmed_count');
            }

            return $registration->load(['event.organization', 'participant', 'attendance']);
        });
    }
}
