<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroupRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequest;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequestRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\RequestedExam;
use OdontoApp\ClinicalRecords\Domain\ValueObject\RequestDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\RequestNote;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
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
 * Requests exams for a patient, with clinical.write, by any user of the
 * clinic (D-082): the requesting Professional (by default the user, when a
 * Professional, D-074), the day (not in the future), the active exams of the
 * catalog marked (at least one, the names copied) and an optional note
 * (RN-PRO-021).
 *
 * @phpstan-import-type ExamRequestData from ExamRequestView
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class RequestExams
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicProfessionals $professionals,
        private ExamRequestsDesk $desk,
        private ExamGroupRepository $catalog,
        private ExamRequestRepository $requests,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  list<string>|null  $examIds
     * @return ExamRequestData
     *
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $patientId, ?string $requesterId, ?string $date, ?array $examIds, ?string $note): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        $this->desk->assertActivePatient($patientId);

        $violations = new Violations;
        $requester = $this->requester($actor, $requesterId, $violations);
        $today = $this->desk->today();
        $requestedOn = $violations->collect('date', static fn (): RequestDate => new RequestDate($date ?? '', $today));
        $exams = $this->exams($examIds ?? [], $violations);
        $requestNote = $violations->collect('note', static fn (): ?RequestNote => RequestNote::fromInput($note));
        $violations->throwIfAny();

        /** @var Uuid $requester */
        /** @var RequestDate $requestedOn */
        /** @var list<RequestedExam> $exams */
        /** @var RequestNote|null $requestNote */
        $request = ExamRequest::request(Uuid::generate($this->clock), $this->tenant->clinicId(), $patientId, $requester, $requestedOn, $exams, $requestNote, $actor->userId, $this->clock->now());

        return $this->transactions->transactional(function () use ($actor, $request): array {
            $this->requests->save($request);

            $this->audit->record(new AuditEntry('clinical.exams_requested', 'clinical.exam_request', $request->id(), $actor->userId, [
                'patient_id' => $request->patientId()->value,
                'requester_id' => $request->requesterId()->value,
                'exams' => count($request->exams()),
            ]));

            return $this->desk->view($request);
        });
    }

    /** The requester chosen, or the user when a Professional (D-074). */
    private function requester(Actor $actor, ?string $requesterId, Violations $violations): ?Uuid
    {
        if ($requesterId === null || $requesterId === '') {
            if ($this->professionals->isActiveProfessional($actor->userId)) {
                return $actor->userId;
            }

            $violations->add(new Violation('EXAM_REQUESTER_REQUIRED', 'Escolha o profissional solicitante.', 'requester_id'));

            return null;
        }

        $id = $violations->collect('requester_id', static fn (): Uuid => new Uuid($requesterId));

        if ($id instanceof Uuid && ! $this->professionals->isActiveProfessional($id)) {
            $violations->add(new Violation('EXAM_REQUESTER_INVALID', 'O solicitante precisa ser um profissional da clínica.', 'requester_id'));

            return null;
        }

        return $id;
    }

    /**
     * The active catalog exams marked, in their order, with the names they
     * have now (RN-PRO-020, RN-PRO-021).
     *
     * @param  list<string>  $examIds
     * @return list<RequestedExam>|null
     */
    private function exams(array $examIds, Violations $violations): ?array
    {
        $ids = [];

        foreach ($examIds as $index => $examId) {
            $id = $violations->collect("exam_ids.{$index}", static fn (): Uuid => new Uuid($examId));

            if ($id instanceof Uuid) {
                $ids[$index] = $id;
            }
        }

        $found = $this->catalog->catalogExams(array_values($ids));
        $exams = [];

        foreach ($ids as $index => $id) {
            $exam = $found[$id->value] ?? null;

            if ($exam === null) {
                $violations->add(new Violation('CATALOG_EXAM_NOT_FOUND', 'Exame não encontrado no catálogo.', "exam_ids.{$index}"));
            } elseif (! $exam->active) {
                $violations->add(new Violation('CATALOG_EXAM_INACTIVE', "O exame \"{$exam->name->value}\" está inativo no catálogo.", "exam_ids.{$index}"));
            } else {
                $exams[] = new RequestedExam($exam->id, $exam->name);
            }
        }

        if (count($exams) !== count($examIds)) {
            return null;
        }

        return $violations->collect('exam_ids', static fn (): array => ExamRequest::checkExams($exams));
    }
}
