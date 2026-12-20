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

    public function save(Appointment $appointment): void
    {
        $row = [
            'note' => $appointment->note()?->value,
            'starts_at' => Timestamp::of($appointment->startsAt()),
            'ends_at' => Timestamp::of($appointment->endsAt()),
            'status' => $appointment->status()->value,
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

        $appointment->markPersisted();
    }

    public function activeOverlapping(Uuid $professionalId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): array
    {
        return $this->restoreAll($this->overlapping($startsAt, $endsAt)
            ->where('professional_id', $professionalId->value));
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
