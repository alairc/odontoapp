<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\LogIn\LogIn;
use OdontoApp\IdentityAccess\Application\LogIn\LogInCommand;
use OdontoApp\IdentityAccess\Application\LogIn\LoginThrottled;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\LoginRequest;

/**
 * POST /api/v1/auth/login: starts the session (204). The SPA then reads
 * GET /api/v1/me. A locked login answers 429 with Retry-After (RN-IAM-017).
 */
final readonly class LoginController
{
    public function __construct(private LogIn $logIn) {}

    public function __invoke(LoginRequest $request): Response
    {
        try {
            $this->logIn->handle(new LogInCommand(
                $request->string('email')->toString(),
                $request->string('password')->toString(),
                (string) $request->ip(),
                $request->has('captcha') ? $request->string('captcha.challenge')->toString() : null,
                $request->has('captcha') ? $request->string('captcha.solution')->toString() : null,
            ));
        } catch (LoginThrottled $locked) {
            throw new ThrottleRequestsException('Too many failed logins.', $locked, ['Retry-After' => (string) $locked->retryAfterSeconds]);
        }

        return new Response(status: 204);
    }
}
