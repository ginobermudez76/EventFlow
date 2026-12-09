<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Enables PostgreSQL Row-Level Security (RLS) on all tenant-owned tables.
 *
 * RLS-protected tenant-owned tables (7):
 * - memberships (direct organization_id; user_id self-select without tenant context)
 * - events (direct organization_id; published public/unlisted or own-registered SELECT)
 * - registrations (denormalized organization_id + composite FK to events; user_id self-select)
 * - attendances (denormalized organization_id + composite FK to events; own-registration SELECT)
 * - registration_qr_tokens (denormalized organization_id + composite FK to events; issued_to self-select)
 * - audit_logs (direct organization_id; strictly tenant-scoped for all operations)
 * - notifications (nullable organization_id + notifiable_id user-scoped policies)
 *
 * Non-RLS global / operational tables:
 * - users, organizations, jwt_tokens, idempotency_keys, jobs, failed_jobs,
 *   job_batches, cache, cache_locks, sessions, password_reset_tokens, migrations
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_current_tenant_id()
            RETURNS uuid
            LANGUAGE sql
            STABLE
            AS $$
                SELECT NULLIF(current_setting('app.tenant_id', true), '')::uuid;
            $$
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_current_user_id()
            RETURNS uuid
            LANGUAGE sql
            STABLE
            AS $$
                SELECT NULLIF(current_setting('app.user_id', true), '')::uuid;
            $$
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_user_has_registration(p_event_id uuid)
            RETURNS boolean
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT app_current_user_id() IS NOT NULL
                   AND EXISTS (
                       SELECT 1
                       FROM registrations
                       WHERE event_id = p_event_id
                         AND user_id = app_current_user_id()
                   );
            $$
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_event_slug_exists(p_slug text)
            RETURNS boolean
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT EXISTS (
                    SELECT 1
                    FROM events
                    WHERE slug = p_slug
                );
            $$
        SQL);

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
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        }

        // memberships
        DB::statement(<<<'SQL'
            CREATE POLICY memberships_select_policy ON memberships
            FOR SELECT
            USING (
                CASE
                    WHEN app_current_tenant_id() IS NOT NULL THEN organization_id = app_current_tenant_id()
                    ELSE user_id = app_current_user_id()
                END
            )
        SQL);
        DB::statement('CREATE POLICY memberships_insert_policy ON memberships FOR INSERT WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY memberships_update_policy ON memberships FOR UPDATE USING (organization_id = app_current_tenant_id()) WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY memberships_delete_policy ON memberships FOR DELETE USING (organization_id = app_current_tenant_id())');

        // events
        DB::statement(<<<'SQL'
            CREATE POLICY events_select_policy ON events
            FOR SELECT
            USING (
                CASE
                    WHEN app_current_tenant_id() IS NOT NULL THEN organization_id = app_current_tenant_id()
                    ELSE (
                        (status = 'published' AND visibility IN ('public', 'unlisted'))
                        OR app_user_has_registration(id)
                    )
                END
            )
        SQL);
        DB::statement('CREATE POLICY events_insert_policy ON events FOR INSERT WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY events_update_policy ON events FOR UPDATE USING (organization_id = app_current_tenant_id()) WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY events_delete_policy ON events FOR DELETE USING (organization_id = app_current_tenant_id())');

        // registrations
        DB::statement(<<<'SQL'
            CREATE POLICY registrations_select_policy ON registrations
            FOR SELECT
            USING (
                CASE
                    WHEN app_current_tenant_id() IS NOT NULL THEN organization_id = app_current_tenant_id()
                    ELSE user_id = app_current_user_id()
                END
            )
        SQL);
        DB::statement('CREATE POLICY registrations_insert_policy ON registrations FOR INSERT WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY registrations_update_policy ON registrations FOR UPDATE USING (organization_id = app_current_tenant_id()) WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY registrations_delete_policy ON registrations FOR DELETE USING (organization_id = app_current_tenant_id())');

        // attendances
        DB::statement(<<<'SQL'
            CREATE POLICY attendances_select_policy ON attendances
            FOR SELECT
            USING (
                CASE
                    WHEN app_current_tenant_id() IS NOT NULL THEN organization_id = app_current_tenant_id()
                    ELSE EXISTS (
                        SELECT 1
                        FROM registrations r
                        WHERE r.id = attendances.registration_id
                          AND r.user_id = app_current_user_id()
                    )
                END
            )
        SQL);
        DB::statement('CREATE POLICY attendances_insert_policy ON attendances FOR INSERT WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY attendances_update_policy ON attendances FOR UPDATE USING (organization_id = app_current_tenant_id()) WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY attendances_delete_policy ON attendances FOR DELETE USING (organization_id = app_current_tenant_id())');

        // registration_qr_tokens
        DB::statement(<<<'SQL'
            CREATE POLICY registration_qr_tokens_select_policy ON registration_qr_tokens
            FOR SELECT
            USING (
                CASE
                    WHEN app_current_tenant_id() IS NOT NULL THEN organization_id = app_current_tenant_id()
                    ELSE issued_to = app_current_user_id()
                END
            )
        SQL);
        DB::statement('CREATE POLICY registration_qr_tokens_insert_policy ON registration_qr_tokens FOR INSERT WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY registration_qr_tokens_update_policy ON registration_qr_tokens FOR UPDATE USING (organization_id = app_current_tenant_id()) WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY registration_qr_tokens_delete_policy ON registration_qr_tokens FOR DELETE USING (organization_id = app_current_tenant_id())');

        // audit_logs
        DB::statement('CREATE POLICY audit_logs_select_policy ON audit_logs FOR SELECT USING (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY audit_logs_insert_policy ON audit_logs FOR INSERT WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY audit_logs_update_policy ON audit_logs FOR UPDATE USING (organization_id = app_current_tenant_id()) WITH CHECK (organization_id = app_current_tenant_id())');
        DB::statement('CREATE POLICY audit_logs_delete_policy ON audit_logs FOR DELETE USING (organization_id = app_current_tenant_id())');

        // notifications
        DB::statement('CREATE POLICY notifications_select_policy ON notifications FOR SELECT USING (notifiable_id = app_current_user_id())');
        DB::statement('CREATE POLICY notifications_insert_policy ON notifications FOR INSERT WITH CHECK (notifiable_id = app_current_user_id() AND (organization_id IS NULL OR organization_id = app_current_tenant_id()))');
        DB::statement('CREATE POLICY notifications_update_policy ON notifications FOR UPDATE USING (notifiable_id = app_current_user_id()) WITH CHECK (notifiable_id = app_current_user_id())');
        DB::statement('CREATE POLICY notifications_delete_policy ON notifications FOR DELETE USING (notifiable_id = app_current_user_id())');

        $runtimeRole = (string) config('database.rls_runtime_role', 'eventflow_app');
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $runtimeRole) === 1) {
            DB::statement(<<<SQL
                DO \$\$
                BEGIN
                    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$runtimeRole}') THEN
                        EXECUTE 'GRANT USAGE ON SCHEMA public TO {$runtimeRole}';
                        EXECUTE 'GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$runtimeRole}';
                        EXECUTE 'GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$runtimeRole}';
                        EXECUTE 'GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA public TO {$runtimeRole}';
                    END IF;
                END
                \$\$;
            SQL);
        }
    }

    public function down(): void
    {
        $policies = [
            'memberships' => ['memberships_select_policy', 'memberships_insert_policy', 'memberships_update_policy', 'memberships_delete_policy'],
            'events' => ['events_select_policy', 'events_insert_policy', 'events_update_policy', 'events_delete_policy'],
            'registrations' => ['registrations_select_policy', 'registrations_insert_policy', 'registrations_update_policy', 'registrations_delete_policy'],
            'attendances' => ['attendances_select_policy', 'attendances_insert_policy', 'attendances_update_policy', 'attendances_delete_policy'],
            'registration_qr_tokens' => ['registration_qr_tokens_select_policy', 'registration_qr_tokens_insert_policy', 'registration_qr_tokens_update_policy', 'registration_qr_tokens_delete_policy'],
            'audit_logs' => ['audit_logs_select_policy', 'audit_logs_insert_policy', 'audit_logs_update_policy', 'audit_logs_delete_policy'],
            'notifications' => ['notifications_select_policy', 'notifications_insert_policy', 'notifications_update_policy', 'notifications_delete_policy'],
        ];

        foreach ($policies as $table => $tablePolicies) {
            foreach ($tablePolicies as $policy) {
                DB::statement("DROP POLICY IF EXISTS {$policy} ON {$table}");
            }
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }

        DB::statement('DROP FUNCTION IF EXISTS app_event_slug_exists(text)');
        DB::statement('DROP FUNCTION IF EXISTS app_user_has_registration(uuid)');
        DB::statement('DROP FUNCTION IF EXISTS app_current_user_id()');
        DB::statement('DROP FUNCTION IF EXISTS app_current_tenant_id()');
    }
};
