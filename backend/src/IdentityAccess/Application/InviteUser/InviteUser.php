<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\InviteUser;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\Invitation\InvitationIssuer;
use OdontoApp\IdentityAccess\Application\Port\InvitationLetter;
use OdontoApp\IdentityAccess\Application\Port\InvitationMailer;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A user of the clinic invites another person (RN-IAM-010); there is no
 * self-registration. Runs in the tenant of the request, so the inviter must be
 * a user of that clinic.
 *
 * The users.create permission (RN-IAM-020) is checked by the Authorizer, which
 * arrives in delivery 3 together with the HTTP route of this use case.
 */
final readonly class InviteUser
{
    public function __construct(
        private ClinicDirectory $clinics,
        private UserRepository $users,
        private InvitationIssuer $issuer,
        private InvitationMailer $mailer,
        private TenantContext $tenant,
        private TransactionManager $transactions,
    ) {}

    /**
     * @return Uuid the invitation's ID
     *
     * @throws DomainException VALIDATION_FAILED, USER_NOT_FOUND or EMAIL_IN_USE
     */
    public function handle(InviteUserCommand $command): Uuid
    {
        [$email, $profile] = InvitationIssuer::invitee($command->email, $command->name, $command->kind, $command->agendaColor, $command->croNumber, $command->croState);

        $clinicId = $this->tenant->clinicId();
        $clinic = $this->clinics->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $letter = $this->transactions->transactional(function () use ($command, $clinic, $email, $profile): InvitationLetter {
            // Under RLS, an inviter of another clinic is simply not found.
            $this->users->get($command->invitedBy);

            return $this->issuer->issue($clinic->clinicId, $clinic->tradeName, $email, $profile, false, $command->invitedBy);
        });

        $this->mailer->send($letter);

        return $letter->invitationId;
    }
}
