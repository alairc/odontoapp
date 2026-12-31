<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\InviteTitular;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\Invitation\InvitationIssuer;
use OdontoApp\IdentityAccess\Application\Invitation\SentInvitation;
use OdontoApp\IdentityAccess\Application\Port\InvitationLetter;
use OdontoApp\IdentityAccess\Application\Port\InvitationMailer;
use OdontoApp\IdentityAccess\Domain\InvitationRepository;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Invites the titular of an account (RN-IAM-010, RN-IAM-014), from the
 * backoffice only: right after the account is created (RN-BKO-020) or again
 * while the titular has not accepted (RN-BKO-025). A new invitation revokes the
 * pending one, so only the last link works; the name and e-mail may be fixed.
 *
 * The clinic is read synchronously from Clinics (T-068). Runs inside the
 * clinic's own tenant; the e-mail goes out after the commit.
 */
#[RequiresOperator]
final readonly class InviteTitular
{
    public function __construct(
        private ClinicDirectory $clinics,
        private UserRepository $users,
        private InvitationRepository $invitations,
        private InvitationIssuer $issuer,
        private InvitationMailer $mailer,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private TransactionManager $transactions,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, CLINIC_NOT_FOUND, TITULAR_ALREADY_EXISTS or EMAIL_IN_USE
     */
    public function handle(InviteTitularCommand $command): SentInvitation
    {
        $operator = $this->operators->operatorId();

        [$email, $profile] = InvitationIssuer::invitee($command->email, $command->name, $command->kind, $command->agendaColor, $command->croNumber, $command->croState);

        $clinic = $this->clinics->find($command->clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $letter = $this->tenant->run(
            new Tenant($clinic->clinicId, $clinic->timeZone),
            fn (): InvitationLetter => $this->transactions->transactional(function () use ($clinic, $email, $profile, $operator): InvitationLetter {
                if ($this->users->hasTitular()) {
                    throw self::titularExists();
                }

                foreach ($this->invitations->pendingForTitular() as $pending) {
                    $pending->revoke($this->clock->now());
                    $this->invitations->save($pending);
                    $this->audit->record(new AuditEntry('identity.invitation_revoked', 'identity.invitation', $pending->id(), $operator));
                }

                return $this->issuer->issue($clinic->clinicId, $clinic->tradeName, $email, $profile, true, $operator);
            }),
        );

        return new SentInvitation($letter->invitationId, $this->mailer->send($command->welcome === null ? $letter : $letter->asWelcome($command->welcome)));
    }

    public static function titularExists(): DomainException
    {
        return DomainException::conflict('TITULAR_ALREADY_EXISTS', 'Esta conta já tem um titular. A troca de titular é feita pelo backoffice.');
    }
}
