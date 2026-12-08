<?php

namespace Tests\Feature;

use App\Exceptions\ConflictException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ApiProblemDetailsTest extends TestCase
{
    public function test_health_endpoint_returns_data_and_correlation_id(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonPath('data.status', 'ok');

        $correlationId = $response->headers->get('X-Correlation-Id');
        $this->assertNotNull($correlationId);
        $this->assertTrue(Str::isUuid($correlationId));
    }

    public function test_incoming_valid_correlation_id_is_preserved(): void
    {
        $uuid = (string) Str::uuid();

        $response = $this->withHeaders(['X-Correlation-Id' => $uuid])
            ->getJson('/api/v1/health');

        $response->assertOk()
            ->assertHeader('X-Correlation-Id', $uuid);
    }

    public function test_not_found_returns_rfc9457_problem_details(): void
    {
        $response = $this->getJson('/api/v1/non-existent-resource');

        $response->assertStatus(404)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonStructure(['type', 'title', 'status', 'detail', 'instance', 'correlation_id'])
            ->assertJsonPath('status', 404);
    }

    public function test_validation_error_returns_rfc9457_with_field_errors(): void
    {
        Route::post('/api/v1/_test/validate', function (Request $request): void {
            $request->validate([
                'email' => ['required', 'email'],
            ]);
        });

        $response = $this->postJson('/api/v1/_test/validate', []);

        $response->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonStructure(['type', 'title', 'status', 'detail', 'instance', 'correlation_id', 'errors' => ['email']])
            ->assertJsonPath('status', 422);
    }

    public function test_conflict_exception_returns_rfc9457_409(): void
    {
        Route::post('/api/v1/_test/conflict', function (): void {
            throw new ConflictException(
                message: 'No hay cupos disponibles para este evento.',
                slug: 'registration-capacity-reached',
                title: 'Registration capacity reached',
            );
        });

        $response = $this->postJson('/api/v1/_test/conflict');

        $response->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('type', 'https://api.eventflow.example/problems/registration-capacity-reached')
            ->assertJsonPath('status', 409)
            ->assertJsonPath('detail', 'No hay cupos disponibles para este evento.');
    }

    public function test_unexpected_exception_does_not_leak_internal_details(): void
    {
        Route::get('/api/v1/_test/boom', function (): void {
            throw new RuntimeException('SQLSTATE[42P01]: SELECT * FROM users WHERE secret=1');
        });

        $response = $this->getJson('/api/v1/_test/boom');

        $response->assertStatus(500)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 500)
            ->assertJsonPath('detail', 'Ocurrió un error interno inesperado.');

        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        $this->assertStringNotContainsString('secret=1', $response->getContent());
    }
}
