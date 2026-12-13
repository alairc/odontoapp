<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\InspectInvitation;

use OdontoApp\IdentityAccess\Application\Invitation\InvitationLinks;
use OdontoApp\IdentityAccess\Domain\Invitation;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use SensitiveParameter;

/**
 * Shows an invitation to whoever holds its link (RN-IAM-010). The token is the
 * credential: no login, no permission.
 */
#[NoPermissionRequired(reason: 'The invitation token is the credential (RN-IAM-010).')]
final readonly class InspectInvitation
{
    public function __construct(
        private InvitationLinks $links,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException INVITATION_NOT_FOUND, INVITATION_EXPIRED or INVITATION_ALREADY_USED
     */
    public function handle(#[SensitiveParameter] string $token): InvitationView
    {
        return $this->links->open($token, function (Invitation $invitation, string $clinicName): InvitationView {
            $invitation->assertUsable($this->clock->now());

            return new InvitationView(
                $invitation->profile()->name->value,
                $invitation->email()->value,
                $invitation->profile()->kind->value,
                $invitation->isForTitular(),
                $clinicName,
                // In the clinic's time zone: the Clock runs in the tenant opened by the link.
                $invitation->expiresAt()->setTimezone($this->clock->now()->getTimezone()),
            );
        });
    }
}
