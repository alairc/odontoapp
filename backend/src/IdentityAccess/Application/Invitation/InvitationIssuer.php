<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Invitation;

use OdontoApp\IdentityAccess\Application\Port\CredentialDirectory;
use OdontoApp\IdentityAccess\Application\Port\InvitationLetter;
use OdontoApp\IdentityAccess\Domain\Invitation;
use OdontoApp\IdentityAccess\Domain\InvitationRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\InvitationToken;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Issues an invitation inside the current tenant and transaction (RN-IAM-010):
 * saves it with the token's hash, audits it and returns the letter to mail
 * after the commit. Shared by InviteTitular and InviteUser.
 */
final readonly class InvitationIssuer
{
    public function __construct(
        private InvitationRepository $invitations,
        private CredentialDirectory $credentials,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException EMAIL_IN_USE when the e-mail already logs in to a clinic (RN-IAM-011, D-027)
     */
    public function issue(Uuid $clinicId, string $clinicName, Email $email, MemberProfile $profile, bool $titular, ?Uuid $invitedBy): InvitationLetter
    {
        if ($this->credentials->emailInUse($email)) {
            throw self::emailInUse();
        }

        $token = InvitationToken::generate();
        $now = $this->clock->now();
        $invitation = Invitation::issue(Uuid::generate($this->clock), $clinicId, $token->hash(), $email, $profile, $titular, $invitedBy, Uuid::generate($this->clock), $now);

        $this->invitations->add($invitation);
        $invitation->releaseEvents();

        $this->audit->record(new AuditEntry(
            'identity.invitation_issued',
            'identity.invitation',
            $invitation->id(),
            $invitedBy,
            ['kind' => $profile->kind->value, 'titular' => $titular],
        ));

        return new InvitationLetter($invitation->id(), $email->value, $profile->name->value, $clinicName, $titular, $token->value, $invitation->expiresAt());
    }

    /**
     * The invitee as typed: every broken field at once (RN-GER-008).
     *
     * @return array{Email, MemberProfile}
     *
     * @throws DomainException VALIDATION_FAILED
     */
    public static function invitee(string $email, string $name, string $kind, ?string $agendaColor, ?string $croNumber, ?string $croState): array
    {
        $violations = new Violations;

        $parsedEmail = $violations->collect('email', static fn (): Email => new Email($email));
        $profile = $violations->collectAll(static fn (): MemberProfile => MemberProfile::fromInput($name, $kind, $agendaColor, $croNumber, $croState));

        $violations->throwIfAny();

        /** @var Email $parsedEmail */
        /** @var MemberProfile $profile */
        return [$parsedEmail, $profile];
    }

    public static function emailInUse(): DomainException
    {
        return DomainException::conflict('EMAIL_IN_USE', 'Este e-mail já tem acesso ao OdontoApp. Use outro e-mail.');
    }
}
