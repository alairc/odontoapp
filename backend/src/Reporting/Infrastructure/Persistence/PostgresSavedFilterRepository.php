<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Reporting\Domain\SavedFilters\FilterName;
use OdontoApp\Reporting\Domain\SavedFilters\RelativePeriod;
use OdontoApp\Reporting\Domain\SavedFilters\ReportCriteria;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilter;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilterRepository;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/** reporting.saved_filters under RLS, always narrowed to the user (RN-REL-026). */
final readonly class PostgresSavedFilterRepository implements SavedFilterRepository
{
    public const string TABLE = 'reporting.saved_filters';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id, Uuid $userId): SavedFilter
    {
        $row = $this->ofUser($userId)->where('filter_id', $id->value)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('SAVED_FILTER_NOT_FOUND', 'Filtro salvo não encontrado.');
        }

        return self::restore($row);
    }

    public function save(SavedFilter $filter): void
    {
        $row = [
            'name' => $filter->name()->value,
            'name_key' => $filter->name()->key(),
            'criteria' => json_encode((object) $filter->criteria()->values, JSON_THROW_ON_ERROR),
            'relative_period' => $filter->criteria()->period?->value,
            'orientation' => $filter->orientation()->value,
        ];

        try {
            if ($filter->version() === 0) {
                $this->db->connection()->table(self::TABLE)->insert([
                    ...$row,
                    'filter_id' => $filter->id()->value,
                    'clinic_id' => $filter->clinicId()->value,
                    'user_id' => $filter->userId()->value,
                    'report' => $filter->report()->value,
                    'version' => 1,
                ]);
            } elseif ($this->ofUser($filter->userId())
                ->where('filter_id', $filter->id()->value)
                ->where('version', $filter->version())
                ->update([...$row, 'version' => $filter->version() + 1]) !== 1) {
                throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado em outra janela. Recarregue e tente de novo.');
            }
        } catch (UniqueConstraintViolationException) {
            // Another write took the name after the use case checked it (RN-REL-026).
            throw DomainException::businessRule(
                'VALIDATION_FAILED',
                'Há dados inválidos. Corrija os campos indicados.',
                new Violation('SAVED_FILTER_DUPLICATED', 'Você já tem um filtro com este nome neste relatório.', 'name'),
            );
        }

        $filter->markPersisted();
    }

    public function remove(SavedFilter $filter): void
    {
        $this->ofUser($filter->userId())->where('filter_id', $filter->id()->value)->delete();
    }

    public function of(Uuid $userId): array
    {
        $filters = [];

        foreach ($this->ofUser($userId)->orderBy('report')->orderBy('name_key')->get() as $row) {
            /** @var stdClass $row */
            $filters[] = self::restore($row);
        }

        return $filters;
    }

    public function lockedCount(Uuid $userId): int
    {
        // Locking the rows would not stop another request from adding one.
        $this->db->connection()->select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [self::TABLE.$userId->value]);

        return $this->ofUser($userId)->count();
    }

    public function nameTaken(Uuid $userId, ReportKey $report, string $key, ?Uuid $except): bool
    {
        return $this->ofUser($userId)
            ->where('report', $report->value)
            ->where('name_key', $key)
            ->when($except !== null, static fn (Builder $query): Builder => $query->where('filter_id', '<>', $except?->value))
            ->exists();
    }

    private function ofUser(Uuid $userId): Builder
    {
        return $this->db->connection()->table(self::TABLE)->where('user_id', $userId->value);
    }

    private static function restore(stdClass $row): SavedFilter
    {
        /** @var array<string, string|int> $values */
        $values = json_decode((string) $row->criteria, true, flags: JSON_THROW_ON_ERROR);

        return SavedFilter::restore(
            new Uuid((string) $row->filter_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->user_id),
            new FilterName((string) $row->name),
            new ReportCriteria(
                ReportKey::from((string) $row->report),
                $values,
                $row->relative_period === null ? null : RelativePeriod::from((string) $row->relative_period),
            ),
            PageOrientation::from((string) $row->orientation),
            (int) $row->version,
        );
    }
}
