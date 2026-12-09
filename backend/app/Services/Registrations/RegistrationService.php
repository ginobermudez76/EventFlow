<?php

namespace App\Services\Registrations;

use App\Exceptions\ConflictException;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\RegistrationQrToken;
use App\Models\User;
use App\Notifications\EventFlowNotification;
use App\Services\Auditing\AuditLogger;
use App\Services\Cache\EventFlowCache;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Handles transactional reservations, wait-list promotion, and cancellation under PostgreSQL RLS. */
final class RegistrationService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PostgresRlsContext $rlsContext,
        private readonly EventFlowCache $cache,
    ) {}

    public function reserve(User $participant, string $eventId): Registration
    {
        if (! Str::isUuid($eventId)) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        return $this->rlsContext->run($participant->id, null, function () use ($participant, $eventId): Registration {
            $eventOrgId = Event::query()->whereKey($eventId)->value('organization_id');
            if (! is_string($eventOrgId)) {
                throw new NotFoundHttpException('El evento solicitado no existe.');
            }

            $this->rlsContext->applyLocal($participant->id, $eventOrgId);

            $event = Event::query()->whereKey($eventId)->lockForUpdate()->first();
            if (! $event) {
                throw new NotFoundHttpException('El evento solicitado no existe.');
            }

            $this->assertAcceptingReservations($event);

            $alreadyActive = Registration::query()
                ->where('event_id', $event->id)
                ->where('user_id', $participant->id)
                ->whereIn('status', [Registration::STATUS_CONFIRMED, Registration::STATUS_WAITLISTED])
                ->exists();

            if ($alreadyActive) {
                throw new ConflictException(
                    message: 'Ya tienes una reserva activa o estás en lista de espera para este evento.',
                    slug: 'duplicate-registration',
                    title: 'Duplicate active registration',
                );
            }

            $isFull = $event->capacity !== null && $event->confirmed_count >= $event->capacity;
            if ($isFull && ! $event->waitlist_enabled) {
                throw new ConflictException(
                    message: 'No hay cupos disponibles para este evento.',
                    slug: 'registration-capacity-reached',
                    title: 'Registration capacity reached',
                );
            }

            $now = now();
            $position = $isFull
                ? ((int) Registration::query()
                    ->where('event_id', $event->id)
                    ->where('status', Registration::STATUS_WAITLISTED)
                    ->max('waitlist_position')) + 1
                : null;

            $registration = Registration::create([
                'organization_id' => $event->organization_id,
                'event_id' => $event->id,
                'user_id' => $participant->id,
                'status' => $isFull ? Registration::STATUS_WAITLISTED : Registration::STATUS_CONFIRMED,
                'registered_at' => $now,
                'waitlist_position' => $position,
            ]);

            if (! $isFull) {
                $event->increment('confirmed_count');
            }

            $this->auditLogger->record(
                $participant,
                $event->organization,
                $isFull ? 'registration.waitlisted' : 'registration.confirmed',
                $registration,
                after: ['status' => $registration->status, 'waitlist_position' => $position],
            );

            DB::afterCommit(function () use ($participant, $event, $registration, $isFull): void {
                $this->cache->invalidatePublicCatalog();
                $this->cache->invalidateOrganizationSummary($event->organization_id);

                $participant->notify(new EventFlowNotification(
                    kind: $isFull ? 'registration.waitlisted' : 'registration.confirmed',
                    title: $isFull ? 'Te uniste a la lista de espera' : 'Reserva confirmada',
                    message: $isFull
                        ? "Estás en la posición {$registration->waitlist_position} para {$event->title}."
                        : "Tu reserva para {$event->title} quedó confirmada.",
                    url: rtrim((string) config('eventflow.frontend_url'), '/').'/events/'.$event->slug,
                    eventId: $event->id,
                    registrationId: $registration->id,
                    organizationId: $event->organization_id,
                ));
            });

            return $registration->load(['event.organization', 'participant', 'attendance']);
        });
    }

    public function cancel(User $actor, string $registrationId): Registration
    {
        if (! Str::isUuid($registrationId)) {
            throw new NotFoundHttpException('El recurso solicitado no existe o no está disponible.');
        }

        return $this->rlsContext->run($actor->id, null, function () use ($actor, $registrationId): Registration {
            $ownRecord = Registration::query()
                ->whereKey($registrationId)
                ->where('user_id', $actor->id)
                ->first(['id', 'event_id', 'organization_id']);

            if (! $ownRecord) {
                // Under RLS + ADR-007/ADR-008, non-owned registrations are hidden (404).
                throw new NotFoundHttpException('La reserva solicitada no existe.');
            }

            $this->rlsContext->applyLocal($actor->id, $ownRecord->organization_id);

            // All reservation flows acquire locks in event -> registration order.
            $event = Event::query()->whereKey($ownRecord->event_id)->lockForUpdate()->firstOrFail();
            $registration = Registration::query()
                ->whereKey($registrationId)
                ->where('event_id', $event->id)
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();
            if (! $registration) {
                throw new NotFoundHttpException('La reserva solicitada no existe.');
            }

            if ($registration->status === Registration::STATUS_CANCELLED) {
                return $registration->load(['event.organization', 'participant', 'attendance']);
            }

            $previousStatus = $registration->status;
            $registration->status = Registration::STATUS_CANCELLED;
            $registration->cancelled_at = now();
            $registration->waitlist_position = null;
            $registration->save();

            RegistrationQrToken::query()
                ->where('registration_id', $registration->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            if ($previousStatus === Registration::STATUS_CONFIRMED && $event->confirmed_count > 0) {
                $event->decrement('confirmed_count');
            }

            if ($previousStatus === Registration::STATUS_WAITLISTED) {
                $this->normalizeWaitlistPositions($event);
            }

            $this->auditLogger->record(
                $actor,
                $event->organization,
                'registration.cancelled',
                $registration,
                before: ['status' => $previousStatus],
                after: ['status' => Registration::STATUS_CANCELLED],
            );

            DB::afterCommit(function () use ($actor, $event, $registration): void {
                $this->cache->invalidatePublicCatalog();
                $this->cache->invalidateOrganizationSummary($event->organization_id);

                $actor->notify(new EventFlowNotification(
                    kind: 'registration.cancelled',
                    title: 'Reserva cancelada',
                    message: "Cancelaste tu reserva para {$event->title}.",
                    url: rtrim((string) config('eventflow.frontend_url'), '/').'/my/reservations',
                    eventId: $event->id,
                    registrationId: $registration->id,
                    organizationId: $event->organization_id,
                ));
            });

            return $registration->load(['event.organization', 'participant', 'attendance']);
        });
    }

    public function promote(Organization $organization, User $actor, string $eventId, string $registrationId): Registration
    {
        return $this->rlsContext->run($actor->id, $organization->id, function () use ($organization, $actor, $eventId, $registrationId): Registration {
            $event = Event::query()
                ->whereKey($eventId)
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->firstOrFail();

            $registration = Registration::query()
                ->whereKey($registrationId)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($registration->status !== Registration::STATUS_WAITLISTED) {
                throw new ConflictException(
                    message: 'Solo se pueden promover reservas que sigan en lista de espera.',
                    slug: 'registration-not-waitlisted',
                    title: 'Registration is not waitlisted',
                );
            }

            $firstWaiting = Registration::query()
                ->where('event_id', $event->id)
                ->where('status', Registration::STATUS_WAITLISTED)
                ->orderBy('waitlist_position')
                ->orderBy('registered_at')
                ->orderBy('id')
                ->first();

            if ($firstWaiting?->id !== $registration->id) {
                throw new ConflictException(
                    message: 'La promoción debe respetar el orden de llegada de la lista de espera.',
                    slug: 'waitlist-order-conflict',
                    title: 'Wait-list order conflict',
                );
            }

            if ($event->status !== Event::STATUS_PUBLISHED || ($event->capacity !== null && $event->confirmed_count >= $event->capacity)) {
                throw new ConflictException(
                    message: 'No hay un cupo disponible para promover esta reserva.',
                    slug: 'registration-capacity-reached',
                    title: 'Registration capacity reached',
                );
            }

            $previousPosition = $registration->waitlist_position;
            $registration->status = Registration::STATUS_CONFIRMED;
            $registration->waitlist_position = null;
            $registration->promoted_at = now();
            $registration->save();
            $event->increment('confirmed_count');

            $this->normalizeWaitlistPositions($event);

            $this->auditLogger->record(
                $actor,
                $organization,
                'registration.promoted',
                $registration,
                before: ['status' => Registration::STATUS_WAITLISTED, 'waitlist_position' => $previousPosition],
                after: ['status' => Registration::STATUS_CONFIRMED],
            );

            $participant = $registration->participant;
            DB::afterCommit(function () use ($participant, $event, $registration, $organization): void {
                $this->cache->invalidatePublicCatalog();
                $this->cache->invalidateOrganizationSummary($organization->id);

                $participant->notify(new EventFlowNotification(
                    kind: 'registration.promoted',
                    title: 'Tu reserva fue confirmada',
                    message: "Se liberó un cupo y tu reserva para {$event->title} quedó confirmada.",
                    url: rtrim((string) config('eventflow.frontend_url'), '/').'/my/reservations',
                    eventId: $event->id,
                    registrationId: $registration->id,
                    organizationId: $organization->id,
                ));
            });

            return $registration->load(['event.organization', 'participant', 'attendance']);
        });
    }

    private function assertAcceptingReservations(Event $event): void
    {
        if ($event->status !== Event::STATUS_PUBLISHED) {
            throw new ConflictException(
                message: 'El evento no está disponible para recibir reservas.',
                slug: 'event-not-open',
                title: 'Event not open for registration',
            );
        }

        $now = now();
        if (($event->registration_opens_at && $now->lt($event->registration_opens_at))
            || ($event->registration_closes_at && $now->gt($event->registration_closes_at))) {
            throw new ConflictException(
                message: 'El evento no se encuentra dentro de su ventana de inscripción.',
                slug: 'registration-window-closed',
                title: 'Registration window closed',
            );
        }
    }

    private function normalizeWaitlistPositions(Event $event): void
    {
        Registration::query()
            ->where('event_id', $event->id)
            ->where('status', Registration::STATUS_WAITLISTED)
            ->orderBy('registered_at')
            ->orderBy('id')
            ->get()
            ->each(function (Registration $waiting, int $index): void {
                if ($waiting->waitlist_position !== $index + 1) {
                    $waiting->update(['waitlist_position' => $index + 1]);
                }
            });
    }
}
