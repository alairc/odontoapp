<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ManageInvitation;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\IdentityAccess\Domain\InvitationRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Cancels an invitation not yet accepted (RN-IAM-036): its link stops working.
 * Who may invite may cancel (users.create). The titular's invitation belongs
 * to the backoffice (RN-BKO-021).
 */
#[RequiresPermission(Permissions::USERS_CREATE)]
final readonly class CancelInvitation
{
    public function __construct(
        private Authorizer $authorizer,
        private InvitationRepository $invitations,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, INVITATION_NOT_FOUND, INVITATION_ALREADY_USED or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $invitationId): void
    {
        $this->authorizer->check($actor, Permissions::of(Permissions::USERS_CREATE));

        $this->transactions->transactional(function () use ($actor, $invitationId): void {
            $invitation = ResendInvitation::memberInvitation($this->invitations, $invitationId);
            $invitation->revoke($this->clock->now());
            $this->invitations->save($invitation);

            $this->audit->record(new AuditEntry('identity.invitation_canceled', 'identity.invitation', $invitation->id(), $actor->userId, []));
        });
    }
}
