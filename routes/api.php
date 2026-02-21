<?php

use App\Http\Controllers\Api\V1\Admin\UserManagementController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');
        Route::post('/2fa/challenge', [AuthController::class, 'completeTwoFactorChallenge'])->middleware('throttle:auth');
        Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:auth');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');

        Route::get('/verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::post('/email/verification-notification', [AuthController::class, 'resendVerificationEmail'])
                ->middleware('throttle:6,1')
                ->name('verification.send');

            Route::prefix('2fa')->group(function () {
                Route::get('/setup', [TwoFactorController::class, 'setup']);
                Route::post('/enable', [TwoFactorController::class, 'enable']);
                Route::post('/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes']);
                Route::delete('/disable', [TwoFactorController::class, 'disable']);
            });
        });
    });

    Route::middleware(['auth:sanctum', 'verified'])->group(function () {
        Route::get('/health', fn () => response()->json([
            'success' => true,
            'message' => 'API is healthy.',
            'data' => ['timestamp' => now()->toIso8601String()],
        ]));

        Route::get('/admin/users', [UserManagementController::class, 'index'])
            ->middleware('permission:user.view');
    });
});
