<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Blocks;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\AgendaBlockRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Removes a one-off block, with schedule.configure (RN-AGE-022, RN-AGE-048): its hours are free again. */
#[RequiresPermission(Permissions::SCHEDULE_CONFIGURE)]
final readonly class RemoveAgendaBlock
{
    public function __construct(
        private Authorizer $authorizer,
        private AgendaBlockRepository $blocks,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN or BLOCK_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $blockId): void
    {
        $this->authorizer->check($actor, new Permission(Permissions::SCHEDULE_CONFIGURE));

        $this->transactions->transactional(function () use ($actor, $blockId): void {
            $block = $this->blocks->get($blockId);
            $this->blocks->remove($block);

            $this->audit->record(new AuditEntry('scheduling.agenda_block_removed', 'scheduling.agenda_block', $block->id, $actor->userId, [
                'professional_id' => $block->professionalId->value,
                'from' => $block->from->value,
                'to' => $block->to->value,
            ]));
        });
    }
}
