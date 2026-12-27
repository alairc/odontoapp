<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Scheduling\Contracts\PatientAppointment;
use OdontoApp\Scheduling\Contracts\PatientAppointments;
use OdontoApp\Scheduling\Contracts\UpcomingAppointment;
use OdontoApp\Scheduling\Domain\AppointmentStatus;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/** scheduling.appointments under RLS: only the current clinic's appointments (ADR-0004). */
final readonly class PostgresPatientAppointments implements PatientAppointments
{
    public function __construct(private DatabaseManager $db) {}

    public function upcoming(Uuid $patientId, DateTimeImmutable $from): array
    {
        $upcoming = [];
        $rows = $this->db->connection()->table(PostgresAppointmentRepository::TABLE)
            ->where('patient_id', $patientId->value)
            ->whereIn('status', array_map(static fn (AppointmentStatus $status): string => $status->value, AppointmentStatus::active()))
            ->where('starts_at', '>=', Timestamp::of($from))
            ->orderBy('starts_at')
            ->orderBy('appointment_id')
            ->get(['appointment_id', 'professional_id', 'starts_at', 'ends_at']);

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $upcoming[] = new UpcomingAppointment(
                new Uuid((string) $row->appointment_id),
                new Uuid((string) $row->professional_id),
                Timestamp::parse((string) $row->starts_at),
                Timestamp::parse((string) $row->ends_at),
            );
        }

        return $upcoming;
    }

    public function between(Uuid $patientId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $appointments = [];
        $rows = $this->db->connection()->table(PostgresAppointmentRepository::TABLE)
            ->where('patient_id', $patientId->value)
            ->whereIn('status', array_map(static fn (AppointmentStatus $status): string => $status->value, AppointmentStatus::active()))
            ->where('starts_at', '>=', Timestamp::of($from))
            ->where('starts_at', '<', Timestamp::of($to))
            ->orderBy('starts_at')
            ->orderBy('appointment_id')
            ->get(['appointment_id', 'professional_id', 'starts_at', 'ends_at', 'status']);

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $appointments[] = new PatientAppointment(
                new Uuid((string) $row->appointment_id),
                new Uuid((string) $row->professional_id),
                Timestamp::parse((string) $row->starts_at),
                Timestamp::parse((string) $row->ends_at),
                (string) $row->status,
            );
        }

        return $appointments;
    }
}
