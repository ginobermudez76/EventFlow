<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\User;
use App\Services\Cache\EventFlowCache;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Creates repeatable local demo data under PostgreSQL RLS. Never used as production defaults. */
class EventFlowDemoSeeder extends Seeder
{
    public function run(): void
    {
        $rls = app(PostgresRlsContext::class);
        $cache = app(EventFlowCache::class);

        $password = Hash::make((string) env('EVENTFLOW_DEMO_PASSWORD', 'ChangeMe123!'));
        $owner = User::query()->firstOrCreate(['email' => 'owner@eventflow.test'], [
            'first_name' => 'Olivia', 'last_name' => 'Organizadora', 'password' => $password, 'status' => 'active',
        ]);
        $participant = User::query()->firstOrCreate(['email' => 'participante@eventflow.test'], [
            'first_name' => 'Pablo', 'last_name' => 'Participante', 'password' => $password, 'status' => 'active',
        ]);
        $organization = Organization::query()->firstOrCreate(['slug' => 'eventflow-demo'], [
            'name' => 'EventFlow Demo', 'status' => 'active',
        ]);

        $rls->run(null, $organization->id, function () use ($owner, $participant, $organization): void {
            Membership::query()->firstOrCreate(['user_id' => $owner->id, 'organization_id' => $organization->id], [
                'role' => Membership::ROLE_OWNER, 'status' => 'active',
            ]);

            $event = Event::query()->firstOrCreate(['slug' => 'encuentro-de-comunidad-eventflow'], [
                'organization_id' => $organization->id,
                'title' => 'Encuentro de comunidad EventFlow',
                'description' => 'Un encuentro de demostración para revisar el flujo de publicación, reservas, lista de espera y asistencia.',
                'status' => Event::STATUS_PUBLISHED,
                'modality' => 'in_person', 'visibility' => 'public', 'location' => 'Quito, Ecuador',
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(14), 'end_at' => now()->addDays(14)->addHours(3),
                'registration_opens_at' => now()->subDay(), 'registration_closes_at' => now()->addDays(13),
                'capacity' => 30, 'confirmed_count' => 1, 'waitlist_enabled' => true,
                'published_at' => now(),
            ]);

            Registration::query()->firstOrCreate(['event_id' => $event->id, 'user_id' => $participant->id], [
                'organization_id' => $organization->id,
                'status' => Registration::STATUS_CONFIRMED,
                'registered_at' => now(),
            ]);
        });

        $this->seedOrganization($rls, 'andina-tech', 'Andina Tech', [
            ['email' => 'owner@andina.test', 'first_name' => 'Carla', 'last_name' => 'Quispe', 'role' => Membership::ROLE_OWNER],
            ['email' => 'admin@andina.test', 'first_name' => 'Marco', 'last_name' => 'Cedeño', 'role' => Membership::ROLE_ADMIN],
            ['email' => 'operator@andina.test', 'first_name' => 'Lucía', 'last_name' => 'Morán', 'role' => Membership::ROLE_OPERATOR],
        ], [
            'slug' => 'foro-innovacion-andina',
            'title' => 'Foro de Innovación Andina',
            'description' => 'Encuentro regional para equipos de producto y tecnología de la Sierra.',
            'modality' => 'in_person', 'location' => 'Cuenca, Ecuador',
            'capacity' => 80,
        ]);

        $this->seedOrganization($rls, 'costa-norte-dev', 'Costa Norte Dev', [
            ['email' => 'owner@costa.test', 'first_name' => 'Diego', 'last_name' => 'Salazar', 'role' => Membership::ROLE_OWNER],
        ], [
            'slug' => 'charlas-cloud-costa',
            'title' => 'Charlas Cloud Costa',
            'description' => 'Serie mensual de charlas técnicas sobre nube e infraestructura.',
            'modality' => 'virtual', 'location' => null,
            'capacity' => null,
        ]);

        $cache->invalidatePublicCatalog();
        $cache->invalidateOrganizationSummary($organization->id);
    }

    /** @param array<int, array{email: string, first_name: string, last_name: string, role: string}> $members */
    private function seedOrganization(
        PostgresRlsContext $rls,
        string $slug,
        string $name,
        array $members,
        array $eventData,
    ): void {
        $organization = Organization::query()->firstOrCreate(['slug' => $slug], [
            'name' => $name, 'status' => 'active',
        ]);

        $users = [];
        foreach ($members as $member) {
            $users[] = [
                'user' => User::query()->firstOrCreate(['email' => $member['email']], [
                    'first_name' => $member['first_name'],
                    'last_name' => $member['last_name'],
                    'password' => Hash::make((string) env('EVENTFLOW_DEMO_PASSWORD', 'ChangeMe123!')),
                    'status' => 'active',
                ]),
                'role' => $member['role'],
            ];
        }

        $rls->run(null, $organization->id, function () use ($organization, $users, $eventData): void {
            foreach ($users as $entry) {
                Membership::query()->firstOrCreate(['user_id' => $entry['user']->id, 'organization_id' => $organization->id], [
                    'role' => $entry['role'], 'status' => 'active',
                ]);
            }

            Event::query()->firstOrCreate(['slug' => $eventData['slug']], [
                'organization_id' => $organization->id,
                'title' => $eventData['title'],
                'description' => $eventData['description'],
                'status' => Event::STATUS_PUBLISHED,
                'modality' => $eventData['modality'],
                'visibility' => 'public',
                'location' => $eventData['location'],
                'timezone' => 'America/Guayaquil',
                'start_at' => now()->addDays(21),
                'end_at' => now()->addDays(21)->addHours(4),
                'registration_opens_at' => now()->subDay(),
                'registration_closes_at' => now()->addDays(20),
                'capacity' => $eventData['capacity'],
                'confirmed_count' => 0,
                'waitlist_enabled' => true,
                'published_at' => now(),
            ]);
        });
    }
}
