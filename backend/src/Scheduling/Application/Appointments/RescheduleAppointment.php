<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\AgendaRepository;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Moves an appointment to another time on the same agenda, with
 * schedule.manage (RN-AGE-013, RN-AGE-048), through the same checks as
 * booking: slots of the grid of the new day, working hours, weekly blocks,
 * other appointments (the one being moved does not count), and the warnings
 * to confirm (RN-AGE-014, RN-AGE-016). A cancelled or missed appointment is not
 * moved. The old time is free at once.
 *
 * @phpstan-import-type AppointmentData from AppointmentView
 */
#[RequiresPermission(Permissions::SCHEDULE_MANAGE)]
final readonly class RescheduleAppointment
{
    public function __construct(
        private Authorizer $authorizer,
        private AppointmentRepository $appointments,
        private AgendaRepository $agendas,
        private AppointmentChecks $checks,
        private AppointmentEvents $events,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return AppointmentData
     *
     * @throws DomainException FORBIDDEN, APPOINTMENT_NOT_FOUND, VERSION_CONFLICT, VALIDATION_FAILED,
     *                         APPOINTMENT_NOT_RESCHEDULABLE, OUTSIDE_WORKING_HOURS, SLOT_BLOCKED,
     *                         APPOINTMENT_CONFLICT or CONFIRMATION_REQUIRED
     */
    public function handle(RescheduleAppointmentCommand $command): array
    {
        $this->authorizer->check($command->actor, new Permission(Permissions::SCHEDULE_MANAGE));

        $appointment = $this->appointments->get($command->appointmentId);
        $appointment->assertVersion($command->version);

        $violations = new Violations;
        $time = $violations->collectAll(static fn (): AppointmentTime => AppointmentTime::fromInput($command->date, $command->start, $command->end));
        $grid = $time === null ? null : ($this->agendas->findByProfessional($appointment->professionalId())?->workingHoursOn($time->date) ?? WorkingHours::defaults());

        foreach ($time === null || $grid === null ? [] : $grid->offSlotViolations($time) as $offSlot) {
            $violations->add($offSlot);
        }

        $violations->throwIfAny();

        /** @var AppointmentTime $time */
        /** @var WorkingHours $grid */
        $timeZone = $this->clock->timeZone();
        $now = $this->clock->now();
        $from = $appointment->time();
        $appointment->reschedule($time, $timeZone, Uuid::generate($this->clock), $now);

        $this->checks->assertFree($appointment->professionalId(), $time, $grid, $appointment->id());
        $this->checks->assertConfirmed($appointment->professionalId(), $appointment->patientId(), $time, $command->confirmations);

        return $this->transactions->transactional(function () use ($command, $appointment, $from, $time, $timeZone): array {
            $this->appointments->save($appointment);
            $this->events->publish($appointment, $command->actor->userId);

            $this->audit->record(new AuditEntry(
                'scheduling.appointment_rescheduled',
                'scheduling.appointment',
                $appointment->id(),
                $command->actor->userId,
                [
                    'from' => "{$from->date->value} {$from->start->value()}-{$from->end->value()}",
                    'to' => "{$time->date->value} {$time->start->value()}-{$time->end->value()}",
                    'confirmations' => implode(',', $command->confirmations),
                ],
            ));

            return AppointmentView::of($appointment, $timeZone, $this->appointments->statusHistory($appointment->id()));
        });
    }
}
