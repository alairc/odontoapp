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
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Removes an exam request without results, with clinical.write, by any user
 * of the clinic, without a reason (D-082). The removal is logical and
 * audited; the request leaves the patient's record.
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class RemoveExamRequest
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamRequestsDesk $desk,
        private ExamRequestRepository $requests,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, EXAM_REQUEST_NOT_FOUND, VERSION_CONFLICT, EXAM_REQUEST_ANNULLED or EXAM_REQUEST_HAS_RESULTS
     */
    public function handle(Actor $actor, Uuid $requestId, int $version): void
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        $this->transactions->transactional(function () use ($actor, $requestId, $version): void {
            $request = $this->desk->get($requestId);
            $request->remove($version, $actor->userId, $this->clock->now());
            $this->requests->save($request);

            $this->audit->record(new AuditEntry('clinical.exam_request_removed', 'clinical.exam_request', $request->id(), $actor->userId, [
                'patient_id' => $request->patientId()->value,
            ]));
        });
    }
}
