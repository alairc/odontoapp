<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One exam request, with clinical.view (PRD-004 §3). Reading it is audited,
 * without its content (RN-GER-009, ADR-0010).
 *
 * @phpstan-import-type ExamRequestData from ExamRequestView
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class ShowExamRequest
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamRequestsDesk $desk,
        private AuditTrail $audit,
    ) {}

    /**
     * @return ExamRequestData
     *
     * @throws DomainException FORBIDDEN or EXAM_REQUEST_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $requestId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));

        $request = $this->desk->get($requestId);

        $this->audit->record(new AuditEntry('clinical.exam_request_viewed', 'clinical.exam_request', $request->id(), $actor->userId, [
            'patient_id' => $request->patientId()->value,
        ]));

        return $this->desk->view($request);
    }
}
