<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\User;
use App\Services\Auth\JwtService;
use App\Services\Cache\EventFlowCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RedisRateLimitAndCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_and_queue_drivers_are_not_redis(): void
    {
        $this->assertNotSame('redis', config('session.driver'));
        $this->assertNotSame('redis', config('queue.default'));
    }

    public function test_rate_limit_is_shared_across_processes_and_returns_429_with_retry_after(): void
    {
        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::create(
    '/api/v1/auth/login',
    'POST',
    [],
    [],
    [],
    ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.10.10.42'],
    json_encode(['email' => 'shared-limit@example.com', 'password' => 'wrongpass'])
);
$response = $kernel->handle($request);
echo $response->getStatusCode().'|'.($response->headers->get('Retry-After') ?? '');
$kernel->terminate($request, $response);
PHP;

        $statuses = [];
        $retryAfter = '';
        for ($i = 0; $i < 6; $i++) {
            $process = new Process(['php', '-r', $script], base_path());
            $process->mustRun();
            [$code, $retry] = explode('|', trim($process->getOutput()));
            $statuses[] = (int) $code;
            $retryAfter = $retry;
        }

        $this->assertSame([401, 401, 401, 401, 401, 429], $statuses);
        $this->assertNotSame('', $retryAfter);
        $this->assertGreaterThan(0, (int) $retryAfter);
    }

    public function test_differentiated_rate_limits_apply_by_endpoint_group(): void
    {
        $org = Organization::create(['name' => 'RL Org', 'slug' => 'rl-org-'.Str::random(5), 'status' => 'active']);
        $owner = User::factory()->create();
        $participant = User::factory()->create();

        [$event, $reg] = $this->inTenantContext($org->id, function () use ($owner, $participant, $org): array {
            Membership::create(['user_id' => $owner->id, 'organization_id' => $org->id, 'role' => 'owner', 'status' => 'active']);

            $event = Event::create([
                'organization_id' => $org->id,
                'title' => 'Evento Limites',
                'slug' => 'evento-limites-'.Str::random(6),
                'description' => 'Prueba de límites.',
                'status' => Event::STATUS_PUBLISHED,
                'modality' => 'virtual',
                'visibility' => 'public',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(4),
                'end_at' => now()->addDays(4)->addHours(2),
                'capacity' => 10,
                'confirmed_count' => 1,
                'published_at' => now(),
            ]);

            $reg = Registration::create([
                'organization_id' => $org->id,
                'event_id' => $event->id,
                'user_id' => $participant->id,
                'status' => Registration::STATUS_CONFIRMED,
                'registered_at' => now(),
            ]);

            return [$event, $reg];
        });

        $partToken = app(JwtService::class)->issueAccessToken($participant);

        // qr_issue limit = 10/min
        for ($i = 0; $i < 10; $i++) {
            $this->withToken($partToken)
                ->postJson("/api/v1/registrations/{$reg->id}/qr")
                ->assertCreated();
        }

        $this->withToken($partToken)
            ->postJson("/api/v1/registrations/{$reg->id}/qr")
            ->assertStatus(429)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('Retry-After')
            ->assertJsonPath('type', 'https://api.eventflow.example/problems/rate-limit-exceeded');
    }

    public function test_redis_keys_and_values_never_contain_plaintext_emails_passwords_or_tokens(): void
    {
        $email = 'secret-pii-check@example.com';
        $password = 'VerySecretPass987!';

        $reg = $this->postJson('/api/v1/auth/register', [
            'first_name' => 'Secret',
            'last_name' => 'Tester',
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertCreated();

        $accessToken = $reg->json('data.token');
        $refreshToken = $reg->getCookie('eventflow_refresh', false)?->getValue();

        $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => $password,
        ])->assertOk();

        $this->getJson('/api/v1/events')->assertOk();

        $forbidden = [$email, $password, $accessToken];
        if (is_string($refreshToken) && $refreshToken !== '') {
            $forbidden[] = $refreshToken;
        }

        foreach (['cache', 'rate_limit'] as $connName) {
            $redis = Redis::connection($connName);
            $keys = $redis->keys('*');
            foreach ($keys as $fullKey) {
                foreach ($forbidden as $secret) {
                    $this->assertStringNotContainsString($secret, $fullKey, "Sensitive value leaked in Redis key on {$connName}");
                }

                $type = (string) $redis->type($fullKey);
                if ($type === 'string' || $type === '1') {
                    $val = (string) $redis->get($fullKey);
                    foreach ($forbidden as $secret) {
                        $this->assertStringNotContainsString($secret, $val, "Sensitive value leaked in Redis payload on {$connName}");
                    }
                }
            }
        }
    }

    public function test_cache_isolates_tenants_invalidates_after_commit_and_respects_permission_changes(): void
    {
        $orgA = Organization::create(['name' => 'Cache Org A', 'slug' => 'cache-a-'.Str::random(5), 'status' => 'active']);
        $orgB = Organization::create(['name' => 'Cache Org B', 'slug' => 'cache-b-'.Str::random(5), 'status' => 'active']);
        $adminA = User::factory()->create();
        $adminB = User::factory()->create();

        $membershipA = $this->inTenantContext($orgA->id, function () use ($adminA, $orgA): Membership {
            $m = Membership::create(['user_id' => $adminA->id, 'organization_id' => $orgA->id, 'role' => 'admin', 'status' => 'active']);
            Event::create([
                'organization_id' => $orgA->id,
                'title' => 'Evento Cache A',
                'slug' => 'evt-cache-a-'.Str::random(6),
                'description' => 'Org A',
                'status' => Event::STATUS_PUBLISHED,
                'modality' => 'virtual',
                'visibility' => 'public',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(2),
                'end_at' => now()->addDays(2)->addHour(),
                'capacity' => 10,
                'confirmed_count' => 0,
                'published_at' => now(),
            ]);

            return $m;
        });

        $this->inTenantContext($orgB->id, function () use ($adminB, $orgB): void {
            Membership::create(['user_id' => $adminB->id, 'organization_id' => $orgB->id, 'role' => 'admin', 'status' => 'active']);
            Event::create([
                'organization_id' => $orgB->id,
                'title' => 'Evento Cache B',
                'slug' => 'evt-cache-b-'.Str::random(6),
                'description' => 'Org B',
                'status' => Event::STATUS_PUBLISHED,
                'modality' => 'virtual',
                'visibility' => 'public',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(2),
                'end_at' => now()->addDays(2)->addHour(),
                'capacity' => 10,
                'confirmed_count' => 0,
                'published_at' => now(),
            ]);
        });

        $jwt = app(JwtService::class);
        $tokenA = $jwt->issueAccessToken($adminA);
        $tokenB = $jwt->issueAccessToken($adminB);

        // Warm both tenant summaries and public catalog
        $this->withToken($tokenA)->getJson("/api/v1/organizations/{$orgA->id}/summary")
            ->assertOk()
            ->assertJsonPath('data.organization.id', $orgA->id)
            ->assertJsonPath('data.published_events', 1);

        $this->withToken($tokenB)->getJson("/api/v1/organizations/{$orgB->id}/summary")
            ->assertOk()
            ->assertJsonPath('data.organization.id', $orgB->id)
            ->assertJsonPath('data.published_events', 1);

        $this->getJson('/api/v1/events')->assertOk()->assertJsonCount(2, 'data');

        // Creating & publishing another event in Org A invalidates catalog & Org A summary after commit
        $created = $this->withToken($tokenA)->postJson("/api/v1/organizations/{$orgA->id}/events", [
            'title' => 'Segundo Evento A',
            'description' => 'Nuevo evento.',
            'modality' => 'virtual',
            'visibility' => 'public',
            'start_at' => now()->addDays(6)->toIso8601String(),
            'end_at' => now()->addDays(6)->addHour()->toIso8601String(),
            'capacity' => 5,
        ])->assertCreated();

        $this->withToken($tokenA)
            ->postJson("/api/v1/organizations/{$orgA->id}/events/".$created->json('data.id').'/publish')
            ->assertOk();

        $this->withToken($tokenA)->getJson("/api/v1/organizations/{$orgA->id}/summary")
            ->assertOk()
            ->assertJsonPath('data.published_events', 2);

        $this->getJson('/api/v1/events')->assertOk()->assertJsonCount(3, 'data');

        // Revoking membership immediately blocks cached summary access (403)
        $this->inTenantContext($orgA->id, fn () => $membershipA->update(['status' => 'suspended']));
        $this->withToken($tokenA)->getJson("/api/v1/organizations/{$orgA->id}/summary")->assertStatus(403);
    }

    public function test_failed_cache_invalidation_bypasses_stale_cache(): void
    {
        $org = Organization::create(['name' => 'Bypass Org', 'slug' => 'bypass-'.Str::random(5), 'status' => 'active']);
        $admin = User::factory()->create();

        $event = $this->inTenantContext($org->id, function () use ($admin, $org): Event {
            Membership::create(['user_id' => $admin->id, 'organization_id' => $org->id, 'role' => 'admin', 'status' => 'active']);

            return Event::create([
                'organization_id' => $org->id,
                'title' => 'Bypass Event',
                'slug' => 'bypass-evt-'.Str::random(6),
                'description' => 'Cache bypass test',
                'status' => Event::STATUS_PUBLISHED,
                'modality' => 'virtual',
                'visibility' => 'public',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(3),
                'end_at' => now()->addDays(3)->addHour(),
                'capacity' => 10,
                'confirmed_count' => 0,
                'published_at' => now(),
            ]);
        });

        $token = app(JwtService::class)->issueAccessToken($admin);

        // Warm summary cache with published_events = 1
        $this->withToken($token)->getJson("/api/v1/organizations/{$org->id}/summary")
            ->assertOk()
            ->assertJsonPath('data.published_events', 1);

        // Simulate invalidation failure (Redis unreachable during invalidation)
        Config::set('database.redis.cache.port', 63999);
        Config::set('database.redis.cache.timeout', 0.2);
        Config::set('database.redis.cache.read_timeout', 0.2);
        app()->forgetInstance('redis');
        Facade::clearResolvedInstance('redis');
        Cache::forgetDriver('redis');

        app(EventFlowCache::class)->invalidateOrganizationSummary($org->id);

        // Restore Redis, create another published event directly in DB, and ensure bypass serves fresh DB value (= 2)
        Config::set('database.redis.cache.port', (int) env('REDIS_PORT', 6379));
        app()->forgetInstance('redis');
        Facade::clearResolvedInstance('redis');
        Cache::forgetDriver('redis');

        $this->inTenantContext($org->id, fn (): Event => Event::create([
            'organization_id' => $org->id,
            'title' => 'Bypass Event 2',
            'slug' => 'bypass-evt2-'.Str::random(6),
            'description' => 'Fresh value',
            'status' => Event::STATUS_PUBLISHED,
            'modality' => 'virtual',
            'visibility' => 'public',
            'timezone' => 'America/Guayaquil',
            'start_at' => now()->addDays(4),
            'end_at' => now()->addDays(4)->addHour(),
            'capacity' => 10,
            'confirmed_count' => 0,
            'published_at' => now(),
        ]));

        $this->withToken($token)->getJson("/api/v1/organizations/{$org->id}/summary")
            ->assertOk()
            ->assertJsonPath('data.published_events', 2);
    }

    public function test_redis_outage_fails_closed_503_on_sensitive_routes_and_falls_back_on_public_read(): void
    {
        $org = Organization::create(['name' => 'Outage Org', 'slug' => 'outage-'.Str::random(5), 'status' => 'active']);
        $owner = User::factory()->create();
        $participant = User::factory()->create();

        [$event, $reg] = $this->inTenantContext($org->id, function () use ($owner, $participant, $org): array {
            Membership::create(['user_id' => $owner->id, 'organization_id' => $org->id, 'role' => 'owner', 'status' => 'active']);
            $event = Event::create([
                'organization_id' => $org->id,
                'title' => 'Outage Event',
                'slug' => 'outage-evt-'.Str::random(6),
                'description' => 'Outage test',
                'status' => Event::STATUS_PUBLISHED,
                'modality' => 'virtual',
                'visibility' => 'public',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(2),
                'end_at' => now()->addDays(2)->addHour(),
                'capacity' => 5,
                'confirmed_count' => 1,
                'waitlist_enabled' => true,
                'published_at' => now(),
            ]);

            $reg = Registration::create([
                'organization_id' => $org->id,
                'event_id' => $event->id,
                'user_id' => $participant->id,
                'status' => Registration::STATUS_CONFIRMED,
                'registered_at' => now(),
            ]);

            return [$event, $reg];
        });

        $jwt = app(JwtService::class);
        $ownerToken = $jwt->issueAccessToken($owner);
        $partToken = $jwt->issueAccessToken($participant);

        Cache::store('file')->flush();

        // Point rate_limit Redis connection to closed port
        Config::set('database.redis.rate_limit.port', 63999);
        Config::set('database.redis.rate_limit.timeout', 0.2);
        Config::set('database.redis.rate_limit.read_timeout', 0.2);
        app()->forgetInstance('redis');
        Facade::clearResolvedInstance('redis');
        Cache::forgetDriver('redis_rate_limit');

        try {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => 'secret'])
                ->assertStatus(503)
                ->assertHeader('Retry-After', '30')
                ->assertHeader('Content-Type', 'application/problem+json');

            $this->postJson('/api/v1/auth/refresh')
                ->assertStatus(503)
                ->assertHeader('Retry-After', '30');

            $this->withToken($partToken)
                ->postJson("/api/v1/registrations/{$reg->id}/qr")
                ->assertStatus(503)
                ->assertHeader('Retry-After', '30');

            $this->withToken($ownerToken)
                ->postJson("/api/v1/organizations/{$org->id}/events/{$event->id}/waitlist/{$reg->id}/promote")
                ->assertStatus(503)
                ->assertHeader('Retry-After', '30');

            // Public read degrades to conservative local limiter (15/min)
            for ($i = 0; $i < 15; $i++) {
                $this->getJson('/api/v1/events')->assertOk();
            }

            $this->getJson('/api/v1/events')
                ->assertStatus(429)
                ->assertHeader('Retry-After');
        } finally {
            Config::set('database.redis.rate_limit.port', (int) env('REDIS_RATE_LIMIT_PORT', env('REDIS_PORT', 6379)));
            app()->forgetInstance('redis');
            Facade::clearResolvedInstance('redis');
            Cache::forgetDriver('redis_rate_limit');
            Cache::store('file')->flush();
        }
    }
}
