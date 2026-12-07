<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->text('description');
            $table->string('cover_image_url', 500)->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('modality', 20);
            $table->string('visibility', 20)->default('public');
            $table->string('location', 255)->nullable();
            $table->string('timezone', 64)->default('America/Guayaquil');
            $table->timestampTz('start_at');
            $table->timestampTz('end_at');
            $table->timestampTz('registration_opens_at')->nullable();
            $table->timestampTz('registration_closes_at')->nullable();
            $table->integer('capacity')->nullable();
            $table->integer('confirmed_count')->default(0);
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['status', 'visibility', 'start_at']);
        });

        DB::statement("ALTER TABLE events ADD CONSTRAINT events_status_check CHECK (status IN ('draft', 'published', 'closed', 'cancelled'))");
        DB::statement("ALTER TABLE events ADD CONSTRAINT events_modality_check CHECK (modality IN ('in_person', 'virtual', 'hybrid'))");
        DB::statement("ALTER TABLE events ADD CONSTRAINT events_visibility_check CHECK (visibility IN ('public', 'private', 'unlisted'))");
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_dates_check CHECK (end_at > start_at)');
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_capacity_check CHECK (capacity IS NULL OR capacity >= 1)');
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_confirmed_count_check CHECK (confirmed_count >= 0)');
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_capacity_bound_check CHECK (capacity IS NULL OR confirmed_count <= capacity)');
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_reg_window_check CHECK (registration_opens_at IS NULL OR registration_closes_at IS NULL OR registration_closes_at >= registration_opens_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
