<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\IdempotencyKey;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RegistrationsApiTest extends TestCase
{
    use RefreshDatabase;

    private function createPublishedEvent(Organization $org, ?int $capacity = 2): Event
    {
        return $this->inTenantContext($org->id, fn (): Event => Event::create([
            'organization_id' => $org->id,
            'title' => 'Workshop PostgreSQL',
            'slug' => 'workshop-postgres-'.Str::random(6),
            'description' => 'Control transaccional y bloqueos.',
            'status' => Event::STATUS_PUBLISHED,
            'modality' => 'in_person',
            'visibility' => 'public',
            'location' => 'Sala 1',
            'timezone' => 'America/Guayaquil',
            'start_at' => now()->addDays(5),
            'end_at' => now()->addDays(5)->addHours(3),
            'registration_opens_at' => now()->subDay(),
            'registration_closes_at' => now()->addDays(4),
            'capacity' => $capacity,
            'confirmed_count' => 0,
            'published_at' => now(),
        ]));
    }

    public function test_reservation_idempotency_duplicate_capacity_and_cancellation(): void
    {
        $org = Organization::create(['name' => 'Org One', 'slug' => 'org-one', 'status' => 'active']);
        $event = $this->createPublishedEvent($org, capacity: 1);

        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $jwt = app(JwtService::class);
        $tokenA = $jwt->issueAccessToken($userA);
        $tokenB = $jwt->issueAccessToken($userB);

        // Missing Idempotency-Key -> 422
        $this->withToken($tokenA)
            ->postJson("/api/v1/events/{$event->id}/registrations")
            ->assertStatus(422);

        // Reserve with Idempotency-Key
        $idemKey = (string) Str::uuid();
        $first = $this->withToken($tokenA)
            ->withHeaders(['Idempotency-Key' => $idemKey])
            ->postJson("/api/v1/events/{$event->id}/registrations")
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'confirmed');

        $regId = $first->json('data.id');
        $this->assertSame(1, $event->fresh()->confirmed_count);

        // Replay same Idempotency-Key -> returns same response without incrementing
        $replay = $this->withToken($tokenA)
            ->withHeaders(['Idempotency-Key' => $idemKey])
            ->postJson("/api/v1/events/{$event->id}/registrations")
            ->assertStatus(201);

        $this->assertSame($regId, $replay->json('data.id'));
        $this->assertSame(1, $event->fresh()->confirmed_count);

        // Duplicate active reservation with new key -> 409
        $this->withToken($tokenA)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson("/api/v1/events/{$event->id}/registrations")
            ->assertStatus(409)
            ->assertJsonPath('type', 'https://api.eventflow.example/problems/duplicate-registration');

        // User B cannot reserve because capacity = 1 is reached -> 409
        $this->withToken($tokenB)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson("/api/v1/events/{$event->id}/registrations")
            ->assertStatus(409)
            ->assertJsonPath('type', 'https://api.eventflow.example/problems/registration-capacity-reached');

        // User B cannot cancel User A's reservation -> 404 (RLS hides non-owned rows)
        $this->withToken($tokenB)
            ->postJson("/api/v1/registrations/{$regId}/cancel")
            ->assertStatus(404);

        // User A cancels -> 200 and frees 1 spot
        $this->withToken($tokenA)
            ->postJson("/api/v1/registrations/{$regId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(0, $event->fresh()->confirmed_count);

        // Repeated cancellation does NOT decrement again
        $this->withToken($tokenA)
            ->postJson("/api/v1/registrations/{$regId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(0, $event->fresh()->confirmed_count);

        // Now User B can reserve the freed spot
        $this->withToken($tokenB)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson("/api/v1/events/{$event->id}/registrations")
            ->assertStatus(201);

        $this->assertSame(1, $event->fresh()->confirmed_count);
    }

    public function test_idempotency_conflict_with_different_payload(): void
    {
        $org = Organization::create(['name' => 'Org Two', 'slug' => 'org-two', 'status' => 'active']);
        $event = $this->createPublishedEvent($org, capacity: 5);

        $user = User::factory()->create();
        $token = app(JwtService::class)->issueAccessToken($user);
        $idemKey = (string) Str::uuid();

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => $idemKey])
            ->postJson("/api/v1/events/{$event->id}/registrations", ['note' => 'a'])
            ->assertStatus(201);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => $idemKey])
            ->postJson("/api/v1/events/{$event->id}/registrations", ['note' => 'b'])
            ->assertStatus(409)
            ->assertJsonPath('type', 'https://api.eventflow.example/problems/idempotency-key-conflict');
    }

    public function test_my_registrations_and_tenant_reservations_isolation(): void
    {
        $orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a-reg', 'status' => 'active']);
        $orgB = Organization::create(['name' => 'Org B', 'slug' => 'org-b-reg', 'status' => 'active']);

        $eventA = $this->createPublishedEvent($orgA, capacity: 10);
        $eventB = $this->createPublishedEvent($orgB, capacity: 10);

        $operatorA = User::factory()->create();
        $participant = User::factory()->create();
        $this->inTenantContext($orgA->id, function () use ($operatorA, $orgA): void {
            Membership::create(['user_id' => $operatorA->id, 'organization_id' => $orgA->id, 'role' => 'operator', 'status' => 'active']);
        });

        $jwt = app(JwtService::class);
        $opToken = $jwt->issueAccessToken($operatorA);
        $partToken = $jwt->issueAccessToken($participant);

        $this->withToken($partToken)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson("/api/v1/events/{$eventA->id}/registrations")
            ->assertStatus(201);

        // Participant sees own registrations
        $this->withToken($partToken)
            ->getJson('/api/v1/me/registrations')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Participant cannot list tenant reservations
        $this->withToken($partToken)
            ->getJson("/api/v1/organizations/{$orgA->id}/events/{$eventA->id}/reservations")
            ->assertStatus(403);

        // Operator A can list Org A event reservations, but not Org B
        $this->withToken($opToken)
            ->getJson("/api/v1/organizations/{$orgA->id}/events/{$eventA->id}/reservations")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($opToken)
            ->getJson("/api/v1/organizations/{$orgA->id}/events/{$eventB->id}/reservations")
            ->assertStatus(404);
    }

    public function test_expired_idempotency_key_can_be_reused(): void
    {
        $org = Organization::create(['name' => 'Org Exp', 'slug' => 'org-exp', 'status' => 'active']);
        $event = $this->createPublishedEvent($org, capacity: 5);

        $user = User::factory()->create();
        $token = app(JwtService::class)->issueAccessToken($user);
        $idemKey = (string) Str::uuid();

        IdempotencyKey::create([
            'user_id' => $user->id,
            'key' => $idemKey,
            'method' => 'POST',
            'path' => "api/v1/events/{$event->id}/registrations",
            'request_hash' => hash('sha256', '[]'),
            'response_status' => 201,
            'response_body' => ['data' => ['id' => (string) Str::uuid()]],
            'expires_at' => now()->subMinute(),
        ]);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => $idemKey])
            ->postJson("/api/v1/events/{$event->id}/registrations")
            ->assertStatus(201);

        $this->assertSame(1, $event->fresh()->confirmed_count);
    }
}
