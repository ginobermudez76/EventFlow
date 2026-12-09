<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\RegistrationQrToken;
use App\Models\User;
use App\Services\Auth\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WaitlistAndQrTest extends TestCase
{
    use RefreshDatabase;

    public function test_waitlisted_participant_is_manually_promoted_after_a_cancellation(): void
    {
        Queue::fake();
        [$organization, $event, $owner, $ownerToken] = $this->eventWithOwner();
        $first = User::factory()->create();
        $waiting = User::factory()->create();
        $jwt = app(JwtService::class);
        $firstToken = $jwt->issueAccessToken($first);
        $waitingToken = $jwt->issueAccessToken($waiting);

        $confirmed = $this->withToken($firstToken)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson("/api/v1/events/{$event->id}/registrations")
            ->assertCreated()
            ->assertJsonPath('data.status', 'confirmed');

        $queued = $this->withToken($waitingToken)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson("/api/v1/events/{$event->id}/registrations")
            ->assertCreated()
            ->assertJsonPath('data.status', 'waitlisted')
            ->assertJsonPath('data.waitlist_position', 1);

        $this->withToken($firstToken)
            ->postJson('/api/v1/registrations/'.$confirmed->json('data.id').'/cancel')
            ->assertOk();
        $this->assertSame(0, $event->fresh()->confirmed_count);

        $promoted = $this->withToken($ownerToken)
            ->postJson("/api/v1/organizations/{$organization->id}/events/{$event->id}/waitlist/{$queued->json('data.id')}/promote")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.waitlist_position', null);

        $this->assertSame($queued->json('data.id'), $promoted->json('data.id'));
        $this->assertSame(1, $event->fresh()->confirmed_count);
    }

    public function test_qr_token_is_stored_as_hash_and_can_check_in_once(): void
    {
        Queue::fake();
        [$organization, $event, $owner, $ownerToken] = $this->eventWithOwner();
        $participant = User::factory()->create();
        $registration = $this->inTenantContext($organization->id, fn (): Registration => Registration::create([
            'organization_id' => $organization->id,
            'event_id' => $event->id,
            'user_id' => $participant->id,
            'status' => Registration::STATUS_CONFIRMED,
            'registered_at' => now(),
        ]));
        $qr = $this->withToken(app(JwtService::class)->issueAccessToken($participant))
            ->postJson("/api/v1/registrations/{$registration->id}/qr")
            ->assertCreated()
            ->assertJsonStructure(['data' => ['token', 'expires_at']]);
        $plainToken = $qr->json('data.token');
        $stored = $this->inTenantContext($organization->id, fn (): RegistrationQrToken => RegistrationQrToken::query()->where('registration_id', $registration->id)->whereNull('revoked_at')->firstOrFail());
        $this->assertNotSame($plainToken, $stored->token_hash);
        $this->assertSame(hash('sha256', $plainToken), $stored->token_hash);

        $this->withToken($ownerToken)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson("/api/v1/organizations/{$organization->id}/events/{$event->id}/attendance", ['qr_token' => $plainToken])
            ->assertOk()
            ->assertJsonPath('data.registration.id', $registration->id)
            ->assertJsonPath('data.attendance', 'present');

        $this->assertSame(1, $this->inTenantContext($organization->id, fn (): int => Attendance::query()->where('registration_id', $registration->id)->count()));
        $this->assertNotNull($this->inTenantContext($organization->id, fn () => $stored->fresh()->used_at));

        $this->withToken($ownerToken)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson("/api/v1/organizations/{$organization->id}/events/{$event->id}/attendance", ['qr_token' => $plainToken])
            ->assertStatus(409);
    }

    /** @return array{Organization, Event, User, string} */
    private function eventWithOwner(): array
    {
        $organization = Organization::create(['name' => 'Community', 'slug' => 'community-'.Str::random(5), 'status' => 'active']);
        $owner = User::factory()->create();
        $event = $this->inTenantContext($organization->id, function () use ($owner, $organization): Event {
            Membership::create([
                'user_id' => $owner->id,
                'organization_id' => $organization->id,
                'role' => Membership::ROLE_OWNER,
                'status' => 'active',
            ]);

            return Event::create([
                'organization_id' => $organization->id,
                'title' => 'Community Meetup',
                'slug' => 'meetup-'.Str::random(8),
                'description' => 'Test event for waitlist and QR flows.',
                'status' => Event::STATUS_PUBLISHED,
                'modality' => 'in_person',
                'visibility' => 'public',
                'location' => 'Quito',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(5),
                'end_at' => now()->addDays(5)->addHours(2),
                'registration_opens_at' => now()->subDay(),
                'registration_closes_at' => now()->addDays(4),
                'capacity' => 1,
                'confirmed_count' => 0,
                'waitlist_enabled' => true,
                'published_at' => now(),
            ]);
        });

        return [$organization, $event, $owner, app(JwtService::class)->issueAccessToken($owner)];
    }
}
