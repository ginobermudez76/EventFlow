<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentProcessesTest extends TestCase
{
    public function test_parallel_processes_competing_for_last_spots_never_oversell(): void
    {
        $org = Organization::create([
            'name' => 'Parallel Org',
            'slug' => 'parallel-org-'.Str::random(6),
            'status' => 'active',
        ]);

        $event = $this->inTenantContext($org->id, fn (): Event => Event::create([
            'organization_id' => $org->id,
            'title' => 'Parallel Race Event',
            'slug' => 'parallel-race-'.Str::random(6),
            'description' => 'Concurrent lock test.',
            'status' => Event::STATUS_PUBLISHED,
            'modality' => 'virtual',
            'visibility' => 'public',
            'timezone' => 'America/Guayaquil',
            'start_at' => now()->addDays(2),
            'end_at' => now()->addDays(2)->addHours(2),
            'capacity' => 2,
            'confirmed_count' => 0,
            'published_at' => now(),
        ]));

        $users = User::factory()->count(5)->create();

        try {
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
        } finally {
            $this->inTenantContext($org->id, fn () => $org->delete());
            User::query()->whereIn('id', $users->pluck('id'))->delete();
        }
    }
}
