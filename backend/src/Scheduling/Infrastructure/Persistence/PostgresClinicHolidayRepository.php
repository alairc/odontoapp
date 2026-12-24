<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Scheduling\Domain\ClinicHoliday;
use OdontoApp\Scheduling\Domain\ClinicHolidayRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/** scheduling.clinic_holidays on the application connection: RLS shows only the current tenant's rows (ADR-0004). */
final readonly class PostgresClinicHolidayRepository implements ClinicHolidayRepository
{
    public const string TABLE = 'scheduling.clinic_holidays';

    public function __construct(private DatabaseManager $db) {}

    public function add(ClinicHoliday $holiday): void
    {
        $this->db->connection()->table(self::TABLE)->insert([
            'holiday_id' => $holiday->id->value,
            'clinic_id' => $holiday->clinicId->value,
            'start_date' => $holiday->from->value,
            'end_date' => $holiday->to->value,
            'name' => $holiday->name->value,
            'blocks_agenda' => $holiday->blocksAgenda,
            'created_by' => $holiday->createdBy->value,
            'created_at' => Timestamp::of($holiday->createdAt),
        ]);
    }

    public function get(Uuid $id): ClinicHoliday
    {
        $row = $this->db->connection()->table(self::TABLE)->where('holiday_id', $id->value)->first();

        return $row instanceof stdClass ? self::restore($row) : throw DomainException::notFound('HOLIDAY_NOT_FOUND', 'Feriado não encontrado.');
    }

    public function remove(ClinicHoliday $holiday): void
    {
        $this->db->connection()->table(self::TABLE)->where('holiday_id', $holiday->id->value)->delete();
    }

    public function overlapping(CalendarDate $from, CalendarDate $to): array
    {
        return self::restoreAll($this->db->connection()->table(self::TABLE)
            ->where('start_date', '<=', $to->value)
            ->where('end_date', '>=', $from->value));
    }

    public function endingFrom(CalendarDate $day): array
    {
        return self::restoreAll($this->db->connection()->table(self::TABLE)->where('end_date', '>=', $day->value));
    }

    /**
     * @return list<ClinicHoliday>
     */
    private static function restoreAll(Builder $query): array
    {
        $holidays = [];

        foreach ($query->orderBy('start_date')->orderBy('holiday_id')->get() as $row) {
            /** @var stdClass $row */
            $holidays[] = self::restore($row);
        }

        return $holidays;
    }

    private static function restore(stdClass $row): ClinicHoliday
    {
        return ClinicHoliday::restore(
            new Uuid((string) $row->holiday_id),
            new Uuid((string) $row->clinic_id),
            new CalendarDate((string) $row->start_date),
            new CalendarDate((string) $row->end_date),
            new FreeText((string) $row->name, ClinicHoliday::NAME_MAX_LENGTH),
            (bool) $row->blocks_agenda,
            new Uuid((string) $row->created_by),
            Timestamp::parse((string) $row->created_at),
        );
    }
}
