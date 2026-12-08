<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Creates repeatable local demo data. Never used as production defaults. */
class EventFlowDemoSeeder extends Seeder
{
    public function run(): void
    {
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
            'status' => Registration::STATUS_CONFIRMED, 'registered_at' => now(),
        ]);
    }
}
