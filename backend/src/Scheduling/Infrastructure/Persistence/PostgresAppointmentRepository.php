<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentKind;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\AppointmentStatus;
use OdontoApp\Scheduling\Domain\Event\AppointmentRescheduled;
use OdontoApp\Scheduling\Domain\Event\AppointmentStatusChanged;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\StatusChange;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * scheduling.appointments on the application connection: RLS shows only the
 * current tenant's rows (ADR-0004). The day and times of an appointment are
 * read on the clinic's clock.
 */
final readonly class PostgresAppointmentRepository implements AppointmentRepository
{
    public const string TABLE = 'scheduling.appointments';

    public const string STATUS_CHANGES = 'scheduling.appointment_status_changes';

    public const string TIME_CHANGES = 'scheduling.appointment_time_changes';

    /** SQLSTATE of an exclusion constraint violation. */
    private const string EXCLUSION_VIOLATION = '23P01';

    public function __construct(
        private DatabaseManager $db,
        private Clock $clock,
    ) {}

    public function find(Uuid $id): ?Appointment
    {
        $row = $this->db->connection()->table(self::TABLE)->where('appointment_id', $id->value)->first();

        return $row instanceof stdClass ? $this->restore($row) : null;
    }

    public function get(Uuid $id): Appointment
    {
        return $this->find($id) ?? throw DomainException::notFound('APPOINTMENT_NOT_FOUND', 'Agendamento não encontrado.');
    }

    public function save(Appointment $appointment): void
    {
        $row = [
            'note' => $appointment->note()?->value,
            'starts_at' => Timestamp::of($appointment->startsAt()),
            'ends_at' => Timestamp::of($appointment->endsAt()),
            'status' => $appointment->status()->value,
            'reminder_done_at' => Timestamp::ofNullable($appointment->reminderDoneAt()),
            'reminder_done_by' => $appointment->reminderDoneBy()?->value,
            'updated_at' => Timestamp::of($appointment->updatedAt()),
        ];

        try {
            if ($appointment->version() === 0) {
                $this->db->connection()->table(self::TABLE)->insert([
                    ...$row,
                    'appointment_id' => $appointment->id()->value,
                    'clinic_id' => $appointment->clinicId()->value,
                    'professional_id' => $appointment->professionalId()->value,
                    'kind' => $appointment->kind()->value,
                    'patient_id' => $appointment->patientId()?->value,
                    'description' => $appointment->description()?->value,
                    'created_by' => $appointment->createdBy()->value,
                    'created_at' => Timestamp::of($appointment->createdAt()),
                    'version' => 1,
                ]);
            } else {
                $updated = $this->db->connection()->table(self::TABLE)
                    ->where('appointment_id', $appointment->id()->value)
                    ->where('version', $appointment->version())
                    ->update([...$row, 'version' => $appointment->version() + 1]);

                if ($updated !== 1) {
                    throw self::versionConflict();
                }
            }
        } catch (UniqueConstraintViolationException) {
            throw self::versionConflict();
        } catch (QueryException $error) {
            if (($error->errorInfo[0] ?? null) === self::EXCLUSION_VIOLATION) {
                throw DomainException::businessRule('APPOINTMENT_CONFLICT', 'Já existe um agendamento neste horário.');
            }

            throw $error;
        }

        foreach ($appointment->pendingEvents() as $event) {
            if ($event instanceof AppointmentStatusChanged) {
                $this->db->connection()->table(self::STATUS_CHANGES)->insert([
                    'change_id' => $event->eventId->value,
                    'appointment_id' => $appointment->id()->value,
                    'clinic_id' => $appointment->clinicId()->value,
                    'from_status' => $event->from->value,
                    'to_status' => $event->to->value,
                    'reason' => $event->reason?->value,
                    'changed_by' => $event->changedBy->value,
                    'changed_at' => Timestamp::of($event->occurredAt),
                ]);
            } elseif ($event instanceof AppointmentRescheduled) {
                $timeZone = $this->clock->timeZone();
                $this->db->connection()->table(self::TIME_CHANGES)->insert([
                    'change_id' => $event->eventId->value,
                    'appointment_id' => $appointment->id()->value,
                    'clinic_id' => $appointment->clinicId()->value,
                    'professional_id' => $appointment->professionalId()->value,
                    'from_starts_at' => Timestamp::of($event->from->startsAt($timeZone)),
                    'from_ends_at' => Timestamp::of($event->from->endsAt($timeZone)),
                    'changed_at' => Timestamp::of($event->occurredAt),
                ]);
            }
        }

        $appointment->markPersisted();
    }

    public function statusHistory(Uuid $id): array
    {
        $changes = [];

        foreach ($this->db->connection()->table(self::STATUS_CHANGES)->where('appointment_id', $id->value)->orderBy('changed_at')->orderBy('change_id')->get() as $row) {
            /** @var stdClass $row */
            $changes[] = new StatusChange(
                AppointmentStatus::from((string) $row->from_status),
                AppointmentStatus::from((string) $row->to_status),
                new Uuid((string) $row->changed_by),
                Timestamp::parse((string) $row->changed_at),
                FreeText::optional($row->reason === null ? null : (string) $row->reason, Appointment::TEXT_MAX_LENGTH),
            );
        }

        return $changes;
    }

    public function activeOverlapping(Uuid $professionalId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, ?Uuid $except = null): array
    {
        return $this->restoreAll($this->overlapping($startsAt, $endsAt)
            ->where('professional_id', $professionalId->value)
            ->when($except !== null, static fn (Builder $query): Builder => $query->where('appointment_id', '<>', $except?->value)));
    }

    public function activeBetween(?Uuid $professionalId, DateTimeImmutable $from, ?DateTimeImmutable $until = null): array
    {
        return $this->restoreAll($this->db->connection()->table(self::TABLE)
            ->when($professionalId !== null, static fn (Builder $query): Builder => $query->where('professional_id', $professionalId?->value))
            ->whereIn('status', array_map(static fn (AppointmentStatus $status): string => $status->value, AppointmentStatus::active()))
            ->where('ends_at', '>', Timestamp::of($from))
            ->when($until !== null, static fn (Builder $query): Builder => $query->where('starts_at', '<', Timestamp::ofNullable($until)))
            ->orderBy('starts_at')
            ->orderBy('appointment_id'));
    }

    public function professionalsWithActiveFrom(DateTimeImmutable $from): array
    {
        return array_values(array_map(
            static fn (mixed $id): Uuid => new Uuid((string) $id),
            $this->db->connection()->table(self::TABLE)
                ->whereIn('status', array_map(static fn (AppointmentStatus $status): string => $status->value, AppointmentStatus::active()))
                ->where('ends_at', '>', Timestamp::of($from))
                ->distinct()
                ->orderBy('professional_id')
                ->pluck('professional_id')
                ->all(),
        ));
    }

    public function between(Uuid $professionalId, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        return $this->restoreAll($this->db->connection()->table(self::TABLE)
            ->where('professional_id', $professionalId->value)
            ->where('starts_at', '<', Timestamp::of($until))
            ->where('ends_at', '>', Timestamp::of($from))
            ->orderBy('starts_at')
            ->orderBy('appointment_id'));
    }

    public function ofPatients(Uuid $professionalId, array $patientIds, DateTimeImmutable $now, bool $upcoming, int $limit): array
    {
        if ($patientIds === []) {
            return [];
        }

        return $this->restoreAll($this->db->connection()->table(self::TABLE)
            ->where('professional_id', $professionalId->value)
            ->whereIn('patient_id', array_map(static fn (Uuid $id): string => $id->value, $patientIds))
            ->where('ends_at', $upcoming ? '>' : '<=', Timestamp::of($now))
            ->orderBy('starts_at', $upcoming ? 'asc' : 'desc')
            ->orderBy('appointment_id')
            ->limit($limit));
    }

    public function releasedBetween(Uuid $professionalId, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $connection = $this->db->connection();
        $cancelled = $connection->table(self::TABLE)
            ->where('professional_id', $professionalId->value)
            ->where('status', AppointmentStatus::Cancelled->value)
            ->where('starts_at', '>=', Timestamp::of($from))
            ->where('starts_at', '<', Timestamp::of($until))
            ->select(['starts_at', 'ends_at']);
        $rescheduled = $connection->table(self::TIME_CHANGES)
            ->where('professional_id', $professionalId->value)
            ->where('from_starts_at', '>=', Timestamp::of($from))
            ->where('from_starts_at', '<', Timestamp::of($until))
            ->select(['from_starts_at as starts_at', 'from_ends_at as ends_at']);

        $timeZone = $this->clock->timeZone();
        $times = [];

        foreach ($cancelled->union($rescheduled)->orderBy('starts_at')->orderBy('ends_at')->get() as $row) {
            /** @var stdClass $row */
            $times[] = AppointmentTime::between(Timestamp::parse((string) $row->starts_at), Timestamp::parse((string) $row->ends_at), $timeZone);
        }

        return $times;
    }

    public function patientOverlapping(Uuid $patientId, Uuid $exceptProfessionalId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): array
    {
        return $this->restoreAll($this->overlapping($startsAt, $endsAt)
            ->where('patient_id', $patientId->value)
            ->where('professional_id', '<>', $exceptProfessionalId->value));
    }

    /** Active rows whose [starts_at, ends_at) meets the interval: the end is exclusive on both sides (RN-AGE-004). */
    private function overlapping(DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): Builder
    {
        return $this->db->connection()->table(self::TABLE)
            ->whereIn('status', array_map(static fn (AppointmentStatus $status): string => $status->value, AppointmentStatus::active()))
            ->where('starts_at', '<', Timestamp::of($endsAt))
            ->where('ends_at', '>', Timestamp::of($startsAt))
            ->orderBy('starts_at')
            ->orderBy('appointment_id');
    }

    /**
     * @return list<Appointment>
     */
    private function restoreAll(Builder $query): array
    {
        $appointments = [];

        foreach ($query->get() as $row) {
            /** @var stdClass $row */
            $appointments[] = $this->restore($row);
        }

        return $appointments;
    }

    private function restore(stdClass $row): Appointment
    {
        return Appointment::restore(
            new Uuid((string) $row->appointment_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->professional_id),
            AppointmentKind::from((string) $row->kind),
            $row->patient_id === null ? null : new Uuid((string) $row->patient_id),
            FreeText::optional($row->description === null ? null : (string) $row->description, Appointment::TEXT_MAX_LENGTH),
            FreeText::optional($row->note === null ? null : (string) $row->note, Appointment::TEXT_MAX_LENGTH),
            Timestamp::parse((string) $row->starts_at),
            Timestamp::parse((string) $row->ends_at),
            AppointmentStatus::from((string) $row->status),
            Timestamp::parseNullable($row->reminder_done_at === null ? null : (string) $row->reminder_done_at),
            $row->reminder_done_by === null ? null : new Uuid((string) $row->reminder_done_by),
            new Uuid((string) $row->created_by),
            Timestamp::parse((string) $row->created_at),
            Timestamp::parse((string) $row->updated_at),
            (int) $row->version,
            $this->clock->timeZone(),
        );
    }

    private static function versionConflict(): DomainException
    {
        return DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
    }
}
