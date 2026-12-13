<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\AcceptInvitationController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\CaptchaController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ChangePasswordController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\InspectInvitationController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\LoginController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\LogoutController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\MeController;
use OdontoApp\Shared\Interfaces\Http\Middleware\ResolveTenant;

/*
 * Routes of IdentityAccess, under /api/v1 and the "api" group (ADR-0002 §2),
 * loaded by IdentityAccessServiceProvider.
 *
 * There is no public registration of a lone user (RN-IAM-010, CA-IAM-007): a
 * person becomes a user only through an invitation.
 *
 * The login and the invitation link enter the tenant of the account they resolve,
 * so they run without ResolveTenant (a request never holds two tenants).
 */

Route::get('auth/captcha', CaptchaController::class);
Route::post('auth/logout', LogoutController::class);

Route::withoutMiddleware([ResolveTenant::class])->group(function (): void {
    Route::post('auth/login', LoginController::class);
    Route::post('invitations/inspect', InspectInvitationController::class);
    Route::post('invitations/accept', AcceptInvitationController::class);
});

Route::middleware('auth')->group(function (): void {
    Route::get('me', MeController::class);
    Route::put('me/password', ChangePasswordController::class);
});
