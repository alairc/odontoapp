<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ManageInvitation;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\Invitation\InvitationIssuer;
use OdontoApp\IdentityAccess\Application\Invitation\SentInvitation;
use OdontoApp\IdentityAccess\Application\Plan\SeatGuard;
use OdontoApp\IdentityAccess\Application\Port\InvitationLetter;
use OdontoApp\IdentityAccess\Application\Port\InvitationMailer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\IdentityAccess\Domain\Invitation;
use OdontoApp\IdentityAccess\Domain\InvitationRepository;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Sends a pending or expired invitation again (RN-IAM-010): the old link stops
 * working and a new one, valid for 72 h, goes to the same person with the same
 * data. Needs users.create, like inviting. A pending invitation keeps its seat
 * of the plan; an expired one had lost it and needs another (RN-ASS-008).
 */
#[RequiresPermission(Permissions::USERS_CREATE)]
final readonly class ResendInvitation
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicDirectory $clinics,
        private InvitationRepository $invitations,
        private InvitationIssuer $issuer,
        private SeatGuard $seats,
        private InvitationMailer $mailer,
        private TenantContext $tenant,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, INVITATION_NOT_FOUND, INVITATION_ALREADY_USED, PLAN_LIMIT_REACHED, EMAIL_IN_USE or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $invitationId): SentInvitation
    {
        $this->authorizer->check($actor, Permissions::of(Permissions::USERS_CREATE));

        $clinic = $this->clinics->find($this->tenant->clinicId())
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $letter = $this->transactions->transactional(function () use ($actor, $invitationId, $clinic): InvitationLetter {
            $old = self::memberInvitation($this->invitations, $invitationId);
            $old->revoke($this->clock->now());
            $this->invitations->save($old);

            if ($old->expiresAt() <= $this->clock->now()) {
                $this->seats->assertRoomForMember($old->profile()->kind);
            }

            return $this->issuer->issue($clinic->clinicId, $clinic->tradeName, $old->email(), $old->profile(), false, $actor->userId);
        });

        return new SentInvitation($letter->invitationId, $this->mailer->send($letter));
    }

    /**
     * An invitation of a member of the clinic; the titular's is the backoffice's
     * (RN-BKO-021) and reads as not found here.
     *
     * @throws DomainException INVITATION_NOT_FOUND
     */
    public static function memberInvitation(InvitationRepository $invitations, Uuid $id): Invitation
    {
        $invitation = $invitations->get($id);

        if ($invitation->isForTitular()) {
            throw DomainException::notFound('INVITATION_NOT_FOUND', 'Convite não encontrado.');
        }

        return $invitation;
    }
}
