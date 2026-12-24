<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Scheduling\Domain\AgendaPreferences;
use OdontoApp\Scheduling\Domain\AgendaPreferencesRepository;
use OdontoApp\Scheduling\Domain\AgendaView;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/** scheduling.agenda_preferences under RLS; saving replaces the user's row (T-154). */
final readonly class PostgresAgendaPreferencesRepository implements AgendaPreferencesRepository
{
    public const string TABLE = 'scheduling.agenda_preferences';

    public function __construct(private DatabaseManager $db) {}

    public function find(Uuid $userId): ?AgendaPreferences
    {
        /** @var stdClass|null $row */
        $row = $this->db->connection()->table(self::TABLE)->where('user_id', $userId->value)->first();

        if ($row === null) {
            return null;
        }

        /** @var list<string> $sideBySide */
        $sideBySide = json_decode((string) $row->side_by_side, true, flags: JSON_THROW_ON_ERROR);

        return new AgendaPreferences(
            AgendaView::from((string) $row->agenda_view),
            $row->viewed_date === null ? null : new CalendarDate((string) $row->viewed_date),
            $row->professional_id === null ? null : new Uuid((string) $row->professional_id),
            array_map(static fn (string $id): Uuid => new Uuid($id), $sideBySide),
        );
    }

    public function save(Uuid $clinicId, Uuid $userId, AgendaPreferences $preferences, DateTimeImmutable $now): void
    {
        $this->db->connection()->table(self::TABLE)->upsert([[
            'user_id' => $userId->value,
            'clinic_id' => $clinicId->value,
            'agenda_view' => $preferences->view->value,
            'viewed_date' => $preferences->date?->value,
            'professional_id' => $preferences->professionalId?->value,
            'side_by_side' => json_encode(array_map(static fn (Uuid $id): string => $id->value, $preferences->sideBySide), JSON_THROW_ON_ERROR),
            'updated_at' => Timestamp::of($now),
        ]], ['user_id'], ['agenda_view', 'viewed_date', 'professional_id', 'side_by_side', 'updated_at']);
    }
}
