<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentCacheAndReservationTest extends TestCase
{
    public function test_warm_cached_availability_never_allows_overselling_under_parallel_concurrency(): void
    {
        $org = Organization::create(['name' => 'Cache Race Org', 'slug' => 'cache-race-'.Str::random(5), 'status' => 'active']);
        $event = $this->inTenantContext($org->id, fn (): Event => Event::create([
            'organization_id' => $org->id,
            'title' => 'Cache Race Event',
            'slug' => 'cache-race-evt-'.Str::random(6),
            'description' => 'Warm cache vs concurrent reserve.',
            'status' => Event::STATUS_PUBLISHED,
            'modality' => 'virtual',
            'visibility' => 'public',
            'timezone' => 'America/Guayaquil',
            'start_at' => now()->addDays(2),
            'end_at' => now()->addDays(2)->addHour(),
            'capacity' => 2,
            'confirmed_count' => 0,
            'published_at' => now(),
        ]));

        $users = User::factory()->count(5)->create();

        try {
            // Warm public catalog cache showing confirmed_count = 0
            $response = $this->getJson('/api/v1/events')->assertOk();
            $cachedItem = collect($response->json('data'))->firstWhere('id', $event->id);
            $this->assertNotNull($cachedItem);
            $this->assertSame(0, $cachedItem['confirmed_count']);

            $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$user = App\Models\User::findOrFail($argv[1]);
try {
    app(App\Services\Registrations\RegistrationService::class)->reserve($user, $argv[2]);
    echo 'OK';
} catch (App\Exceptions\ConflictException $e) {
    echo 'CONFLICT';
}
PHP;

            $processes = [];
            foreach ($users as $user) {
                $process = new Process(['php', '-r', $script, $user->id, $event->id], base_path());
                $process->start();
                $processes[] = $process;
            }

            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $results[] = trim($process->getOutput());
            }

            $counts = array_count_values($results);
            $this->assertSame(2, $counts['OK'] ?? 0, 'Outputs: '.implode(', ', $results));
            $this->assertSame(3, $counts['CONFLICT'] ?? 0, 'Outputs: '.implode(', ', $results));
            $this->assertSame(2, $event->fresh()->confirmed_count);
            $this->assertSame(2, $this->inTenantContext($org->id, fn (): int => Registration::query()->where('event_id', $event->id)->where('status', 'confirmed')->count()));

            $refreshed = $this->getJson('/api/v1/events')->assertOk();
            $refreshedItem = collect($refreshed->json('data'))->firstWhere('id', $event->id);
            $this->assertNotNull($refreshedItem);
            $this->assertSame(2, $refreshedItem['confirmed_count']);
        } finally {
            $this->inTenantContext($org->id, fn () => $org->delete());
            User::query()->whereIn('id', $users->pluck('id'))->delete();
        }
    }
}
