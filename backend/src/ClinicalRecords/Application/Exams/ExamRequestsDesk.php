<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequest;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequestRepository;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the exam request use cases share: the patient must be an active
 * patient of the clinic (another clinic's or a removed one answers 404,
 * ADR-0004, T-209), and the requests are shown with the names of the users
 * they mention.
 *
 * @phpstan-import-type ExamRequestData from ExamRequestView
 */
final readonly class ExamRequestsDesk
{
    public function __construct(
        private ClinicPatients $patients,
        private ClinicProfessionals $users,
        private ExamRequestRepository $requests,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException PATIENT_NOT_FOUND (404)
     */
    public function assertActivePatient(Uuid $patientId): void
    {
        if (! $this->patients->isActivePatient($patientId)) {
            throw DomainException::notFound('PATIENT_NOT_FOUND', 'Paciente não encontrado.');
        }
    }

    /**
     * A request of an active patient of the clinic.
     *
     * @throws DomainException EXAM_REQUEST_NOT_FOUND (404), also for a removed patient
     */
    public function get(Uuid $id): ExamRequest
    {
        $request = $this->requests->get($id);

        if (! $this->patients->isActivePatient($request->patientId())) {
            throw DomainException::notFound('EXAM_REQUEST_NOT_FOUND', 'Solicitação de exames não encontrada.');
        }

        return $request;
    }

    /** Today in the clinic's time zone, "YYYY-MM-DD" (D-082). */
    public function today(): string
    {
        return $this->clock->today()->format('Y-m-d');
    }

    /**
     * @param  list<ExamRequest>  $requests
     * @return list<ExamRequestData>
     */
    public function list(array $requests): array
    {
        $names = $this->namesOf($requests);
        $now = $this->clock->now();

        return array_map(static fn (ExamRequest $request): array => ExamRequestView::of($request, $names, $now), $requests);
    }

    /**
     * @return ExamRequestData
     */
    public function view(ExamRequest $request): array
    {
        return ExamRequestView::of($request, $this->namesOf([$request]), $this->clock->now());
    }

    /**
     * @param  list<ExamRequest>  $requests
     * @return array<string, string>
     */
    private function namesOf(array $requests): array
    {
        return $this->users->names(array_map(static fn (string $id): Uuid => new Uuid($id), ExamRequestView::userIdsOf($requests)));
    }
}
