<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventsApiTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgWithAdmin(): array
    {
        $org = Organization::create(['name' => 'Tech Org', 'slug' => 'tech-org', 'status' => 'active']);
        $admin = User::factory()->create();
        $this->inTenantContext($org->id, function () use ($admin, $org): void {
            Membership::create(['user_id' => $admin->id, 'organization_id' => $org->id, 'role' => 'admin', 'status' => 'active']);
        });
        $token = app(JwtService::class)->issueAccessToken($admin);

        return [$org, $admin, $token];
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Conferencia Laravel',
            'description' => 'Charlas y talleres sobre arquitectura backend.',
            'modality' => 'in_person',
            'visibility' => 'public',
            'location' => 'Auditorio Central',
            'start_at' => now()->addDays(10)->toIso8601String(),
            'end_at' => now()->addDays(10)->addHours(4)->toIso8601String(),
            'registration_opens_at' => now()->subDay()->toIso8601String(),
            'registration_closes_at' => now()->addDays(9)->toIso8601String(),
            'capacity' => 50,
        ], $overrides);
    }

    public function test_admin_can_create_update_and_transition_event(): void
    {
        [$org, , $token] = $this->createOrgWithAdmin();

        $create = $this->withToken($token)
            ->postJson("/api/v1/organizations/{$org->id}/events", $this->validPayload())
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.organization.id', $org->id);

        $eventId = $create->json('data.id');
        $slug = $create->json('data.slug');

        // Draft is not in public catalog
        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/v1/events/{$slug}")
            ->assertStatus(404);

        // Attempt to change status via PATCH is ignored
        $this->withToken($token)
            ->patchJson("/api/v1/organizations/{$org->id}/events/{$eventId}", [
                'title' => 'Conferencia Laravel 13',
                'status' => 'published',
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Conferencia Laravel 13')
            ->assertJsonPath('data.status', 'draft');

        // Publish
        $this->withToken($token)
            ->postJson("/api/v1/organizations/{$org->id}/events/{$eventId}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        // Now visible in public catalog and detail
        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $eventId);

        $this->getJson("/api/v1/events/{$slug}")
            ->assertOk()
            ->assertJsonPath('data.id', $eventId);

        // Cannot publish twice -> 409
        $this->withToken($token)
            ->postJson("/api/v1/organizations/{$org->id}/events/{$eventId}/publish")
            ->assertStatus(409);

        // Close
        $this->withToken($token)
            ->postJson("/api/v1/organizations/{$org->id}/events/{$eventId}/close")
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        // Cannot reopen from closed -> 409
        $this->withToken($token)
            ->postJson("/api/v1/organizations/{$org->id}/events/{$eventId}/publish")
            ->assertStatus(409);

        // Cancel from closed -> ok
        $this->withToken($token)
            ->postJson("/api/v1/organizations/{$org->id}/events/{$eventId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        // Cannot update cancelled event -> 409
        $this->withToken($token)
            ->patchJson("/api/v1/organizations/{$org->id}/events/{$eventId}", ['title' => 'Nuevo'])
            ->assertStatus(409);
    }

    public function test_public_catalog_filters_private_and_unlisted_events(): void
    {
        [$org, , $token] = $this->createOrgWithAdmin();

        $private = $this->withToken($token)
            ->postJson("/api/v1/organizations/{$org->id}/events", $this->validPayload([
                'title' => 'Evento Privado',
                'visibility' => 'private',
            ]))->json('data');

        $this->withToken($token)
            ->postJson("/api/v1/organizations/{$org->id}/events/{$private['id']}/publish")
            ->assertOk();

        $this->getJson('/api/v1/events')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/events/{$private['slug']}")->assertStatus(404);
    }

    public function test_tenant_isolation_and_role_permissions_for_events(): void
    {
        [$orgA, , $adminAToken] = $this->createOrgWithAdmin();
        $orgB = Organization::create(['name' => 'Other Org', 'slug' => 'other-org', 'status' => 'active']);

        $eventB = $this->inTenantContext($orgB->id, fn (): Event => Event::create(array_merge($this->validPayload(), [
            'organization_id' => $orgB->id,
            'slug' => 'evento-org-b',
            'status' => 'draft',
        ])));

        // Admin A cannot view or modify Org B event
        $this->withToken($adminAToken)
            ->getJson("/api/v1/organizations/{$orgB->id}/events/{$eventB->id}")
            ->assertStatus(403);

        // Admin A passing Org A in path with Org B's event ID gets 404
        $this->withToken($adminAToken)
            ->getJson("/api/v1/organizations/{$orgA->id}/events/{$eventB->id}")
            ->assertStatus(404);

        // Operator cannot create events
        $operator = User::factory()->create();
        $this->inTenantContext($orgA->id, function () use ($operator, $orgA): void {
            Membership::create(['user_id' => $operator->id, 'organization_id' => $orgA->id, 'role' => 'operator', 'status' => 'active']);
        });
        $operatorToken = app(JwtService::class)->issueAccessToken($operator);

        $this->withToken($operatorToken)
            ->postJson("/api/v1/organizations/{$orgA->id}/events", $this->validPayload())
            ->assertStatus(403);

        // Summary works for admin & operator
        $this->withToken($operatorToken)
            ->getJson("/api/v1/organizations/{$orgA->id}/summary")
            ->assertOk()
            ->assertJsonStructure(['data' => ['organization', 'published_events', 'upcoming_events', 'active_registrations', 'upcoming']]);
    }
}
