<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileRepository;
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
 * Removes a result file, with clinical.write, by any user of the clinic
 * (D-082). The removal is logical and audited; the object stays for the legal
 * period and keeps counting in the quota (RN-PRO-033, RN-ASS-009). The files
 * of an annulled request stay (T-210).
 *
 * @phpstan-import-type ExamRequestData from ExamRequestView
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class RemoveExamFile
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamRequestsDesk $desk,
        private ExamRequestRepository $requests,
        private ExamFileRepository $files,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return ExamRequestData the request with the files left
     *
     * @throws DomainException FORBIDDEN, EXAM_FILE_NOT_FOUND, EXAM_REQUEST_NOT_FOUND or EXAM_REQUEST_ANNULLED
     */
    public function handle(Actor $actor, Uuid $fileId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        return $this->transactions->transactional(function () use ($actor, $fileId): array {
            $file = $this->files->get($fileId);
            $request = $this->desk->getForUpdate($file->requestId());
            $request->detachResult();
            $file->remove($actor->userId, $this->clock->now());
            $this->requests->save($request);
            $this->files->save($file);

            $this->audit->record(new AuditEntry('clinical.exam_file_removed', 'clinical.exam_file', $file->id(), $actor->userId, [
                'patient_id' => $file->patientId()->value,
                'request_id' => $file->requestId()->value,
            ]));

            return $this->desk->view($request);
        });
    }
}
