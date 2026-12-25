<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\ForcePasswordController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\SessionSettingsController;
use App\Http\Controllers\Auth\SuperAdminSessionController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::get('login', [AuthenticatedSessionController::class, 'create'])
    ->name('login');

Route::get('login/challenge', [AuthenticatedSessionController::class, 'refreshChallenge'])
    ->name('login.challenge');

Route::post('login', [AuthenticatedSessionController::class, 'store']);

Route::get('super-admin', [SuperAdminSessionController::class, 'create'])
    ->name('superadmin.login');

Route::post('super-admin', [SuperAdminSessionController::class, 'store'])
    ->name('superadmin.login.store');

Route::get('two-factor-challenge', [TwoFactorController::class, 'challenge'])
    ->name('two-factor.challenge');

Route::post('two-factor-challenge', [TwoFactorController::class, 'verifyChallenge'])
    ->name('two-factor.verify');

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    // Phase 26.3 — forced password change (the only route reachable while the
    // EnforceLoginPolicy gate is holding the login; `password.force*` is
    // allow-listed there, everything else redirects here).
    Route::get('force-password', [ForcePasswordController::class, 'show'])
        ->name('password.force');
    Route::post('force-password', [ForcePasswordController::class, 'store'])
        ->name('password.force.store');

    Route::middleware(EnsureSuperAdmin::class)->group(function () {
        Route::get('profile/sessions', [SessionSettingsController::class, 'index'])
            ->name('profile.sessions.index');
        Route::delete('profile/sessions/others', [SessionSettingsController::class, 'revokeOtherSessions'])
            ->name('profile.sessions.revoke_others');
        Route::delete('profile/sessions/vault/{userId}', [SessionSettingsController::class, 'removeVaultAccount'])
            ->name('profile.sessions.vault_remove');
        Route::delete('profile/sessions/{sessionId}', [SessionSettingsController::class, 'revokeSingleSession'])
            ->name('profile.sessions.revoke_one');
    });

    Route::post('profile/two-factor', [TwoFactorController::class, 'enable'])
        ->name('two-factor.enable');
    Route::post('profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])
        ->name('two-factor.confirm');
    Route::delete('profile/two-factor', [TwoFactorController::class, 'disable'])
        ->name('two-factor.disable');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
