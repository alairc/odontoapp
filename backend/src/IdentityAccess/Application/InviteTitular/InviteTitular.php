<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\InviteTitular;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\Invitation\InvitationIssuer;
use OdontoApp\IdentityAccess\Application\Port\InvitationLetter;
use OdontoApp\IdentityAccess\Application\Port\InvitationMailer;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Invites the titular of an account (RN-IAM-010, RN-IAM-014): the user created
 * with the account. Called by the backoffice right after RegisterClinic, so the
 * clinic is read synchronously from Clinics (T-068). The titular's permissions
 * and the operator check come with the Authorizer (delivery 3).
 *
 * Runs inside the clinic's own tenant; the e-mail goes out after the commit.
 */
#[NoPermissionRequired(reason: 'Operator action of the backoffice; the operator is checked by the backoffice guard (ADR-0016, delivery 4).')]
final readonly class InviteTitular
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
     * @throws DomainException VALIDATION_FAILED, CLINIC_NOT_FOUND, TITULAR_ALREADY_EXISTS or EMAIL_IN_USE
     */
    public function handle(InviteTitularCommand $command): Uuid
    {
        [$email, $profile] = InvitationIssuer::invitee($command->email, $command->name, $command->kind, $command->agendaColor, $command->croNumber, $command->croState);

        $clinic = $this->clinics->find($command->clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $letter = $this->tenant->run(
            new Tenant($clinic->clinicId, $clinic->timeZone),
            fn (): InvitationLetter => $this->transactions->transactional(function () use ($clinic, $email, $profile, $command): InvitationLetter {
                if ($this->users->hasTitular()) {
                    throw self::titularExists();
                }

                return $this->issuer->issue($clinic->clinicId, $clinic->tradeName, $email, $profile, true, $command->invitedBy);
            }),
        );

        $this->mailer->send($letter);

        return $letter->invitationId;
    }

    public static function titularExists(): DomainException
    {
        return DomainException::conflict('TITULAR_ALREADY_EXISTS', 'Esta conta já tem um titular. A troca de titular é feita pelo backoffice.');
    }
}
