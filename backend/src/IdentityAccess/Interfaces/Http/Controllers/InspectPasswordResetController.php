<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\PasswordReset\InspectPasswordReset;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\InvitationTokenRequest;

/** POST /api/v1/auth/password/inspect: whether a reset link still works, with the first name (RN-IAM-035). */
final readonly class InspectPasswordResetController
{
    public function __construct(private InspectPasswordReset $inspect) {}

    public function __invoke(InvitationTokenRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => ['name' => $this->inspect->handle($request->string('token')->toString())]], 200, ['Cache-Control' => 'no-store']);
    }
}
