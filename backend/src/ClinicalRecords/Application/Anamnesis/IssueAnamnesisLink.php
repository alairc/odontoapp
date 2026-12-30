<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use DateTimeInterface;
use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkLetter;
use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkMailer;
use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLink;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkToken;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Issues a link for the patient to fill the anamnesis online (RN-PRO-016),
 * with clinical.write, by any user (D-081). It lasts the system setting
 * (72 hours) and revokes the patient's open link, if any (one open link per
 * patient, D-081). The URL comes back only now, since only the token's hash is
 * kept; it may also go by e-mail to the patient's address (RN-PRO-018), after
 * the link is stored; when it does not go out, the link stays valid (RN-NOT-006).
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class IssueAnamnesisLink
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicPatients $patients,
        private ClinicDirectory $clinics,
        private AnamnesisLinkRepository $links,
        private AnamnesisLinkMailer $mailer,
        private AnamnesisLinkSettings $settings,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return array{id: string, url: string, issued_at: string, expires_at: string, emailed_to: string|null, email_failed: bool}
     *
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND, ANAMNESIS_LINK_EMAIL_MISSING (on send_email) or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $patientId, bool $sendEmail): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        $contact = $this->patients->activeEmailContact($patientId)
            ?? throw DomainException::notFound('PATIENT_NOT_FOUND', 'Paciente não encontrado.');

        if ($sendEmail && $contact['email'] === null) {
            throw DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', new Violation('ANAMNESIS_LINK_EMAIL_MISSING', 'O paciente não tem e-mail no cadastro. Copie o link ou envie pelo WhatsApp.', 'send_email'));
        }

        $now = $this->clock->now();
        $token = AnamnesisLinkToken::generate();
        $link = AnamnesisLink::issue(Uuid::generate($this->clock), $this->tenant->clinicId(), $patientId, $token, $actor->userId, $now, $now->modify("+{$this->settings->validityHours} hours"));
        $email = $sendEmail ? $contact['email'] : null;

        $this->transactions->transactional(function () use ($actor, $link, $now, $email): void {
            $open = $this->links->openOf($link->patientId());

            if ($open !== null) {
                $open->revoke($actor->userId, $now);
                $this->links->save($open);
            }

            $this->links->save($link);

            $this->audit->record(new AuditEntry('clinical.anamnesis_link_issued', 'clinical.anamnesis_link', $link->id(), $actor->userId, [
                'patient_id' => $link->patientId()->value,
                'replaced_link_id' => $open?->id()->value,
                'emailed' => $email !== null,
            ]));
        });

        $emailed = $email !== null && $this->mailer->send(new AnamnesisLinkLetter(
            $email,
            AnamnesisLinkSettings::firstName($contact['name']),
            $this->clinics->find($this->tenant->clinicId())->tradeName ?? '',
            $this->settings->url($token->value),
            $link->expiresAt(),
        ));

        return [
            'id' => $link->id()->value,
            'url' => $this->settings->url($token->value),
            'issued_at' => $link->issuedAt()->format(DateTimeInterface::ATOM),
            'expires_at' => $link->expiresAt()->format(DateTimeInterface::ATOM),
            'emailed_to' => $emailed ? $email : null,
            'email_failed' => $email !== null && ! $emailed,
        ];
    }
}
