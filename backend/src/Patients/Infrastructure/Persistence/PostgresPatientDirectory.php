<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Patients\Application\ListPatients\PatientCursor;
use OdontoApp\Patients\Application\ListPatients\PatientSummary;
use OdontoApp\Patients\Application\ListPatients\SearchTerm;
use OdontoApp\Patients\Application\Port\PatientDirectory;
use OdontoApp\Patients\Domain\ValueObject\BirthDate;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * Lists and searches patients.patients on the application connection: RLS
 * keeps the search inside the clinic (RN-PAC-020, ADR-0004). A removed patient
 * is in no list or search (RN-PAC-030).
 *
 * The name is compared without accents or case through the unaccent extension,
 * created in public by the database setup (public is in the search_path). No
 * index: unaccent() is not immutable, and the RLS filter by clinic comes first
 * through patients_clinic_registered_index (T-147).
 */
final readonly class PostgresPatientDirectory implements PatientDirectory
{
    public function __construct(private DatabaseManager $db) {}

    public function find(SearchTerm $term, ?PatientCursor $after, int $limit, DateTimeImmutable $today): array
    {
        $query = $this->db->connection()->table(PostgresPatientRepository::TABLE)
            ->select(['patient_id', 'name', 'cpf', 'mobile', 'birth_date', 'registered_at'])
            ->whereNull('removed_at')
            ->orderByDesc('registered_at')
            ->orderByDesc('patient_id')
            ->limit($limit);

        if (! $term->isEmpty()) {
            $query->where(static fn (Builder $matches) => self::matching($matches, $term));
        }

        if ($after instanceof PatientCursor) {
            $at = Timestamp::of($after->registeredAt);
            $query->where(static fn (Builder $older) => $older
                ->where('registered_at', '<', $at)
                ->orWhere(static fn (Builder $tie) => $tie->where('registered_at', '=', $at)->where('patient_id', '<', $after->patientId->value)));
        }

        return array_values(array_map(
            static fn (stdClass $row): PatientSummary => self::summary($row, $today),
            $query->get()->all(),
        ));
    }

    private static function matching(Builder $query, SearchTerm $term): void
    {
        $contains = '%'.self::escapeLike($term->text).'%';

        $query->whereRaw('unaccent(lower(name)) LIKE unaccent(lower(?))', [$contains])
            ->orWhere('email', 'ilike', $contains);

        if ($term->digits !== '') {
            $digits = self::escapeLike($term->digits);
            $query->orWhere('cpf', 'like', $digits.'%')
                ->orWhere('mobile', 'like', '%'.$digits.'%')
                ->orWhere('phone', 'like', '%'.$digits.'%');
        }
    }

    /** "%", "_" and "\" typed by the user are searched as themselves. */
    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private static function summary(stdClass $row, DateTimeImmutable $today): PatientSummary
    {
        $birthDate = $row->birth_date === null ? null : (string) $row->birth_date;

        return new PatientSummary(
            (string) $row->patient_id,
            (string) $row->name,
            $row->cpf === null ? null : (new Cpf((string) $row->cpf))->masked(),
            $row->mobile === null ? null : (string) $row->mobile,
            $birthDate,
            $birthDate === null ? null : (new BirthDate($birthDate, $today))->ageOn($today),
            Timestamp::parse((string) $row->registered_at),
        );
    }
}
