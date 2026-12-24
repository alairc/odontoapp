<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Scheduling\Domain\Agenda;
use OdontoApp\Scheduling\Domain\AgendaRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\GridVersion;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * scheduling.agendas and their grid versions, on the application connection:
 * RLS shows only the current tenant's rows (ADR-0004).
 *
 * The versions are rewritten as a whole on each save, under the agenda row's
 * optimistic lock: two saves of the same agenda never mix their versions.
 */
final readonly class PostgresAgendaRepository implements AgendaRepository
{
    public const string AGENDAS = 'scheduling.agendas';

    public const string VERSIONS = 'scheduling.agenda_grid_versions';

    public function __construct(private DatabaseManager $db) {}

    public function findByProfessional(Uuid $professionalId): ?Agenda
    {
        $row = $this->db->connection()->table(self::AGENDAS)->where('professional_id', $professionalId->value)->first();

        if (! $row instanceof stdClass) {
            return null;
        }

        $versions = [];

        foreach ($this->db->connection()->table(self::VERSIONS)->where('agenda_id', $row->agenda_id)->get() as $version) {
            /** @var stdClass $version */
            $versions[] = new GridVersion(new CalendarDate((string) $version->effective_from), WorkingHours::fromInput([
                'slot_minutes' => (int) $version->slot_minutes,
                'days' => self::decode((string) $version->days),
                'weekly_blocks' => self::decode((string) $version->weekly_blocks),
            ]));
        }

        return Agenda::restore(
            new Uuid((string) $row->agenda_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->professional_id),
            $versions,
            Timestamp::parse((string) $row->updated_at),
            (int) $row->version,
        );
    }

    public function save(Agenda $agenda): void
    {
        $connection = $this->db->connection();

        if ($agenda->version() === 0) {
            try {
                $connection->table(self::AGENDAS)->insert([
                    'agenda_id' => $agenda->id()->value,
                    'clinic_id' => $agenda->clinicId()->value,
                    'professional_id' => $agenda->professionalId()->value,
                    'version' => 1,
                    'updated_at' => Timestamp::of($agenda->updatedAt()),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw self::conflict();
            }
        } else {
            $updated = $connection->table(self::AGENDAS)
                ->where('agenda_id', $agenda->id()->value)
                ->where('version', $agenda->version())
                ->update(['version' => $agenda->version() + 1, 'updated_at' => Timestamp::of($agenda->updatedAt())]);

            if ($updated !== 1) {
                throw self::conflict();
            }
        }

        $connection->table(self::VERSIONS)->where('agenda_id', $agenda->id()->value)->delete();

        foreach ($agenda->versions() as $version) {
            $connection->table(self::VERSIONS)->insert([
                'agenda_id' => $agenda->id()->value,
                'clinic_id' => $agenda->clinicId()->value,
                'effective_from' => $version->effectiveFrom->value,
                'slot_minutes' => $version->workingHours->slot->minutes,
                'days' => self::encode(array_map(
                    static fn ($day): array => ['weekday' => $day->weekday->value, 'start' => $day->start->value(), 'end' => $day->end->value()],
                    $version->workingHours->days(),
                )),
                'weekly_blocks' => self::encode(array_map(
                    static fn ($block): array => ['weekday' => $block->weekday->value, 'start' => $block->start->value()],
                    $version->workingHours->weeklyBlocks(),
                )),
            ]);
        }

        $agenda->markPersisted();
    }

    private static function conflict(): DomainException
    {
        return DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
    }

    /**
     * @param  list<array<string, int|string>>  $items
     */
    private static function encode(array $items): string
    {
        return json_encode($items, JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<array{weekday?: int|null, start?: string|null, end?: string|null}>
     */
    private static function decode(string $json): array
    {
        /** @var list<array{weekday?: int|null, start?: string|null, end?: string|null}> */
        return json_decode($json, true, 4, JSON_THROW_ON_ERROR);
    }
}
