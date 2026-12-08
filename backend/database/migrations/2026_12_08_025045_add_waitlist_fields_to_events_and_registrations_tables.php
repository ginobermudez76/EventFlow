<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->boolean('waitlist_enabled')->default(false);
        });

        Schema::table('registrations', function (Blueprint $table): void {
            $table->unsignedInteger('waitlist_position')->nullable();
            $table->timestampTz('promoted_at')->nullable();
        });

        DB::statement('ALTER TABLE registrations DROP CONSTRAINT registrations_status_check');
        DB::statement("ALTER TABLE registrations ADD CONSTRAINT registrations_status_check CHECK (status IN ('confirmed', 'cancelled', 'waitlisted'))");
        DB::statement('DROP INDEX registrations_active_unique');
        DB::statement("CREATE UNIQUE INDEX registrations_active_unique ON registrations (event_id, user_id) WHERE status IN ('confirmed', 'waitlisted')");
    }

    public function down(): void
    {
        DB::table('registrations')
            ->where('status', 'waitlisted')
            ->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        DB::statement('DROP INDEX registrations_active_unique');
        DB::statement("CREATE UNIQUE INDEX registrations_active_unique ON registrations (event_id, user_id) WHERE status = 'confirmed'");
        DB::statement('ALTER TABLE registrations DROP CONSTRAINT registrations_status_check');
        DB::statement("ALTER TABLE registrations ADD CONSTRAINT registrations_status_check CHECK (status IN ('confirmed', 'cancelled'))");

        Schema::table('registrations', function (Blueprint $table): void {
            $table->dropColumn(['waitlist_position', 'promoted_at']);
        });

        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn('waitlist_enabled');
        });
    }
};
