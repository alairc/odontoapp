<?php

declare(strict_types=1);

namespace Tests\Support\Scheduling;

use OdontoApp\Patients\Domain\Patient;
use OdontoApp\Patients\Domain\PatientRepository;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/**
 * Bodies of POST agendas/{professional}/appointments and records the agenda
 * needs (fictitious data). The default day is Monday, 2027-01-04, inside the
 * default grid (RN-AGE-002).
 */
final class AppointmentInput
{
    public const string MONDAY = '2027-01-04';

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function treatment(Uuid $patientId, array $overrides = []): array
    {
        return [
            'kind' => 'treatment',
            'patient_id' => $patientId->value,
            'date' => self::MONDAY,
            'start' => '09:00',
            'end' => '10:00',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function commitment(array $overrides = []): array
    {
        return [
            'kind' => 'commitment',
            'description' => 'Reunião com o laboratório',
            'date' => self::MONDAY,
            'start' => '09:00',
            'end' => '10:00',
            ...$overrides,
        ];
    }

    /** An active patient of the clinic. */
    public static function patient(Uuid $clinicId, string $name = 'Mariana Lopes'): Uuid
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);

        InTenant::run($clinicId, static function () use ($clock, $clinicId, $id, $name): void {
            $data = PatientData::fromInput(['name' => $name], $clock->today());
            app(PatientRepository::class)->add(Patient::register($id, $clinicId, $data, Uuid::generate($clock), $clock->now()));
        });

        return $id;
    }

    /** A commitment stored straight through the repository, without the checks of the use case. */
    public static function storedCommitment(Uuid $clinicId, Uuid $professionalId, Uuid $by, string $date = self::MONDAY, string $start = '09:00', string $end = '10:00'): Uuid
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);

        InTenant::run($clinicId, static function () use ($clock, $clinicId, $professionalId, $by, $id, $date, $start, $end): void {
            app(AppointmentRepository::class)->save(Appointment::scheduleCommitment(
                $id,
                $clinicId,
                $professionalId,
                new FreeText('Reunião com o laboratório', Appointment::TEXT_MAX_LENGTH),
                AppointmentTime::fromInput($date, $start, $end),
                null,
                $clock->timeZone(),
                $by,
                $clock->now(),
            ));
        });

        return $id;
    }

    /** A treatment appointment stored straight through the repository, without the checks of the use case. */
    public static function storedTreatment(Uuid $clinicId, Uuid $professionalId, Uuid $patientId, Uuid $by, string $date = self::MONDAY, string $start = '09:00', string $end = '10:00'): Uuid
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);

        InTenant::run($clinicId, static function () use ($clock, $clinicId, $professionalId, $patientId, $by, $id, $date, $start, $end): void {
            app(AppointmentRepository::class)->save(Appointment::scheduleTreatment(
                $id,
                $clinicId,
                $professionalId,
                $patientId,
                AppointmentTime::fromInput($date, $start, $end),
                null,
                $clock->timeZone(),
                $by,
                $clock->now(),
            ));
        });

        return $id;
    }
}
