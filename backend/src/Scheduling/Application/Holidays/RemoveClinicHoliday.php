<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Holidays;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\ClinicHolidayRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Removes a holiday of the clinic's own, with schedule.configure (RN-AGE-040, RN-AGE-048); national ones cannot be removed. */
#[RequiresPermission(Permissions::SCHEDULE_CONFIGURE)]
final readonly class RemoveClinicHoliday
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicHolidayRepository $holidays,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN or HOLIDAY_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $holidayId): void
    {
        $this->authorizer->check($actor, new Permission(Permissions::SCHEDULE_CONFIGURE));

        $this->transactions->transactional(function () use ($actor, $holidayId): void {
            $holiday = $this->holidays->get($holidayId);
            $this->holidays->remove($holiday);

            $this->audit->record(new AuditEntry('scheduling.clinic_holiday_removed', 'scheduling.clinic_holiday', $holiday->id, $actor->userId, [
                'from' => $holiday->from->value,
                'to' => $holiday->to->value,
                'blocks_agenda' => $holiday->blocksAgenda,
            ]));
        });
    }
}
