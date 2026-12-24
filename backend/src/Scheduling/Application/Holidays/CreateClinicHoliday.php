<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Holidays;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Application\Appointments\AffectedAppointments;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\ClinicHoliday;
use OdontoApp\Scheduling\Domain\ClinicHolidayRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Registers a holiday of the clinic's own, with schedule.configure
 * (RN-AGE-040, RN-AGE-048, D-061). A holiday that blocks the agenda may fall
 * on active appointments: they stay, and the answer lists them, from every
 * agenda, for the reception to reschedule (as RN-AGE-023).
 *
 * @phpstan-import-type ClinicHolidayData from HolidayView
 * @phpstan-import-type AffectedData from AffectedAppointments
 */
#[RequiresPermission(Permissions::SCHEDULE_CONFIGURE)]
final readonly class CreateClinicHoliday
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicHolidayRepository $holidays,
        private AppointmentRepository $appointments,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
        private AffectedAppointments $affected,
    ) {}

    /**
     * @param  array{from?: string|null, to?: string|null, name?: string|null, blocks_agenda?: bool|null}  $input
     * @return array{holiday: ClinicHolidayData, affected: list<AffectedData>}
     *
     * @throws DomainException FORBIDDEN or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, array $input): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::SCHEDULE_CONFIGURE));

        $holiday = ClinicHoliday::create(
            Uuid::generate($this->clock),
            $this->tenant->clinicId(),
            $input,
            CalendarDate::of($this->clock->today()),
            $actor->userId,
            $this->clock->now(),
        );

        return $this->transactions->transactional(function () use ($actor, $holiday): array {
            $this->holidays->add($holiday);

            $this->audit->record(new AuditEntry('scheduling.clinic_holiday_created', 'scheduling.clinic_holiday', $holiday->id, $actor->userId, [
                'from' => $holiday->from->value,
                'to' => $holiday->to->value,
                'blocks_agenda' => $holiday->blocksAgenda,
            ]));

            return ['holiday' => HolidayView::clinic($holiday), 'affected' => $this->affected($holiday)];
        });
    }

    /**
     * @return list<AffectedData>
     */
    private function affected(ClinicHoliday $holiday): array
    {
        if (! $holiday->blocksAgenda) {
            return [];
        }

        $timeZone = $this->clock->timeZone();

        return $this->affected->list(array_map(
            static fn (Appointment $appointment): array => [$appointment, [ClinicHoliday::HOLIDAY_BLOCKED]],
            array_values(array_filter(
                $this->appointments->activeBetween(null, $holiday->from->midnight($timeZone), $holiday->to->addDays(1)->midnight($timeZone)),
                static fn (Appointment $appointment): bool => $holiday->blocks($appointment->time()),
            )),
        ));
    }
}
