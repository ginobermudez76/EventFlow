<?php

namespace App\Services\QrCodes;

use App\Exceptions\ConflictException;
use App\Models\Event;
use App\Models\Registration;
use App\Models\RegistrationQrToken;
use App\Models\User;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class RegistrationQrCodeService
{
    public function __construct(private readonly PostgresRlsContext $rlsContext) {}

    /** @return array{token: string, expires_at: string} */
    public function issue(User $participant, string $registrationId): array
    {
        if (! Str::isUuid($registrationId)) {
            throw new NotFoundHttpException('La reserva no existe.');
        }

        return $this->rlsContext->run($participant->id, null, function () use ($participant, $registrationId): array {
            $ownRecord = Registration::query()
                ->whereKey($registrationId)
                ->where('user_id', $participant->id)
                ->first(['id', 'event_id', 'organization_id']);

            if (! $ownRecord) {
                throw new NotFoundHttpException('La reserva no existe.');
            }

            $this->rlsContext->applyLocal($participant->id, $ownRecord->organization_id);

            // Match check-in and cancellation lock order: event first, then reservation.
            $event = Event::query()->whereKey($ownRecord->event_id)->lockForUpdate()->first();
            if (! $event) {
                throw new NotFoundHttpException('El evento asociado no existe.');
            }

            $registration = Registration::query()
                ->whereKey($registrationId)
                ->where('event_id', $event->id)
                ->where('user_id', $participant->id)
                ->lockForUpdate()
                ->first();

            if (! $registration) {
                throw new NotFoundHttpException('La reserva no existe.');
            }

            if ($registration->status !== Registration::STATUS_CONFIRMED || $event->status !== Event::STATUS_PUBLISHED) {
                throw new ConflictException(
                    message: 'Solo puedes generar un QR para una reserva confirmada de un evento publicado.',
                    slug: 'qr-registration-unavailable',
                    title: 'Registration QR unavailable',
                );
            }

            if ($event->end_at->isPast()) {
                throw new ConflictException(
                    message: 'El evento ya finalizó y no admite códigos de asistencia.',
                    slug: 'event-already-ended',
                    title: 'Event already ended',
                );
            }

            RegistrationQrToken::query()
                ->where('registration_id', $registration->id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $expiresAt = $event->end_at->copy()->addHours(12);

            RegistrationQrToken::create([
                'organization_id' => $event->organization_id,
                'registration_id' => $registration->id,
                'event_id' => $registration->event_id,
                'issued_to' => $participant->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => $expiresAt,
            ]);

            return [
                'token' => $token,
                'expires_at' => $expiresAt->toIso8601String(),
            ];
        });
    }
}
