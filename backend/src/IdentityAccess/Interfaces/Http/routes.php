<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\AcceptInvitationController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\CancelInvitationController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\CaptchaController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ChangePasswordController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ChangeUserKindController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ChangeUserPermissionsController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ForgotPasswordController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\InspectInvitationController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\InspectPasswordResetController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\InviteUserController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ListProfessionalsController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ListUsersController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\LoginController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\LogoutController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\MeController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\MyPermissionsController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\PermissionCatalogController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ReactivateUserController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\RemoveUserController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ResendInvitationController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ResetPasswordController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\UpdateUserProfileController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\UserPermissionsController;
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
// The site only reaches /api/v1/public (docker/frontend), and its sign-up asks for the same captcha (RN-ASS-023).
Route::get('public/captcha', CaptchaController::class);
Route::post('auth/logout', LogoutController::class);

Route::withoutMiddleware([ResolveTenant::class])->group(function (): void {
    Route::post('auth/login', LoginController::class);
    Route::post('auth/password/forgot', ForgotPasswordController::class);
    Route::post('auth/password/inspect', InspectPasswordResetController::class);
    Route::post('auth/password/reset', ResetPasswordController::class);
    Route::post('invitations/inspect', InspectInvitationController::class);
    Route::post('invitations/accept', AcceptInvitationController::class);
});

Route::middleware('auth')->group(function (): void {
    Route::get('me', MeController::class);
    Route::put('me/password', ChangePasswordController::class);
    Route::get('me/permissions', MyPermissionsController::class);
    Route::get('permissions', PermissionCatalogController::class);
    Route::get('users', ListUsersController::class);
    Route::get('professionals', ListProfessionalsController::class);
    Route::delete('users/{user}', RemoveUserController::class);
    Route::post('users/{user}/reactivation', ReactivateUserController::class);
    Route::post('users/invitations', InviteUserController::class);
    Route::delete('users/invitations/{invitation}', CancelInvitationController::class);
    Route::post('users/invitations/{invitation}/resend', ResendInvitationController::class);
    Route::get('users/{user}/permissions', UserPermissionsController::class);
    Route::put('users/{user}/permissions', ChangeUserPermissionsController::class);
    Route::put('users/{user}/kind', ChangeUserKindController::class);
    Route::put('users/{user}/profile', UpdateUserProfileController::class);
});
