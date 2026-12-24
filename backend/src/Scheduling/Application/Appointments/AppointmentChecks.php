<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Scheduling\Application\Holidays\HolidayCalendar;
use OdontoApp\Scheduling\Domain\AgendaBlockRepository;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\ClinicHoliday;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Reason;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Whether a time is free on a professional's agenda, and which warnings the
 * user must confirm (T-162, T-163). Scheduling and, later, rescheduling go
 * through the same checks (RN-AGE-013).
 *
 * - Refusals, all at once, as reasons[]: outside the hours of the day
 *   (RN-AGE-006), each holiday of the clinic that blocks the day
 *   (RN-AGE-040), each weekly or one-off block it meets (RN-AGE-020,
 *   RN-AGE-022) and each active appointment it overlaps (RN-AGE-010). The code of the error is the code of the first reason.
 * - Warnings, only when nothing refuses the time: a time already past
 *   (RN-AGE-014) and the patient booked at the same time on another agenda
 *   (RN-AGE-016). Each one must be named in the confirmations; otherwise the
 *   answer is CONFIRMATION_REQUIRED with the warnings not yet confirmed.
 */
final readonly class AppointmentChecks
{
    public const string APPOINTMENT_CONFLICT = 'APPOINTMENT_CONFLICT';

    public const string APPOINTMENT_IN_PAST = 'APPOINTMENT_IN_PAST';

    public const string PATIENT_DOUBLE_BOOKED = 'PATIENT_DOUBLE_BOOKED';

    public const string CONFIRMATION_REQUIRED = 'CONFIRMATION_REQUIRED';

    /** Warnings the user may confirm. */
    public const array CONFIRMABLE = [self::APPOINTMENT_IN_PAST, self::PATIENT_DOUBLE_BOOKED];

    private const array MESSAGES = [
        WorkingHours::OUTSIDE_WORKING_HOURS => 'Este horário fica fora do expediente do profissional.',
        WorkingHours::SLOT_BLOCKED => 'Este horário está bloqueado na agenda.',
        ClinicHoliday::HOLIDAY_BLOCKED => 'A agenda está fechada neste feriado.',
        self::APPOINTMENT_CONFLICT => 'Já existe um agendamento neste horário.',
    ];

    public function __construct(
        private AppointmentRepository $appointments,
        private AgendaBlockRepository $blocks,
        private HolidayCalendar $holidays,
        private Clock $clock,
    ) {}

    /**
     * The grid takes the time and no other active appointment holds it; the
     * appointment being moved does not count (RN-AGE-013).
     *
     * @throws DomainException OUTSIDE_WORKING_HOURS, HOLIDAY_BLOCKED, SLOT_BLOCKED or APPOINTMENT_CONFLICT, with every reason
     */
    public function assertFree(Uuid $professionalId, AppointmentTime $time, WorkingHours $grid, ?Uuid $except = null): void
    {
        self::refuse($this->refusals($professionalId, $time, $grid, $except));
    }

    /**
     * What refuses the time, without throwing: for the dates a repetition skips (RN-AGE-017).
     *
     * @return list<Reason>
     */
    public function refusals(Uuid $professionalId, AppointmentTime $time, WorkingHours $grid, ?Uuid $except = null): array
    {
        return [...$grid->refusals($time), ...$this->closedByHoliday($time), ...$this->blocked($professionalId, $time), ...$this->conflicts($professionalId, $time, $except)];
    }

    /**
     * The clinic's holidays that block the day (RN-AGE-040, D-061).
     *
     * @return list<Reason>
     */
    private function closedByHoliday(AppointmentTime $time): array
    {
        return array_map(
            static fn (ClinicHoliday $holiday): Reason => new Reason(ClinicHoliday::HOLIDAY_BLOCKED, self::MESSAGES[ClinicHoliday::HOLIDAY_BLOCKED], [
                'holiday_id' => $holiday->id->value,
                'date' => $time->date->value,
                'name' => $holiday->name->value,
            ]),
            $this->holidays->blockingOn($time->date),
        );
    }

    /**
     * No other active appointment holds the time: a cancelled or missed
     * appointment comes back only to a free time (RN-AGE-030). The grid is not
     * checked again: a change of grid keeps what was booked (RN-AGE-007).
     *
     * @throws DomainException APPOINTMENT_CONFLICT, with every appointment in the way
     */
    public function assertNoConflict(Uuid $professionalId, AppointmentTime $time, Uuid $except): void
    {
        self::refuse($this->conflicts($professionalId, $time, $except));
    }

    /**
     * The one-off blocks the time meets (RN-AGE-020, RN-AGE-022), with their hours and reason.
     *
     * @return list<Reason>
     */
    private function blocked(Uuid $professionalId, AppointmentTime $time): array
    {
        $reasons = [];

        foreach ($this->blocks->onDay($professionalId, $time->date) as $block) {
            if ($block->covers($time)) {
                $reasons[] = new Reason(WorkingHours::SLOT_BLOCKED, self::MESSAGES[WorkingHours::SLOT_BLOCKED], array_filter([
                    'block_id' => $block->id->value,
                    'date' => $time->date->value,
                    'start' => $block->start?->value() ?? '00:00',
                    'end' => $block->end?->value() ?? '23:59',
                    'reason' => $block->reason?->value,
                ], static fn (?string $value): bool => $value !== null));
            }
        }

        return $reasons;
    }

    /**
     * @return list<Reason>
     */
    private function conflicts(Uuid $professionalId, AppointmentTime $time, ?Uuid $except): array
    {
        $timeZone = $this->clock->timeZone();

        return array_map(
            static fn (Appointment $taken): Reason => self::describe(self::APPOINTMENT_CONFLICT, self::MESSAGES[self::APPOINTMENT_CONFLICT], $taken),
            $this->appointments->activeOverlapping($professionalId, $time->startsAt($timeZone), $time->endsAt($timeZone), $except),
        );
    }

    /**
     * @param  list<Reason>  $reasons
     *
     * @throws DomainException with every reason; the code is the first one's
     */
    public static function refuse(array $reasons): void
    {
        if ($reasons !== []) {
            $code = $reasons[0]->code;

            throw new DomainException(ErrorKind::BusinessRule, $code, self::MESSAGES[$code] ?? $reasons[0]->message, [], null, $reasons);
        }
    }

    /**
     * @param  list<string>  $confirmations
     *
     * @throws DomainException CONFIRMATION_REQUIRED with the warnings not confirmed
     */
    public function assertConfirmed(Uuid $professionalId, ?Uuid $patientId, AppointmentTime $time, array $confirmations): void
    {
        self::requireConfirmation(self::unconfirmed($this->warnings($professionalId, $patientId, $time), $confirmations));
    }

    /**
     * The warnings of a time the grid takes, without throwing: for the preview
     * of a repetition (RN-AGE-017). A time already past (RN-AGE-014), then the
     * patient's appointments at the same time on other agendas (RN-AGE-016).
     *
     * @return list<Reason>
     */
    public function warnings(Uuid $professionalId, ?Uuid $patientId, AppointmentTime $time): array
    {
        $timeZone = $this->clock->timeZone();
        $startsAt = $time->startsAt($timeZone);
        $warnings = [];

        if ($startsAt < $this->clock->now()) {
            $warnings[] = new Reason(self::APPOINTMENT_IN_PAST, 'Este horário já passou. Confirme para registrar mesmo assim.', [
                'date' => $time->date->value,
                'start' => $time->start->value(),
                'end' => $time->end->value(),
            ]);
        }

        foreach ($patientId === null ? [] : $this->appointments->patientOverlapping($patientId, $professionalId, $startsAt, $time->endsAt($timeZone)) as $other) {
            $warnings[] = self::describe(self::PATIENT_DOUBLE_BOOKED, 'O paciente já tem atendimento neste horário em outra agenda.', $other);
        }

        return $warnings;
    }

    /**
     * The warnings whose code the user did not confirm.
     *
     * @param  list<Reason>  $warnings
     * @param  list<string>  $confirmations
     * @return list<Reason>
     */
    public static function unconfirmed(array $warnings, array $confirmations): array
    {
        return array_values(array_filter($warnings, static fn (Reason $warning): bool => ! in_array($warning->code, $confirmations, true)));
    }

    /**
     * @param  list<Reason>  $warnings
     *
     * @throws DomainException CONFIRMATION_REQUIRED with the warnings
     */
    public static function requireConfirmation(array $warnings): void
    {
        if ($warnings !== []) {
            throw new DomainException(ErrorKind::BusinessRule, self::CONFIRMATION_REQUIRED, 'Confirme os avisos para continuar.', [], null, $warnings);
        }
    }

    private static function describe(string $code, string $message, Appointment $appointment): Reason
    {
        return new Reason($code, $message, [
            'appointment_id' => $appointment->id()->value,
            'professional_id' => $appointment->professionalId()->value,
            'date' => $appointment->time()->date->value,
            'start' => $appointment->time()->start->value(),
            'end' => $appointment->time()->end->value(),
        ]);
    }
}
