<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequestRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The exam requests of a patient, newest day first, annulled ones included
 * and removed ones left out, with clinical.view (PRD-004 §3). Reading the
 * record is audited, without its content (RN-GER-009, ADR-0010).
 *
 * @phpstan-import-type ExamRequestData from ExamRequestView
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class ListExamRequests
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamRequestsDesk $desk,
        private ExamRequestRepository $requests,
        private AuditTrail $audit,
    ) {}

    /**
     * @return list<ExamRequestData>
     *
     * @throws DomainException FORBIDDEN or PATIENT_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $patientId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));
        $this->desk->assertActivePatient($patientId);

        $list = $this->desk->list($this->requests->ofPatient($patientId));

        $this->audit->record(new AuditEntry('clinical.exam_requests_viewed', 'patients.patient', $patientId, $actor->userId, [
            'requests' => count($list),
        ]));

        return $list;
    }
}
