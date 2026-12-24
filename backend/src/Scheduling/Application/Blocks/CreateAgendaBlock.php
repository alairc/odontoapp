<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Blocks;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Application\Appointments\AffectedAppointments;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\AgendaBlock;
use OdontoApp\Scheduling\Domain\AgendaBlockRepository;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Blocks a professional's agenda from one day to another, at some hours or
 * the whole day, with schedule.configure (RN-AGE-022, RN-AGE-048). Blocking over
 * active appointments is allowed: they stay, and the answer lists them for the
 * reception to reschedule (RN-AGE-023).
 *
 * @phpstan-import-type AgendaBlockData from AgendaBlockView
 * @phpstan-import-type AffectedData from AffectedAppointments
 */
#[RequiresPermission(Permissions::SCHEDULE_CONFIGURE)]
final readonly class CreateAgendaBlock
{
    public function __construct(
        private Authorizer $authorizer,
        private ProfessionalAgendas $professionals,
        private AgendaBlockRepository $blocks,
        private AppointmentRepository $appointments,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
        private AffectedAppointments $affected,
    ) {}

    /**
     * @param  array{from?: string|null, to?: string|null, start?: string|null, end?: string|null, reason?: string|null}  $input
     * @return array{block: AgendaBlockData, affected: list<AffectedData>}
     *
     * @throws DomainException FORBIDDEN, PROFESSIONAL_NOT_FOUND or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $professionalId, array $input): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::SCHEDULE_CONFIGURE));
        $this->professionals->assertHasAgenda($professionalId);

        $block = AgendaBlock::create(
            Uuid::generate($this->clock),
            $this->tenant->clinicId(),
            $professionalId,
            $input,
            CalendarDate::of($this->clock->today()),
            $actor->userId,
            $this->clock->now(),
        );

        return $this->transactions->transactional(function () use ($actor, $block): array {
            $this->blocks->add($block);

            $this->audit->record(new AuditEntry('scheduling.agenda_block_created', 'scheduling.agenda_block', $block->id, $actor->userId, [
                'professional_id' => $block->professionalId->value,
                'from' => $block->from->value,
                'to' => $block->to->value,
            ]));

            return ['block' => AgendaBlockView::of($block), 'affected' => $this->affected($block)];
        });
    }

    /**
     * @return list<AffectedData>
     */
    private function affected(AgendaBlock $block): array
    {
        $timeZone = $this->clock->timeZone();
        $affected = [];

        foreach ($this->appointments->activeBetween($block->professionalId, $block->from->midnight($timeZone), $block->to->addDays(1)->midnight($timeZone)) as $appointment) {
            if ($block->covers($appointment->time())) {
                $affected[] = [$appointment, [WorkingHours::SLOT_BLOCKED]];
            }
        }

        return $this->affected->list($affected);
    }
}
