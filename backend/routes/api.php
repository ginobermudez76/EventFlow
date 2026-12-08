<?php

use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\OrganizationEventController;
use App\Http\Controllers\Api\V1\OrganizationMembershipController;
use App\Http\Controllers\Api\V1\OrganizationReservationController;
use App\Http\Controllers\Api\V1\PublicEventController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\WaitlistController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json([
        'data' => [
            'status' => 'ok',
        ],
    ]));

    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::post('/auth/refresh', [AuthController::class, 'refresh'])->middleware('throttle:20,1');
    Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('throttle:20,1');

    Route::get('/events', [PublicEventController::class, 'index']);
    Route::get('/events/{slug}', [PublicEventController::class, 'show']);

    Route::middleware('jwt.auth')->group(function (): void {
        Route::get('/me', [MeController::class, 'show']);
        Route::patch('/me', [MeController::class, 'update']);
        Route::get('/me/registrations', [RegistrationController::class, 'myRegistrations']);
        Route::get('/me/notifications', [NotificationController::class, 'index']);
        Route::patch('/me/notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('/me/notifications/{notification}/read', [NotificationController::class, 'markRead']);

        Route::post('/events/{event}/registrations', [RegistrationController::class, 'store']);
        Route::post('/registrations/{registration}/cancel', [RegistrationController::class, 'cancel']);
        Route::post('/registrations/{registration}/qr', [RegistrationController::class, 'qr']);

        Route::get('/organizations', [OrganizationController::class, 'index']);
        Route::post('/organizations', [OrganizationController::class, 'store']);

        Route::middleware('tenant:owner,admin,operator')->group(function (): void {
            Route::get('/organizations/{organization}/summary', [OrganizationController::class, 'summary']);
            Route::get('/organizations/{organization}/events/{event}/reservations', [OrganizationReservationController::class, 'index']);
            Route::get('/organizations/{organization}/events/{event}/attendance', [AttendanceController::class, 'index']);
            Route::post('/organizations/{organization}/events/{event}/attendance', [AttendanceController::class, 'store']);
        });

        Route::middleware('tenant:owner,admin')->group(function (): void {
            Route::get('/organizations/{organization}/memberships', [OrganizationMembershipController::class, 'index']);
            Route::post('/organizations/{organization}/memberships', [OrganizationMembershipController::class, 'store']);
            Route::patch('/organizations/{organization}/memberships/{membership}', [OrganizationMembershipController::class, 'update']);
            Route::delete('/organizations/{organization}/memberships/{membership}', [OrganizationMembershipController::class, 'destroy']);
            Route::get('/organizations/{organization}/audit-logs', [AuditLogController::class, 'index']);
            Route::post('/organizations/{organization}/events/{event}/waitlist/{registration}/promote', [WaitlistController::class, 'promote']);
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
