<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Anamnesis;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisAnswers;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Questionnaire;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Records a new version of a patient's anamnesis filled at the clinic, with
 * clinical.write, by any user (D-081): the answers of the current
 * questionnaire (RN-PRO-010), every one optional, and the patient's
 * declaration, required (RN-PRO-015). The new version becomes the current; the
 * old ones stay (RN-PRO-012).
 *
 * @phpstan-import-type AnamnesisData from AnamnesisView
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class RecordAnamnesis
{
    public function __construct(
        private Authorizer $authorizer,
        private AnamnesisDesk $desk,
        private AnamnesisRepository $anamneses,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  array<mixed>|null  $answers
     * @return AnamnesisData
     *
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND or VALIDATION_FAILED with every broken answer
     */
    public function handle(Actor $actor, Uuid $patientId, ?array $answers, bool $declared): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));
        $this->desk->assertActivePatient($patientId);

        $violations = new Violations;
        $filled = $violations->collect('answers', static fn (): AnamnesisAnswers => Questionnaire::current()->answers($answers ?? []));

        if (! $declared) {
            $violations->add(new Violation('ANAMNESIS_DECLARATION_REQUIRED', 'Marque a declaração de que as informações são verdadeiras.', 'declared'));
        }

        $violations->throwIfAny();

        /** @var AnamnesisAnswers $filled */
        $anamnesis = Anamnesis::fillAtClinic(Uuid::generate($this->clock), $this->tenant->clinicId(), $patientId, $filled, $actor->userId, $declared, $this->clock->now());

        return $this->transactions->transactional(function () use ($actor, $anamnesis): array {
            $this->anamneses->save($anamnesis);

            $this->audit->record(new AuditEntry('clinical.anamnesis_recorded', 'clinical.anamnesis', $anamnesis->id(), $actor->userId, [
                'patient_id' => $anamnesis->patientId()->value,
                'source' => $anamnesis->source()->value,
            ]));

            return $this->desk->view($anamnesis, $actor, true);
        });
    }
}
