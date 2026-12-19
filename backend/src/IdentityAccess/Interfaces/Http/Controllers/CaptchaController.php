<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\Captcha\IssueCaptcha;
use OdontoApp\Shared\Interfaces\Http\Iso8601;

/** GET /api/v1/auth/captcha: a proof-of-work challenge for the login (D-032). */
final readonly class CaptchaController
{
    public function __construct(private IssueCaptcha $issueCaptcha) {}

    public function __invoke(): JsonResponse
    {
        $challenge = $this->issueCaptcha->handle();

        return new JsonResponse(['data' => [
            'challenge' => $challenge->challenge,
            'difficulty' => $challenge->difficulty,
            'expires_at' => Iso8601::utc($challenge->expiresAt),
        ]], 200, ['Cache-Control' => 'no-store']);
    }
}
