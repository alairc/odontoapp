<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Domain\Exams\ExamFile;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileRepository;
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
        private ExamFileRepository $files,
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
        return $this->ofActivePatient($this->requests->get($id));
    }

    /**
     * The same, its row held until the transaction ends (uploads and removals of files).
     *
     * @throws DomainException EXAM_REQUEST_NOT_FOUND (404), also for a removed patient
     */
    public function getForUpdate(Uuid $id): ExamRequest
    {
        return $this->ofActivePatient($this->requests->getForUpdate($id));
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
        $files = $this->files->ofRequests(array_map(static fn (ExamRequest $request): Uuid => $request->id(), $requests));
        $names = $this->namesOf($requests, $files);
        $now = $this->clock->now();

        return array_map(static fn (ExamRequest $request): array => ExamRequestView::of($request, $files[$request->id()->value] ?? [], $names, $now), $requests);
    }

    /**
     * @return ExamRequestData
     */
    public function view(ExamRequest $request): array
    {
        return $this->list([$request])[0];
    }

    /**
     * @throws DomainException EXAM_REQUEST_NOT_FOUND
     */
    private function ofActivePatient(ExamRequest $request): ExamRequest
    {
        if (! $this->patients->isActivePatient($request->patientId())) {
            throw DomainException::notFound('EXAM_REQUEST_NOT_FOUND', 'Solicitação de exames não encontrada.');
        }

        return $request;
    }

    /**
     * @param  list<ExamRequest>  $requests
     * @param  array<string, list<ExamFile>>  $files
     * @return array<string, string>
     */
    private function namesOf(array $requests, array $files): array
    {
        return $this->users->names(array_map(static fn (string $id): Uuid => new Uuid($id), ExamRequestView::userIdsOf($requests, $files)));
    }
}
