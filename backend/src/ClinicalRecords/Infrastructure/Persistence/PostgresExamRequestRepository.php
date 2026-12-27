<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequest;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequestRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\RequestedExam;
use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\RequestDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\RequestNote;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * clinical.exam_requests and their exams under RLS: a request of another
 * clinic is never found (ADR-0004), nor a removed one. Rows are inserted or
 * updated, never deleted; the exams are only inserted, with the request.
 */
final readonly class PostgresExamRequestRepository implements ExamRequestRepository
{
    public const string TABLE = 'clinical.exam_requests';

    public const string EXAMS = 'clinical.exam_request_exams';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): ExamRequest
    {
        return $this->find($id, false);
    }

    public function getForUpdate(Uuid $id): ExamRequest
    {
        return $this->find($id, true);
    }

    /**
     * @throws DomainException EXAM_REQUEST_NOT_FOUND
     */
    private function find(Uuid $id, bool $forUpdate): ExamRequest
    {
        $query = $this->db->connection()->table(self::TABLE)
            ->where('request_id', $id->value)
            ->whereNull('removed_at');
        $row = ($forUpdate ? $query->lockForUpdate() : $query)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('EXAM_REQUEST_NOT_FOUND', 'Solicitação de exames não encontrada.');
        }

        return self::restore($row, $this->examsOf([$id->value])[$id->value] ?? []);
    }

    public function save(ExamRequest $request): void
    {
        $row = [
            'result_files' => $request->resultFiles(),
            'removed_by' => $request->removedBy()?->value,
            'removed_at' => Timestamp::ofNullable($request->removedAt()),
            'annulled_by' => $request->annulledBy()?->value,
            'annulled_at' => Timestamp::ofNullable($request->annulledAt()),
            'annul_reason' => $request->annulReason()?->value,
        ];

        if ($request->version() === 0) {
            $this->insert($request, $row);
        } else {
            $updated = $this->db->connection()->table(self::TABLE)
                ->where('request_id', $request->id()->value)
                ->where('version', $request->version())
                ->update([...$row, 'version' => $request->version() + 1]);

            if ($updated !== 1) {
                throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
            }
        }

        $request->markPersisted();
    }

    public function ofPatient(Uuid $patientId): array
    {
        $rows = $this->db->connection()->table(self::TABLE)
            ->where('patient_id', $patientId->value)
            ->whereNull('removed_at')
            ->orderByDesc('requested_on')
            ->orderByDesc('recorded_at')
            ->orderByDesc('request_id')
            ->get();

        $ids = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $ids[] = (string) $row->request_id;
        }

        $exams = $this->examsOf($ids);
        $requests = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $requests[] = self::restore($row, $exams[(string) $row->request_id] ?? []);
        }

        return $requests;
    }

    /**
     * @param  array<string, mixed>  $row  the columns that may change
     */
    private function insert(ExamRequest $request, array $row): void
    {
        $this->db->connection()->table(self::TABLE)->insert([
            ...$row,
            'request_id' => $request->id()->value,
            'clinic_id' => $request->clinicId()->value,
            'patient_id' => $request->patientId()->value,
            'requester_id' => $request->requesterId()->value,
            'requested_on' => $request->requestedOn()->value,
            'note' => $request->note()?->value,
            'recorded_by' => $request->recordedBy()->value,
            'recorded_at' => Timestamp::of($request->recordedAt()),
            'version' => 1,
        ]);

        $exams = [];

        foreach ($request->exams() as $index => $exam) {
            $exams[] = [
                'request_id' => $request->id()->value,
                'position' => $index + 1,
                'clinic_id' => $request->clinicId()->value,
                'exam_id' => $exam->examId->value,
                'name' => $exam->name->value,
            ];
        }

        $this->db->connection()->table(self::EXAMS)->insert($exams);
    }

    /**
     * @param  list<string>  $requestIds
     * @return array<string, list<RequestedExam>> request id => exams, in their order
     */
    private function examsOf(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }

        $exams = [];
        $rows = $this->db->connection()->table(self::EXAMS)
            ->whereIn('request_id', $requestIds)
            ->orderBy('request_id')
            ->orderBy('position')
            ->get(['request_id', 'exam_id', 'name']);

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $exams[(string) $row->request_id][] = new RequestedExam(new Uuid((string) $row->exam_id), CatalogName::exam((string) $row->name));
        }

        return $exams;
    }

    /**
     * @param  list<RequestedExam>  $exams
     */
    private static function restore(stdClass $row, array $exams): ExamRequest
    {
        return ExamRequest::restore(
            new Uuid((string) $row->request_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->patient_id),
            new Uuid((string) $row->requester_id),
            RequestDate::stored((string) $row->requested_on),
            $exams,
            RequestNote::fromInput($row->note === null ? null : (string) $row->note),
            new Uuid((string) $row->recorded_by),
            Timestamp::parse((string) $row->recorded_at),
            (int) $row->result_files,
            $row->removed_by === null ? null : new Uuid((string) $row->removed_by),
            $row->removed_at === null ? null : Timestamp::parse((string) $row->removed_at),
            $row->annulled_by === null ? null : new Uuid((string) $row->annulled_by),
            $row->annulled_at === null ? null : Timestamp::parse((string) $row->annulled_at),
            $row->annul_reason === null ? null : new ChangeReason((string) $row->annul_reason),
            (int) $row->version,
        );
    }
}
