<?php

use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\OrganizationEventController;
use App\Http\Controllers\Api\V1\OrganizationReservationController;
use App\Http\Controllers\Api\V1\PublicEventController;
use App\Http\Controllers\Api\V1\RegistrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json([
        'data' => [
            'status' => 'ok',
        ],
    ]));

    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/refresh', [AuthController::class, 'refresh']);

    Route::get('/events', [PublicEventController::class, 'index']);
    Route::get('/events/{slug}', [PublicEventController::class, 'show']);

    Route::middleware('jwt.auth')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/me', [MeController::class, 'show']);
        Route::patch('/me', [MeController::class, 'update']);
        Route::get('/me/registrations', [RegistrationController::class, 'myRegistrations']);

        Route::post('/events/{event}/registrations', [RegistrationController::class, 'store']);
        Route::post('/registrations/{registration}/cancel', [RegistrationController::class, 'cancel']);

        Route::get('/organizations', [OrganizationController::class, 'index']);
        Route::post('/organizations', [OrganizationController::class, 'store']);

        Route::middleware('tenant:owner,admin,operator')->group(function (): void {
            Route::get('/organizations/{organization}/summary', [OrganizationController::class, 'summary']);
            Route::get('/organizations/{organization}/events/{event}/reservations', [OrganizationReservationController::class, 'index']);
            Route::get('/organizations/{organization}/events/{event}/attendance', [AttendanceController::class, 'index']);
            Route::post('/organizations/{organization}/events/{event}/attendance', [AttendanceController::class, 'store']);
        });

        Route::middleware('tenant:owner,admin')->group(function (): void {
            Route::get('/organizations/{organization}/events', [OrganizationEventController::class, 'index']);
            Route::post('/organizations/{organization}/events', [OrganizationEventController::class, 'store']);
            Route::get('/organizations/{organization}/events/{event}', [OrganizationEventController::class, 'show']);
            Route::patch('/organizations/{organization}/events/{event}', [OrganizationEventController::class, 'update']);
            Route::post('/organizations/{organization}/events/{event}/publish', [OrganizationEventController::class, 'publish']);
            Route::post('/organizations/{organization}/events/{event}/close', [OrganizationEventController::class, 'close']);
            Route::post('/organizations/{organization}/events/{event}/cancel', [OrganizationEventController::class, 'cancel']);
        });
    });
});
