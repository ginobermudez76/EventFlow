<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\JwtService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthAndTenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_duplicate_email_returns_409(): void
    {
        $payload = [
            'first_name' => 'Valeria',
            'last_name' => 'Gómez',
            'email' => 'valeria@example.com',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ];

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.user.email', 'valeria@example.com')
            ->assertJsonStructure(['data' => ['user' => ['id', 'first_name', 'last_name', 'email', 'name'], 'token', 'memberships', 'global_role']]);

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_login_logout_and_revoked_token_rejection(): void
    {
        $user = User::factory()->create([
            'email' => 'andres@example.com',
            'password' => 'demo1234',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'andres@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(401);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'andres@example.com',
            'password' => 'demo1234',
        ])->assertOk();

        $token = $login->json('data.token');

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);

        $this->withToken($token)->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertStatus(401);
    }

    public function test_refresh_rotates_token_and_revokes_previous_one(): void
    {
        $user = User::factory()->create();
        $token = app(JwtService::class)->issueAccessToken($user);

        $refresh = $this->withToken($token)->postJson('/api/v1/auth/refresh')
            ->assertOk();

        $newToken = $refresh->json('data.token');
        $this->assertNotSame($token, $newToken);

        $this->withToken($token)->getJson('/api/v1/me')->assertStatus(401);
        $this->withToken($newToken)->getJson('/api/v1/me')->assertOk();
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $expiredToken = app(JwtService::class)->issueAccessToken($user, -5);

        $this->withToken($expiredToken)->getJson('/api/v1/me')
            ->assertStatus(401);
    }

    public function test_private_route_requires_token_and_me_can_be_updated(): void
    {
        $this->getJson('/api/v1/me')->assertStatus(401);

        $user = User::factory()->create([
            'first_name' => 'Carla',
            'last_name' => 'Vásquez',
        ]);
        $token = app(JwtService::class)->issueAccessToken($user);

        $this->withToken($token)
            ->patchJson('/api/v1/me', ['first_name' => 'Carolina'])
            ->assertOk()
            ->assertJsonPath('data.first_name', 'Carolina')
            ->assertJsonPath('data.name', 'Carolina Vásquez');
    }

    public function test_tenant_isolation_and_rbac_roles_are_enforced(): void
    {
        Route::middleware(['jwt.auth', 'tenant:owner,admin'])->get(
            '/api/v1/_test/orgs/{organization}/admin-only',
            fn (TenantContext $ctx) => response()->json(['data' => ['org_id' => $ctx->organization()->id]]),
        );

        Route::middleware(['jwt.auth', 'tenant:owner,admin,operator'])->get(
            '/api/v1/_test/orgs/{organization}/operator-area',
            fn (TenantContext $ctx) => response()->json(['data' => ['role' => $ctx->membership()->role]]),
        );

        $orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a', 'status' => 'active']);
        $orgB = Organization::create(['name' => 'Org B', 'slug' => 'org-b', 'status' => 'active']);

        $adminA = User::factory()->create();
        $operatorA = User::factory()->create();
        $participantA = User::factory()->create();

        Membership::create(['user_id' => $adminA->id, 'organization_id' => $orgA->id, 'role' => 'admin', 'status' => 'active']);
        Membership::create(['user_id' => $operatorA->id, 'organization_id' => $orgA->id, 'role' => 'operator', 'status' => 'active']);
        Membership::create(['user_id' => $participantA->id, 'organization_id' => $orgA->id, 'role' => 'participant', 'status' => 'active']);

        $jwt = app(JwtService::class);
        $adminToken = $jwt->issueAccessToken($adminA);
        $operatorToken = $jwt->issueAccessToken($operatorA);
        $participantToken = $jwt->issueAccessToken($participantA);

        // Admin A can access Org A admin-only, but NOT Org B
        $this->withToken($adminToken)
            ->getJson("/api/v1/_test/orgs/{$orgA->id}/admin-only")
            ->assertOk()
            ->assertJsonPath('data.org_id', $orgA->id);

        $this->withToken($adminToken)
            ->getJson("/api/v1/_test/orgs/{$orgB->id}/admin-only")
            ->assertStatus(403);

        // Operator A can access operator-area, but NOT admin-only
        $this->withToken($operatorToken)
            ->getJson("/api/v1/_test/orgs/{$orgA->id}/operator-area")
            ->assertOk()
            ->assertJsonPath('data.role', 'operator');

        $this->withToken($operatorToken)
            ->getJson("/api/v1/_test/orgs/{$orgA->id}/admin-only")
            ->assertStatus(403);

        // Participant A cannot access operator-area
        $this->withToken($participantToken)
            ->getJson("/api/v1/_test/orgs/{$orgA->id}/operator-area")
            ->assertStatus(403);

        // /organizations lists only Org A for adminA
        $this->withToken($adminToken)
            ->getJson('/api/v1/organizations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orgA->id);
    }
}
