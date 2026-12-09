<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\RegistrationQrToken;
use App\Models\User;
use App\Notifications\EventFlowNotification;
use App\Services\Auth\JwtService;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class PostgresRlsTest extends TestCase
{
    use RefreshDatabase;

    public function test_runtime_database_role_is_restricted_and_not_table_owner(): void
    {
        $role = DB::selectOne('SELECT current_user AS name, r.rolsuper, r.rolbypassrls FROM pg_roles r WHERE r.rolname = current_user');

        $this->assertNotNull($role);
        $this->assertFalse((bool) $role->rolsuper, 'Runtime role must not be SUPERUSER');
        $this->assertFalse((bool) $role->rolbypassrls, 'Runtime role must not have BYPASSRLS');

        $rlsTables = [
            'memberships',
            'events',
            'registrations',
            'attendances',
            'registration_qr_tokens',
            'audit_logs',
            'notifications',
        ];

        foreach ($rlsTables as $table) {
            $meta = DB::selectOne(<<<'SQL'
                SELECT t.tableowner, c.relrowsecurity, c.relforcerowsecurity
                FROM pg_tables t
                JOIN pg_class c ON c.relname = t.tablename
                JOIN pg_namespace n ON n.oid = c.relnamespace AND n.nspname = t.schemaname
                WHERE t.schemaname = 'public' AND t.tablename = ?
            SQL, [$table]);

            $this->assertNotNull($meta, "Missing metadata for table {$table}");
            $this->assertNotSame($role->name, $meta->tableowner, "Runtime role must not own {$table}");
            $this->assertTrue((bool) $meta->relrowsecurity, "RLS must be enabled on {$table}");
            $this->assertTrue((bool) $meta->relforcerowsecurity, "FORCE ROW LEVEL SECURITY must be enabled on {$table}");
        }
    }

    public function test_without_tenant_context_private_rows_cannot_be_read_or_mutated(): void
    {
        $org = Organization::create(['name' => 'RLS Org', 'slug' => 'rls-org-'.Str::random(5), 'status' => 'active']);
        $user = User::factory()->create();

        [$draftEvent, $privateEvent] = $this->inTenantContext($org->id, function () use ($org, $user): array {
            Membership::create([
                'user_id' => $user->id,
                'organization_id' => $org->id,
                'role' => Membership::ROLE_OWNER,
                'status' => 'active',
            ]);

            $draft = Event::create([
                'organization_id' => $org->id,
                'title' => 'Borrador Secreto',
                'slug' => 'borrador-'.Str::random(6),
                'description' => 'Solo visible para el tenant.',
                'status' => Event::STATUS_DRAFT,
                'modality' => 'virtual',
                'visibility' => 'public',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(4),
                'end_at' => now()->addDays(4)->addHours(2),
                'capacity' => 10,
                'confirmed_count' => 0,
            ]);

            $private = Event::create([
                'organization_id' => $org->id,
                'title' => 'Evento Privado',
                'slug' => 'privado-'.Str::random(6),
                'description' => 'No público.',
                'status' => Event::STATUS_PUBLISHED,
                'modality' => 'virtual',
                'visibility' => 'private',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(5),
                'end_at' => now()->addDays(5)->addHours(2),
                'capacity' => 10,
                'confirmed_count' => 1,
                'published_at' => now(),
            ]);

            $reg = Registration::create([
                'organization_id' => $org->id,
                'event_id' => $private->id,
                'user_id' => $user->id,
                'status' => Registration::STATUS_CONFIRMED,
                'registered_at' => now(),
            ]);

            Attendance::create([
                'organization_id' => $org->id,
                'event_id' => $private->id,
                'registration_id' => $reg->id,
                'recorded_by' => $user->id,
                'recorded_at' => now(),
            ]);

            RegistrationQrToken::create([
                'organization_id' => $org->id,
                'registration_id' => $reg->id,
                'event_id' => $private->id,
                'issued_to' => $user->id,
                'token_hash' => hash('sha256', Str::random(32)),
                'expires_at' => now()->addDay(),
            ]);

            AuditLog::create([
                'organization_id' => $org->id,
                'actor_id' => $user->id,
                'action' => 'test.audit',
                'subject_type' => Event::class,
                'subject_id' => $private->id,
            ]);

            return [$draft, $private];
        }, $user->id);

        $this->inTenantContext(null, function () use ($draftEvent, $privateEvent): void {
            $visibleIds = Event::query()->pluck('id')->all();
            $this->assertNotContains($draftEvent->id, $visibleIds);
            $this->assertNotContains($privateEvent->id, $visibleIds);

            $this->assertSame(0, Membership::query()->count());
            $this->assertSame(0, Registration::query()->count());
            $this->assertSame(0, Attendance::query()->count());
            $this->assertSame(0, RegistrationQrToken::query()->count());
            $this->assertSame(0, AuditLog::query()->count());
            $this->assertSame(0, DB::table('notifications')->count());
        }, null);

        $this->expectException(QueryException::class);
        $this->inTenantContext(null, function () use ($org): void {
            DB::table('events')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $org->id,
                'title' => 'Unauthorized Insert',
                'slug' => 'unauth-'.Str::random(6),
                'description' => 'Should fail RLS',
                'status' => 'draft',
                'modality' => 'virtual',
                'visibility' => 'public',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDay(),
                'end_at' => now()->addDay()->addHour(),
                'confirmed_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, null);
    }

    public function test_cross_tenant_read_insert_update_delete_are_blocked_even_without_eloquent_filters(): void
    {
        $orgA = Organization::create(['name' => 'Tenant A', 'slug' => 'tenant-a-'.Str::random(5), 'status' => 'active']);
        $orgB = Organization::create(['name' => 'Tenant B', 'slug' => 'tenant-b-'.Str::random(5), 'status' => 'active']);
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $eventA = $this->inTenantContext($orgA->id, function () use ($orgA, $userA): Event {
            Membership::create(['user_id' => $userA->id, 'organization_id' => $orgA->id, 'role' => 'admin', 'status' => 'active']);

            return Event::create([
                'organization_id' => $orgA->id,
                'title' => 'Evento A',
                'slug' => 'evento-a-'.Str::random(6),
                'description' => 'Tenant A',
                'status' => Event::STATUS_DRAFT,
                'modality' => 'virtual',
                'visibility' => 'private',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(2),
                'end_at' => now()->addDays(2)->addHour(),
                'confirmed_count' => 0,
            ]);
        }, $userA->id);

        $eventB = $this->inTenantContext($orgB->id, function () use ($orgB, $userB): Event {
            Membership::create(['user_id' => $userB->id, 'organization_id' => $orgB->id, 'role' => 'admin', 'status' => 'active']);

            return Event::create([
                'organization_id' => $orgB->id,
                'title' => 'Evento B',
                'slug' => 'evento-b-'.Str::random(6),
                'description' => 'Tenant B',
                'status' => Event::STATUS_DRAFT,
                'modality' => 'virtual',
                'visibility' => 'private',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(3),
                'end_at' => now()->addDays(3)->addHour(),
                'confirmed_count' => 0,
            ]);
        }, $userB->id);

        $this->inTenantContext($orgA->id, function () use ($eventA, $eventB): void {
            // Unfiltered Eloquent queries only see Org A rows
            $this->assertSame([$eventA->id], Event::query()->pluck('id')->all());
            $this->assertSame(1, Membership::query()->count());

            // Cross-tenant UPDATE/DELETE affect 0 rows
            $updated = DB::table('events')->where('id', $eventB->id)->update(['title' => 'Tampered']);
            $deleted = DB::table('events')->where('id', $eventB->id)->delete();
            $this->assertSame(0, $updated);
            $this->assertSame(0, $deleted);
        }, $userA->id);

        $this->assertSame('Evento B', $this->inTenantContext($orgB->id, fn (): string => Event::query()->whereKey($eventB->id)->value('title')));

        // Cross-tenant INSERT with Org A context targeting Org B fails RLS WITH CHECK
        $this->expectException(QueryException::class);
        $this->inTenantContext($orgA->id, function () use ($orgB): void {
            DB::table('events')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $orgB->id,
                'title' => 'Cross Tenant Insert',
                'slug' => 'cross-'.Str::random(6),
                'description' => 'Should fail',
                'status' => 'draft',
                'modality' => 'virtual',
                'visibility' => 'public',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDay(),
                'end_at' => now()->addDay()->addHour(),
                'confirmed_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, $userA->id);
    }

    public function test_global_participant_with_multiple_memberships_only_operates_in_authorized_context(): void
    {
        $orgA = Organization::create(['name' => 'Org Alpha', 'slug' => 'org-alpha-'.Str::random(5), 'status' => 'active']);
        $orgB = Organization::create(['name' => 'Org Beta', 'slug' => 'org-beta-'.Str::random(5), 'status' => 'active']);
        $multiUser = User::factory()->create();

        $this->inTenantContext($orgA->id, function () use ($multiUser, $orgA): void {
            Membership::create(['user_id' => $multiUser->id, 'organization_id' => $orgA->id, 'role' => Membership::ROLE_ADMIN, 'status' => 'active']);
        });
        $this->inTenantContext($orgB->id, function () use ($multiUser, $orgB): void {
            Membership::create(['user_id' => $multiUser->id, 'organization_id' => $orgB->id, 'role' => Membership::ROLE_PARTICIPANT, 'status' => 'active']);
        });

        $token = app(JwtService::class)->issueAccessToken($multiUser);

        $this->withToken($token)->postJson("/api/v1/organizations/{$orgA->id}/events", [
            'title' => 'Autorizado en A',
            'description' => 'Rol admin en A.',
            'modality' => 'virtual',
            'visibility' => 'public',
            'start_at' => now()->addDays(4)->toIso8601String(),
            'end_at' => now()->addDays(4)->addHours(2)->toIso8601String(),
        ])->assertCreated();

        $this->withToken($token)->postJson("/api/v1/organizations/{$orgB->id}/events", [
            'title' => 'No autorizado en B',
            'description' => 'Solo participante en B.',
            'modality' => 'virtual',
            'visibility' => 'public',
            'start_at' => now()->addDays(4)->toIso8601String(),
            'end_at' => now()->addDays(4)->addHours(2)->toIso8601String(),
        ])->assertStatus(403);
    }

    public function test_rls_context_does_not_leak_after_exception_or_across_http_requests(): void
    {
        $org = Organization::create(['name' => 'Leak Org', 'slug' => 'leak-org-'.Str::random(5), 'status' => 'active']);
        $admin = User::factory()->create();

        $draft = $this->inTenantContext($org->id, function () use ($org, $admin): Event {
            Membership::create(['user_id' => $admin->id, 'organization_id' => $org->id, 'role' => 'admin', 'status' => 'active']);

            return Event::create([
                'organization_id' => $org->id,
                'title' => 'Draft No Leak',
                'slug' => 'draft-noleak-'.Str::random(6),
                'description' => 'Hidden after exception',
                'status' => Event::STATUS_DRAFT,
                'modality' => 'virtual',
                'visibility' => 'private',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(2),
                'end_at' => now()->addDays(2)->addHour(),
                'confirmed_count' => 0,
            ]);
        }, $admin->id);

        try {
            app(PostgresRlsContext::class)->run($admin->id, $org->id, function (): void {
                throw new RuntimeException('Forced failure');
            });
        } catch (RuntimeException) {
            // Expected
        }

        $settings = DB::selectOne("SELECT current_setting('app.tenant_id', true) AS tenant_id, current_setting('app.user_id', true) AS user_id");
        $this->assertSame('', (string) ($settings->tenant_id ?? ''));
        $this->assertSame('', (string) ($settings->user_id ?? ''));
        $this->assertFalse(Event::query()->whereKey($draft->id)->exists());

        // HTTP tenant request followed by public request does not leak context
        $token = app(JwtService::class)->issueAccessToken($admin);
        $this->withToken($token)->getJson("/api/v1/organizations/{$org->id}/events")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/events')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_notification_jobs_set_independent_rls_context_per_job(): void
    {
        $orgA = Organization::create(['name' => 'Notif A', 'slug' => 'notif-a-'.Str::random(5), 'status' => 'active']);
        $orgB = Organization::create(['name' => 'Notif B', 'slug' => 'notif-b-'.Str::random(5), 'status' => 'active']);
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $userA->notifyNow(new EventFlowNotification(
            kind: 'registration.confirmed',
            title: 'Aviso A',
            message: 'Mensaje para A',
            url: 'http://localhost:5173/events/a',
            organizationId: $orgA->id,
        ));

        $userB->notifyNow(new EventFlowNotification(
            kind: 'registration.confirmed',
            title: 'Aviso B',
            message: 'Mensaje para B',
            url: 'http://localhost:5173/events/b',
            organizationId: $orgB->id,
        ));

        // Context is clean after job runs
        $settings = DB::selectOne("SELECT current_setting('app.tenant_id', true) AS tenant_id, current_setting('app.user_id', true) AS user_id");
        $this->assertSame('', (string) ($settings->tenant_id ?? ''));

        $this->inTenantContext(null, function () use ($userA, $orgA): void {
            $rows = $userA->notifications()->get();
            $this->assertCount(1, $rows);
            $this->assertSame($orgA->id, $rows->first()->organization_id);
        }, $userA->id);

        $this->inTenantContext(null, function () use ($userB, $orgB): void {
            $rows = $userB->notifications()->get();
            $this->assertCount(1, $rows);
            $this->assertSame($orgB->id, $rows->first()->organization_id);
        }, $userB->id);

        // Mismatched tenant write in notifications is rejected by RLS
        $this->expectException(QueryException::class);
        $this->inTenantContext($orgA->id, function () use ($userA, $orgB): void {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => EventFlowNotification::class,
                'notifiable_type' => User::class,
                'notifiable_id' => $userA->id,
                'organization_id' => $orgB->id,
                'data' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, $userA->id);
    }
}
