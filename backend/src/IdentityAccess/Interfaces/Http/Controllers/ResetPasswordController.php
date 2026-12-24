<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\PasswordReset\ResetPassword;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\AcceptInvitationRequest;

/** POST /api/v1/auth/password/reset: sets the new password of a reset link (204, RN-IAM-035). */
final readonly class ResetPasswordController
{
    public function __construct(private ResetPassword $reset) {}

    public function __invoke(AcceptInvitationRequest $request): Response
    {
        $this->reset->handle(
            $request->string('token')->toString(),
            $request->string('password')->toString(),
            $request->string('password_confirmation')->toString(),
        );

        return new Response(status: 204);
    }
}
