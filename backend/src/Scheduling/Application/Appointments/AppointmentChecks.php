<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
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
 *   (RN-AGE-006), a weekly block (RN-AGE-020) and each active appointment it
 *   overlaps (RN-AGE-010). The code of the error is the code of the first reason.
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
        self::APPOINTMENT_CONFLICT => 'Já existe um agendamento neste horário.',
    ];

    public function __construct(
        private AppointmentRepository $appointments,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OUTSIDE_WORKING_HOURS, SLOT_BLOCKED or APPOINTMENT_CONFLICT, with every reason
     */
    public function assertFree(Uuid $professionalId, AppointmentTime $time, WorkingHours $grid): void
    {
        $reasons = $grid->refusals($time);
        $timeZone = $this->clock->timeZone();

        foreach ($this->appointments->activeOverlapping($professionalId, $time->startsAt($timeZone), $time->endsAt($timeZone)) as $taken) {
            $reasons[] = self::describe(self::APPOINTMENT_CONFLICT, self::MESSAGES[self::APPOINTMENT_CONFLICT], $taken);
        }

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
        $timeZone = $this->clock->timeZone();
        $startsAt = $time->startsAt($timeZone);
        $warnings = [];

        if ($startsAt < $this->clock->now() && ! in_array(self::APPOINTMENT_IN_PAST, $confirmations, true)) {
            $warnings[] = new Reason(self::APPOINTMENT_IN_PAST, 'Este horário já passou. Confirme para registrar mesmo assim.', [
                'date' => $time->date->value,
                'start' => $time->start->value(),
                'end' => $time->end->value(),
            ]);
        }

        if ($patientId !== null && ! in_array(self::PATIENT_DOUBLE_BOOKED, $confirmations, true)) {
            foreach ($this->appointments->patientOverlapping($patientId, $professionalId, $startsAt, $time->endsAt($timeZone)) as $other) {
                $warnings[] = self::describe(self::PATIENT_DOUBLE_BOOKED, 'O paciente já tem atendimento neste horário em outra agenda.', $other);
            }
        }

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
