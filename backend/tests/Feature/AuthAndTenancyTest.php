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
            ->assertJsonStructure(['data' => ['user' => ['id', 'first_name', 'last_name', 'email', 'name'], 'token', 'memberships', 'global_role']])
            ->assertCookie('eventflow_refresh');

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
        $refreshToken = $login->getCookie('eventflow_refresh', false)?->getValue();
        $this->assertNotNull($refreshToken);

        // Refresh token cannot be used as bearer access token
        $this->withToken($refreshToken)->getJson('/api/v1/me')->assertStatus(401);

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);

        $this->withToken($token)->withCredentials()->withUnencryptedCookie('eventflow_refresh', $refreshToken)
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent()
            ->assertCookieExpired('eventflow_refresh');

        $this->withToken($token)->getJson('/api/v1/me')->assertStatus(401);
        $this->withCredentials()->withUnencryptedCookie('eventflow_refresh', $refreshToken)->postJson('/api/v1/auth/refresh')->assertStatus(401);
    }

    public function test_refresh_rotates_refresh_token_and_detects_reuse(): void
    {
        $user = User::factory()->create();
        $pair = app(JwtService::class)->issueTokenPair($user);

        // Access token cannot be used on /auth/refresh
        $this->withCredentials()->withUnencryptedCookie('eventflow_refresh', $pair['token'])->postJson('/api/v1/auth/refresh')
            ->assertStatus(401);

        $refresh = $this->withCredentials()->withUnencryptedCookie('eventflow_refresh', $pair['refresh_token'])->postJson('/api/v1/auth/refresh')->assertOk();

        $newAccess = $refresh->json('data.token');
        $newRefresh = $refresh->getCookie('eventflow_refresh', false)?->getValue();

        $this->assertNotSame($pair['token'], $newAccess);
        $this->assertNotSame($pair['refresh_token'], $newRefresh);

        // New access token works
        $this->withToken($newAccess)->getJson('/api/v1/me')->assertOk();

        // Reusing already-rotated refresh token triggers reuse protection and revokes active tokens
        $this->withCredentials()->withUnencryptedCookie('eventflow_refresh', $pair['refresh_token'])->postJson('/api/v1/auth/refresh')->assertStatus(401);

        $this->withToken($newAccess)->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $expiredToken = app(JwtService::class)->issueAccessToken($user, -5);

        $this->withToken($expiredToken)->getJson('/api/v1/me')
            ->assertStatus(401);
    }

    public function test_user_can_create_initial_organization_and_become_owner(): void
    {
        $user = User::factory()->create();
        $token = app(JwtService::class)->issueAccessToken($user);

        $created = $this->withToken($token)
            ->postJson('/api/v1/organizations', [
                'name' => 'Comunidad Tech Ecuador',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'Comunidad Tech Ecuador')
            ->assertJsonPath('data.slug', 'comunidad-tech-ecuador');

        $orgId = $created->json('data.id');

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.memberships.0.organization.id', $orgId)
            ->assertJsonPath('data.memberships.0.role', 'owner');

        // Duplicate explicit slug -> 409
        $this->withToken($token)
            ->postJson('/api/v1/organizations', [
                'name' => 'Otra Org',
                'slug' => 'comunidad-tech-ecuador',
            ])
            ->assertStatus(409);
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

        $this->inTenantContext($orgA->id, function () use ($adminA, $operatorA, $participantA, $orgA): void {
            Membership::create(['user_id' => $adminA->id, 'organization_id' => $orgA->id, 'role' => 'admin', 'status' => 'active']);
            Membership::create(['user_id' => $operatorA->id, 'organization_id' => $orgA->id, 'role' => 'operator', 'status' => 'active']);
            Membership::create(['user_id' => $participantA->id, 'organization_id' => $orgA->id, 'role' => 'participant', 'status' => 'active']);
        });

        $jwt = app(JwtService::class);
        $adminToken = $jwt->issueAccessToken($adminA);
        $operatorToken = $jwt->issueAccessToken($operatorA);
        $participantToken = $jwt->issueAccessToken($participantA);

        $this->withToken($adminToken)
            ->getJson("/api/v1/_test/orgs/{$orgA->id}/admin-only")
            ->assertOk()
            ->assertJsonPath('data.org_id', $orgA->id);

        $this->withToken($adminToken)
            ->getJson("/api/v1/_test/orgs/{$orgB->id}/admin-only")
            ->assertStatus(403);

        $this->withToken($operatorToken)
            ->getJson("/api/v1/_test/orgs/{$orgA->id}/operator-area")
            ->assertOk()
            ->assertJsonPath('data.role', 'operator');

        $this->withToken($operatorToken)
            ->getJson("/api/v1/_test/orgs/{$orgA->id}/admin-only")
            ->assertStatus(403);

        $this->withToken($participantToken)
            ->getJson("/api/v1/_test/orgs/{$orgA->id}/operator-area")
            ->assertStatus(403);

        $this->withToken($adminToken)
            ->getJson('/api/v1/organizations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orgA->id);
    }
}
