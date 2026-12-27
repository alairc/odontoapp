<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequestRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Annuls an exam request with results, with clinical.write, by any user of
 * the clinic, with a reason (RN-PRO-023, D-082). It is never deleted: it
 * stays visible as annulled, with its files.
 *
 * @phpstan-import-type ExamRequestData from ExamRequestView
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class AnnulExamRequest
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
     * @return ExamRequestData
     *
     * @throws DomainException FORBIDDEN, EXAM_REQUEST_NOT_FOUND, VERSION_CONFLICT, EXAM_REQUEST_ANNULLED,
     *                         EXAM_REQUEST_WITHOUT_RESULTS or VALIDATION_FAILED (reason)
     */
    public function handle(Actor $actor, Uuid $requestId, int $version, ?string $reason): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        return $this->transactions->transactional(function () use ($actor, $requestId, $version, $reason): array {
            $request = $this->desk->get($requestId);

            $violations = new Violations;
            $why = $violations->collect('reason', static fn (): ChangeReason => new ChangeReason($reason ?? ''));
            $violations->throwIfAny();

            /** @var ChangeReason $why */
            $request->annul($version, $actor->userId, $why, $this->clock->now());
            $this->requests->save($request);

            $this->audit->record(new AuditEntry('clinical.exam_request_annulled', 'clinical.exam_request', $request->id(), $actor->userId, [
                'patient_id' => $request->patientId()->value,
            ]));

            return $this->desk->view($request);
        });
    }
}
