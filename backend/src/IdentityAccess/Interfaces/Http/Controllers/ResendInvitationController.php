<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\ManageInvitation\ResendInvitation;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/users/invitations/{invitation}/resend: a new link replaces the old one (201), with users.create. */
final readonly class ResendInvitationController
{
    public function __construct(
        private ResendInvitation $resendInvitation,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $invitation): JsonResponse
    {
        $sent = $this->resendInvitation->handle($this->actor->get(), new Uuid($invitation));

        return new JsonResponse(['data' => ['invitation_id' => $sent->invitationId->value, 'emailed' => $sent->emailed]], 201);
    }
}
