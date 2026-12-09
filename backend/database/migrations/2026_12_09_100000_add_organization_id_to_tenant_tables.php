<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_id_organization_id_unique UNIQUE (id, organization_id)');

        foreach (['registrations', 'attendances', 'registration_qr_tokens'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->uuid('organization_id')->nullable();
            });

            DB::statement(<<<SQL
                UPDATE {$tableName} child
                SET organization_id = e.organization_id
                FROM events e
                WHERE child.event_id = e.id
                  AND child.organization_id IS NULL
            SQL);

            DB::statement("ALTER TABLE {$tableName} ALTER COLUMN organization_id SET NOT NULL");

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->foreign('organization_id', "{$tableName}_organization_id_foreign")
                    ->references('id')
                    ->on('organizations')
                    ->cascadeOnDelete();
                $table->index('organization_id', "{$tableName}_organization_id_index");
                $table->foreign(['event_id', 'organization_id'], "{$tableName}_event_org_foreign")
                    ->references(['id', 'organization_id'])
                    ->on('events')
                    ->cascadeOnDelete();
            });
        }

        Schema::table('notifications', function (Blueprint $table): void {
            $table->uuid('organization_id')->nullable();
            $table->foreign('organization_id', 'notifications_organization_id_foreign')
                ->references('id')
                ->on('organizations')
                ->nullOnDelete();
            $table->index('organization_id', 'notifications_organization_id_index');
        });

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION sync_event_child_organization_id()
            RETURNS trigger
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
            BEGIN
                IF NEW.organization_id IS NULL THEN
                    SELECT organization_id
                    INTO NEW.organization_id
                    FROM events
                    WHERE id = NEW.event_id;
                END IF;

                RETURN NEW;
            END;
            $$
        SQL);

        foreach (['registrations', 'attendances', 'registration_qr_tokens'] as $tableName) {
            DB::statement(<<<SQL
                CREATE TRIGGER trg_{$tableName}_sync_organization_id
                BEFORE INSERT ON {$tableName}
                FOR EACH ROW
                EXECUTE FUNCTION sync_event_child_organization_id()
            SQL);
        }
    }

    public function down(): void
    {
        foreach (['registrations', 'attendances', 'registration_qr_tokens'] as $tableName) {
            DB::statement("DROP TRIGGER IF EXISTS trg_{$tableName}_sync_organization_id ON {$tableName}");
        }

        DB::statement('DROP FUNCTION IF EXISTS sync_event_child_organization_id()');

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropForeign('notifications_organization_id_foreign');
            $table->dropIndex('notifications_organization_id_index');
            $table->dropColumn('organization_id');
        });

        foreach (['registration_qr_tokens', 'attendances', 'registrations'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropForeign("{$tableName}_event_org_foreign");
                $table->dropForeign("{$tableName}_organization_id_foreign");
                $table->dropIndex("{$tableName}_organization_id_index");
                $table->dropColumn('organization_id');
            });
        }

        DB::statement('ALTER TABLE events DROP CONSTRAINT IF EXISTS events_id_organization_id_unique');
    }
};
