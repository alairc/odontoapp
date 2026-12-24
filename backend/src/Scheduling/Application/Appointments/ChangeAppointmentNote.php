<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Changes or clears the note of an appointment, in any status, with
 * schedule.manage (RN-AGE-015, RN-AGE-048). The audit keeps that it changed,
 * not the text (it may carry clinical content, S-10).
 *
 * @phpstan-import-type AppointmentData from AppointmentView
 */
#[RequiresPermission(Permissions::SCHEDULE_MANAGE)]
final readonly class ChangeAppointmentNote
{
    public function __construct(
        private Authorizer $authorizer,
        private AppointmentRepository $appointments,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return AppointmentData
     *
     * @throws DomainException FORBIDDEN, APPOINTMENT_NOT_FOUND, VERSION_CONFLICT or VALIDATION_FAILED (TEXT_TOO_LONG)
     */
    public function handle(Actor $actor, Uuid $appointmentId, int $version, ?string $note): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::SCHEDULE_MANAGE));

        $violations = new Violations;
        $text = $violations->collect('note', static fn (): ?FreeText => FreeText::optional($note, Appointment::TEXT_MAX_LENGTH));
        $violations->throwIfAny();

        return $this->transactions->transactional(function () use ($actor, $appointmentId, $version, $text): array {
            $appointment = $this->appointments->get($appointmentId);
            $appointment->assertVersion($version);
            $appointment->changeNote($text, $this->clock->now());
            $this->appointments->save($appointment);

            $this->audit->record(new AuditEntry('scheduling.appointment_note_changed', 'scheduling.appointment', $appointment->id(), $actor->userId, []));

            return AppointmentView::of($appointment, $this->clock->timeZone(), $this->appointments->statusHistory($appointment->id()));
        });
    }
}
