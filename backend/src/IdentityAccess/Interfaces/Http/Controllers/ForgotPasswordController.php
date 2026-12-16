<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\LogIn\LoginThrottled;
use OdontoApp\IdentityAccess\Application\PasswordReset\RequestPasswordReset;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\ForgotPasswordRequest;

/**
 * POST /api/v1/auth/password/forgot: mails a reset link (RN-IAM-035). Always
 * 202, whether the e-mail logs in or not; 429 with Retry-After past the limit.
 */
final readonly class ForgotPasswordController
{
    public function __construct(private RequestPasswordReset $requestReset) {}

    public function __invoke(ForgotPasswordRequest $request): Response
    {
        try {
            $this->requestReset->handle($request->string('email')->toString(), (string) $request->ip());
        } catch (LoginThrottled $locked) {
            throw new ThrottleRequestsException('Too many password reset requests.', $locked, ['Retry-After' => (string) $locked->retryAfterSeconds]);
        }

        return new Response(status: 202);
    }
}
