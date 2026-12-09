<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\User;
use App\Services\Auth\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    private function createEvent(Organization $org): Event
    {
        return $this->inTenantContext($org->id, fn (): Event => Event::create([
            'organization_id' => $org->id,
            'title' => 'Evento Asistencia',
            'slug' => 'evento-asistencia-'.Str::random(6),
            'description' => 'Control de asistencia.',
            'status' => Event::STATUS_PUBLISHED,
            'modality' => 'in_person',
            'visibility' => 'public',
            'location' => 'Auditorio',
            'timezone' => 'America/Guayaquil',
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHours(2),
            'capacity' => 20,
            'confirmed_count' => 0,
            'published_at' => now(),
        ]));
    }

    public function test_operator_can_list_and_mark_attendance_idempotently(): void
    {
        $org = Organization::create(['name' => 'Org Att', 'slug' => 'org-att', 'status' => 'active']);
        $event = $this->createEvent($org);

        $operator = User::factory()->create();
        $participant = User::factory()->create();

        $jwt = app(JwtService::class);
        $opToken = $jwt->issueAccessToken($operator);
        $partToken = $jwt->issueAccessToken($participant);

        $reg = $this->inTenantContext($org->id, function () use ($operator, $org, $event, $participant): Registration {
            Membership::create(['user_id' => $operator->id, 'organization_id' => $org->id, 'role' => 'operator', 'status' => 'active']);

            return Registration::create([
                'organization_id' => $org->id,
                'event_id' => $event->id,
                'user_id' => $participant->id,
                'status' => Registration::STATUS_CONFIRMED,
                'registered_at' => now(),
            ]);
        });

        // Participant cannot access attendance endpoints
        $this->withToken($partToken)
            ->getJson("/api/v1/organizations/{$org->id}/events/{$event->id}/attendance")
            ->assertStatus(403);

        // Operator lists pending
        $this->withToken($opToken)
            ->getJson("/api/v1/organizations/{$org->id}/events/{$event->id}/attendance?filter=pending")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attendance', 'pending');

        // Mark present
        $this->withToken($opToken)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson("/api/v1/organizations/{$org->id}/events/{$event->id}/attendance", [
                'registration_id' => $reg->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.attendance', 'present')
            ->assertJsonPath('data.registration.attendance', 'present');

        // Repeat with different Idempotency-Key -> still 1 attendance row
        $this->withToken($opToken)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson("/api/v1/organizations/{$org->id}/events/{$event->id}/attendance", [
                'registration_id' => $reg->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.attendance', 'present');

        $this->assertSame(1, $this->inTenantContext($org->id, fn (): int => Attendance::query()->where('registration_id', $reg->id)->count()));

        // Filter present vs pending
        $this->withToken($opToken)
            ->getJson("/api/v1/organizations/{$org->id}/events/{$event->id}/attendance?filter=present")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($opToken)
            ->getJson("/api/v1/organizations/{$org->id}/events/{$event->id}/attendance?filter=pending")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_cancelled_registration_and_cross_event_cannot_be_marked_present(): void
    {
        $orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a-att', 'status' => 'active']);
        $orgB = Organization::create(['name' => 'Org B', 'slug' => 'org-b-att', 'status' => 'active']);
        $eventA = $this->createEvent($orgA);
        $eventB = $this->createEvent($orgB);

        $adminA = User::factory()->create();
        $participant = User::factory()->create();

        $cancelledReg = $this->inTenantContext($orgA->id, function () use ($adminA, $orgA, $eventA, $participant): Registration {
            Membership::create(['user_id' => $adminA->id, 'organization_id' => $orgA->id, 'role' => 'admin', 'status' => 'active']);

            return Registration::create([
                'organization_id' => $orgA->id,
                'event_id' => $eventA->id,
                'user_id' => $participant->id,
                'status' => Registration::STATUS_CANCELLED,
                'registered_at' => now(),
                'cancelled_at' => now(),
            ]);
        });

        $otherEventReg = $this->inTenantContext($orgB->id, fn (): Registration => Registration::create([
            'organization_id' => $orgB->id,
            'event_id' => $eventB->id,
            'user_id' => $participant->id,
            'status' => Registration::STATUS_CONFIRMED,
            'registered_at' => now(),
        ]));

        $token = app(JwtService::class)->issueAccessToken($adminA);

        // Cancelled registration -> 409
        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson("/api/v1/organizations/{$orgA->id}/events/{$eventA->id}/attendance", [
                'registration_id' => $cancelledReg->id,
            ])
            ->assertStatus(409);

        // Cross-event registration -> 404
        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson("/api/v1/organizations/{$orgA->id}/events/{$eventA->id}/attendance", [
                'registration_id' => $otherEventReg->id,
            ])
            ->assertStatus(404);
    }
}
