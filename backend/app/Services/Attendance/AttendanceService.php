<?php

namespace App\Services\Attendance;

use App\Exceptions\ConflictException;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Handles idempotent, tenant-verified attendance recording.
 */
final class AttendanceService
{
    public function markPresent(User $actor, Organization $organization, string $eventId, string $registrationId): Registration
    {
        if (! Str::isUuid($eventId) || ! Str::isUuid($registrationId)) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        return DB::transaction(function () use ($actor, $organization, $eventId, $registrationId): Registration {
            $event = Event::query()
                ->where('id', $eventId)
                ->where('organization_id', $organization->id)
                ->first();

            if (! $event) {
                throw new NotFoundHttpException('El evento solicitado no existe en esta organización.');
            }

            $registration = Registration::query()
                ->where('id', $registrationId)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->first();

            if (! $registration) {
                throw new NotFoundHttpException('La reserva solicitada no pertenece a este evento.');
            }

            if ($registration->status !== Registration::STATUS_CONFIRMED) {
                throw new ConflictException(
                    message: 'No se puede registrar asistencia de una reserva cancelada.',
                    slug: 'registration-cancelled',
                    title: 'Registration is cancelled',
                );
            }

            $alreadyRecorded = Attendance::query()
                ->where('registration_id', $registration->id)
                ->exists();

            if (! $alreadyRecorded) {
                Attendance::create([
                    'event_id' => $event->id,
                    'registration_id' => $registration->id,
                    'recorded_by' => $actor->id,
                    'recorded_at' => now(),
                ]);
            }

            return $registration->load(['event.organization', 'participant', 'attendance']);
        });
    }
}
