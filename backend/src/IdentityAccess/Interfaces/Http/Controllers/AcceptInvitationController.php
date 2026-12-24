<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\AcceptInvitation\AcceptInvitation;
use OdontoApp\IdentityAccess\Application\AcceptInvitation\AcceptInvitationCommand;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\AcceptInvitationRequest;

/** POST /api/v1/invitations/accept: creates the user (201); the person logs in next. */
final readonly class AcceptInvitationController
{
    public function __construct(private AcceptInvitation $acceptInvitation) {}

    public function __invoke(AcceptInvitationRequest $request): JsonResponse
    {
        $userId = $this->acceptInvitation->handle(new AcceptInvitationCommand(
            $request->string('token')->toString(),
            $request->string('password')->toString(),
            $request->string('password_confirmation')->toString(),
        ));

        return new JsonResponse(['data' => ['user_id' => $userId->value]], 201);
    }
}
