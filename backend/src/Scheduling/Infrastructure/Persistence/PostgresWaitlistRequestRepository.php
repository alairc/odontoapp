<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\WaitlistRequest;
use OdontoApp\Scheduling\Domain\WaitlistRequestRepository;
use OdontoApp\Scheduling\Domain\WaitlistShift;
use OdontoApp\Scheduling\Domain\WaitlistStatus;
use OdontoApp\Scheduling\Domain\Weekday;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/** scheduling.waitlist_requests under RLS: a request of another clinic is never found (ADR-0004). */
final readonly class PostgresWaitlistRequestRepository implements WaitlistRequestRepository
{
    public const string TABLE = 'scheduling.waitlist_requests';

    public function __construct(private DatabaseManager $db) {}

    public function find(Uuid $id): ?WaitlistRequest
    {
        $row = $this->db->connection()->table(self::TABLE)->where('request_id', $id->value)->first();

        return $row instanceof stdClass ? self::restore($row) : null;
    }

    public function get(Uuid $id): WaitlistRequest
    {
        return $this->find($id) ?? throw DomainException::notFound('WAITLIST_REQUEST_NOT_FOUND', 'Pedido da lista de espera não encontrado.');
    }

    public function save(WaitlistRequest $request): void
    {
        $row = [
            'professional_id' => $request->professionalId()?->value,
            'weekdays' => json_encode(array_map(static fn (Weekday $day): int => $day->value, $request->weekdays()), JSON_THROW_ON_ERROR),
            'shift' => $request->shift()->value,
            'until_date' => $request->until()?->value,
            'note' => $request->note()?->value,
            'status' => $request->status()->value,
            'appointment_id' => $request->appointmentId()?->value,
            'closed_by' => $request->closedBy()?->value,
            'closed_at' => Timestamp::ofNullable($request->closedAt()),
            'updated_at' => Timestamp::of($request->updatedAt()),
        ];

        if ($request->version() === 0) {
            $this->db->connection()->table(self::TABLE)->insert([
                ...$row,
                'request_id' => $request->id()->value,
                'clinic_id' => $request->clinicId()->value,
                'patient_id' => $request->patientId()->value,
                'created_by' => $request->createdBy()->value,
                'created_at' => Timestamp::of($request->createdAt()),
                'version' => 1,
            ]);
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

    public function onList(CalendarDate $today): array
    {
        return self::restoreAll($this->db->connection()->table(self::TABLE)
            ->where('status', WaitlistStatus::Open->value)
            ->where(static fn (Builder $query) => $query->whereNull('until_date')->orWhere('until_date', '>=', $today->value))
            ->orderBy('created_at')
            ->orderBy('request_id'));
    }

    public function ofPatient(Uuid $patientId): array
    {
        return self::restoreAll($this->db->connection()->table(self::TABLE)
            ->where('patient_id', $patientId->value)
            ->orderByDesc('created_at')
            ->orderByDesc('request_id'));
    }

    /**
     * @return list<WaitlistRequest>
     */
    private static function restoreAll(Builder $query): array
    {
        $requests = [];

        foreach ($query->get() as $row) {
            /** @var stdClass $row */
            $requests[] = self::restore($row);
        }

        return $requests;
    }

    private static function restore(stdClass $row): WaitlistRequest
    {
        /** @var list<int> $weekdays */
        $weekdays = json_decode((string) $row->weekdays, true, flags: JSON_THROW_ON_ERROR);

        return WaitlistRequest::restore(
            new Uuid((string) $row->request_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->patient_id),
            $row->professional_id === null ? null : new Uuid((string) $row->professional_id),
            array_map(static fn (int $day): Weekday => Weekday::from($day), $weekdays),
            WaitlistShift::from((string) $row->shift),
            $row->until_date === null ? null : new CalendarDate((string) $row->until_date),
            FreeText::optional($row->note === null ? null : (string) $row->note, WaitlistRequest::NOTE_MAX_LENGTH),
            WaitlistStatus::from((string) $row->status),
            $row->appointment_id === null ? null : new Uuid((string) $row->appointment_id),
            new Uuid((string) $row->created_by),
            Timestamp::parse((string) $row->created_at),
            $row->closed_by === null ? null : new Uuid((string) $row->closed_by),
            $row->closed_at === null ? null : Timestamp::parse((string) $row->closed_at),
            Timestamp::parse((string) $row->updated_at),
            (int) $row->version,
        );
    }
}
