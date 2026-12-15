<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\ManageInvitation\CancelInvitation;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/users/invitations/{invitation}: cancels an open invitation, with users.create (204). */
final readonly class CancelInvitationController
{
    public function __construct(
        private CancelInvitation $cancelInvitation,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $invitation): Response
    {
        $this->cancelInvitation->handle($this->actor->get(), new Uuid($invitation));

        return new Response(status: 204);
    }
}
