<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\InviteUser\InviteUser;
use OdontoApp\IdentityAccess\Application\InviteUser\InviteUserCommand;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\InviteUserRequest;

/** POST /api/v1/users/invitations: invites a person to the clinic (201), with users.create (RN-IAM-010). */
final readonly class InviteUserController
{
    public function __construct(
        private InviteUser $inviteUser,
        private CurrentActor $actor,
    ) {}

    public function __invoke(InviteUserRequest $request): JsonResponse
    {
        $sent = $this->inviteUser->handle(new InviteUserCommand(
            $this->actor->get(),
            $request->string('email')->toString(),
            $request->string('name')->toString(),
            $request->string('kind')->toString(),
            $request->filled('agenda_color') ? $request->string('agenda_color')->toString() : null,
            $request->filled('cro_number') ? $request->string('cro_number')->toString() : null,
            $request->filled('cro_state') ? $request->string('cro_state')->toString() : null,
        ));

        return new JsonResponse(['data' => ['invitation_id' => $sent->invitationId->value, 'emailed' => $sent->emailed]], 201);
    }
}
