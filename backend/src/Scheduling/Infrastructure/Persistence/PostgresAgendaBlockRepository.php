<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Scheduling\Domain\AgendaBlock;
use OdontoApp\Scheduling\Domain\AgendaBlockRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\LocalTime;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/** scheduling.agenda_blocks on the application connection: RLS shows only the current tenant's rows (ADR-0004). */
final readonly class PostgresAgendaBlockRepository implements AgendaBlockRepository
{
    public const string TABLE = 'scheduling.agenda_blocks';

    public function __construct(private DatabaseManager $db) {}

    public function add(AgendaBlock $block): void
    {
        $this->db->connection()->table(self::TABLE)->insert([
            'block_id' => $block->id->value,
            'clinic_id' => $block->clinicId->value,
            'professional_id' => $block->professionalId->value,
            'start_date' => $block->from->value,
            'end_date' => $block->to->value,
            'start_minute' => $block->start?->minutes,
            'end_minute' => $block->end?->minutes,
            'reason' => $block->reason?->value,
            'created_by' => $block->createdBy->value,
            'created_at' => Timestamp::of($block->createdAt),
        ]);
    }

    public function get(Uuid $id): AgendaBlock
    {
        $row = $this->db->connection()->table(self::TABLE)->where('block_id', $id->value)->first();

        return $row instanceof stdClass ? self::restore($row) : throw DomainException::notFound('BLOCK_NOT_FOUND', 'Bloqueio não encontrado.');
    }

    public function remove(AgendaBlock $block): void
    {
        $this->db->connection()->table(self::TABLE)->where('block_id', $block->id->value)->delete();
    }

    public function onDay(Uuid $professionalId, CalendarDate $day): array
    {
        return self::restoreAll($this->db->connection()->table(self::TABLE)
            ->where('professional_id', $professionalId->value)
            ->where('start_date', '<=', $day->value)
            ->where('end_date', '>=', $day->value));
    }

    public function overlapping(Uuid $professionalId, CalendarDate $from, CalendarDate $to): array
    {
        return self::restoreAll($this->db->connection()->table(self::TABLE)
            ->where('professional_id', $professionalId->value)
            ->where('start_date', '<=', $to->value)
            ->where('end_date', '>=', $from->value));
    }

    public function endingFrom(Uuid $professionalId, CalendarDate $day): array
    {
        return self::restoreAll($this->db->connection()->table(self::TABLE)
            ->where('professional_id', $professionalId->value)
            ->where('end_date', '>=', $day->value));
    }

    /**
     * @return list<AgendaBlock>
     */
    private static function restoreAll(Builder $query): array
    {
        $blocks = [];

        foreach ($query->orderBy('start_date')->orderBy('start_minute')->orderBy('block_id')->get() as $row) {
            /** @var stdClass $row */
            $blocks[] = self::restore($row);
        }

        return $blocks;
    }

    private static function restore(stdClass $row): AgendaBlock
    {
        return AgendaBlock::restore(
            new Uuid((string) $row->block_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->professional_id),
            new CalendarDate((string) $row->start_date),
            new CalendarDate((string) $row->end_date),
            $row->start_minute === null ? null : LocalTime::ofMinutes((int) $row->start_minute),
            $row->end_minute === null ? null : LocalTime::ofMinutes((int) $row->end_minute),
            FreeText::optional($row->reason === null ? null : (string) $row->reason, AgendaBlock::REASON_MAX_LENGTH),
            new Uuid((string) $row->created_by),
            Timestamp::parse((string) $row->created_at),
        );
    }
}
