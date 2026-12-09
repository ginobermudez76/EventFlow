<?php

namespace App\Services\Attendance;

use App\Exceptions\ConflictException;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\RegistrationQrToken;
use App\Models\User;
use App\Notifications\EventFlowNotification;
use App\Services\Auditing\AuditLogger;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Records eligible check-ins with tenant checks and single-use QR verification under PostgreSQL RLS. */
final class AttendanceService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PostgresRlsContext $rlsContext,
    ) {}

    public function markPresent(
        User $actor,
        Organization $organization,
        string $eventId,
        ?string $registrationId = null,
        ?string $qrToken = null,
    ): Registration {
        if (! Str::isUuid($eventId)) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        return $this->rlsContext->run($actor->id, $organization->id, function () use ($actor, $organization, $eventId, $registrationId, $qrToken): Registration {
            $event = Event::query()
                ->whereKey($eventId)
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->first();

            if (! $event) {
                throw new NotFoundHttpException('El evento solicitado no existe en esta organización.');
            }

            $qrRecord = null;
            if (is_string($qrToken) && $qrToken !== '') {
                $qrRecord = RegistrationQrToken::query()
                    ->where('token_hash', hash('sha256', $qrToken))
                    ->where('event_id', $event->id)
                    ->lockForUpdate()
                    ->first();

                if (! $qrRecord || $qrRecord->revoked_at || $qrRecord->used_at || $qrRecord->expires_at->isPast()) {
                    throw new ConflictException(
                        message: 'El código QR no es válido, ya fue utilizado o expiró.',
                        slug: 'invalid-attendance-qr',
                        title: 'Invalid attendance QR',
                    );
                }

                $registrationId = $qrRecord->registration_id;
            }

            if (! is_string($registrationId) || ! Str::isUuid($registrationId)) {
                throw new NotFoundHttpException('La reserva solicitada no existe.');
            }

            $registration = Registration::query()
                ->whereKey($registrationId)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->first();

            if (! $registration) {
                throw new NotFoundHttpException('La reserva solicitada no pertenece a este evento.');
            }

            if ($registration->status !== Registration::STATUS_CONFIRMED) {
                throw new ConflictException(
                    message: 'No se puede registrar asistencia de una reserva cancelada o en espera.',
                    slug: 'registration-not-confirmed',
                    title: 'Registration is not confirmed',
                );
            }

            $attendance = Attendance::query()
                ->where('registration_id', $registration->id)
                ->first();

            if (! $attendance) {
                $attendance = Attendance::create([
                    'organization_id' => $organization->id,
                    'event_id' => $event->id,
                    'registration_id' => $registration->id,
                    'recorded_by' => $actor->id,
                    'recorded_at' => now(),
                ]);

                $this->auditLogger->record(
                    $actor,
                    $organization,
                    'attendance.recorded',
                    $attendance,
                    after: ['registration_id' => $registration->id, 'event_id' => $event->id],
                );

                $participant = $registration->participant;
                DB::afterCommit(function () use ($participant, $event, $registration, $organization): void {
                    $participant->notify(new EventFlowNotification(
                        kind: 'attendance.recorded',
                        title: 'Asistencia registrada',
                        message: "Tu asistencia a {$event->title} quedó registrada.",
                        url: rtrim((string) config('eventflow.frontend_url'), '/').'/my/reservations',
                        eventId: $event->id,
                        registrationId: $registration->id,
                        organizationId: $organization->id,
                    ));
                });
            }

            if ($qrRecord) {
                $qrRecord->update(['used_at' => now()]);
            }

            return $registration->load(['event.organization', 'participant', 'attendance']);
        });
    }
}
