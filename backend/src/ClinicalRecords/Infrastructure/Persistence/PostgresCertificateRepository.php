<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\ClinicalRecords\Domain\Certificates\Certificate;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificatePurpose;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateRepository;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateTerms;
use OdontoApp\ClinicalRecords\Domain\Certificates\CidConsent;
use OdontoApp\ClinicalRecords\Domain\Certificates\IssuedData;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * clinical.certificates under RLS: a certificate of another clinic is never
 * found (ADR-0004), nor a removed draft. Rows are inserted or updated, never
 * deleted.
 */
final readonly class PostgresCertificateRepository implements CertificateRepository
{
    public const string TABLE = 'clinical.certificates';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): Certificate
    {
        $row = $this->db->connection()->table(self::TABLE)
            ->where('certificate_id', $id->value)
            ->whereNull('removed_at')
            ->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('CERTIFICATE_NOT_FOUND', 'Atestado não encontrado.');
        }

        return self::restore($row);
    }

    public function save(Certificate $certificate): void
    {
        $terms = $certificate->terms();
        $issued = $certificate->issued();
        $row = [
            'professional_id' => $certificate->professionalId()->value,
            'attended_on' => $terms->attendedOn,
            'start_time' => $terms->startTime,
            'end_time' => $terms->endTime,
            'leave_days' => $terms->leaveDays,
            'purpose' => $terms->purpose->value,
            'other_purpose' => $terms->otherPurpose,
            'cid' => $terms->cid,
            'cid_consent_by' => $certificate->cidConsent()?->by->value,
            'cid_consent_at' => Timestamp::ofNullable($certificate->cidConsent()?->at),
            'updated_by' => $certificate->updatedBy()->value,
            'updated_at' => Timestamp::of($certificate->updatedAt()),
            'issued_at' => Timestamp::ofNullable($certificate->issuedAt()),
            'issued_data' => $issued === null ? null : json_encode($issued->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'annulled_by' => $certificate->annulledBy()?->value,
            'annulled_at' => Timestamp::ofNullable($certificate->annulledAt()),
            'annul_reason' => $certificate->annulReason()?->value,
            'removed_by' => $certificate->removedBy()?->value,
            'removed_at' => Timestamp::ofNullable($certificate->removedAt()),
        ];

        if ($certificate->version() === 0) {
            $this->db->connection()->table(self::TABLE)->insert([
                ...$row,
                'certificate_id' => $certificate->id()->value,
                'clinic_id' => $certificate->clinicId()->value,
                'patient_id' => $certificate->patientId()->value,
                'created_by' => $certificate->createdBy()->value,
                'created_at' => Timestamp::of($certificate->createdAt()),
                'version' => 1,
            ]);
        } else {
            $updated = $this->db->connection()->table(self::TABLE)
                ->where('certificate_id', $certificate->id()->value)
                ->where('version', $certificate->version())
                ->update([...$row, 'version' => $certificate->version() + 1]);

            if ($updated !== 1) {
                throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
            }
        }

        $certificate->markPersisted();
    }

    public function ofPatient(Uuid $patientId): array
    {
        $rows = $this->db->connection()->table(self::TABLE)
            ->where('patient_id', $patientId->value)
            ->whereNull('removed_at')
            ->orderByDesc('attended_on')
            ->orderByDesc('created_at')
            ->orderByDesc('certificate_id')
            ->get();

        $certificates = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $certificates[] = self::restore($row);
        }

        return $certificates;
    }

    private static function restore(stdClass $row): Certificate
    {
        $time = static fn (mixed $value): ?string => $value === null ? null : substr((string) $value, 0, 5);
        $issued = null;

        if ($row->issued_data !== null) {
            /** @var array<array-key, mixed> $data */
            $data = json_decode((string) $row->issued_data, true, 4, JSON_THROW_ON_ERROR);
            $issued = IssuedData::fromArray($data);
        }

        return Certificate::restore(
            new Uuid((string) $row->certificate_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->patient_id),
            new Uuid((string) $row->professional_id),
            CertificateTerms::stored(
                (string) $row->attended_on,
                $time($row->start_time),
                $time($row->end_time),
                (int) $row->leave_days,
                CertificatePurpose::from((string) $row->purpose),
                $row->other_purpose === null ? null : (string) $row->other_purpose,
                $row->cid === null ? null : (string) $row->cid,
            ),
            $row->cid_consent_by === null || $row->cid_consent_at === null ? null : new CidConsent(new Uuid((string) $row->cid_consent_by), Timestamp::parse((string) $row->cid_consent_at)),
            new Uuid((string) $row->created_by),
            Timestamp::parse((string) $row->created_at),
            new Uuid((string) $row->updated_by),
            Timestamp::parse((string) $row->updated_at),
            $row->issued_at === null ? null : Timestamp::parse((string) $row->issued_at),
            $issued,
            $row->annulled_by === null ? null : new Uuid((string) $row->annulled_by),
            $row->annulled_at === null ? null : Timestamp::parse((string) $row->annulled_at),
            $row->annul_reason === null ? null : new ChangeReason((string) $row->annul_reason),
            $row->removed_by === null ? null : new Uuid((string) $row->removed_by),
            $row->removed_at === null ? null : Timestamp::parse((string) $row->removed_at),
            (int) $row->version,
        );
    }
}
