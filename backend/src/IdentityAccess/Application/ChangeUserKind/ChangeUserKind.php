<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ChangeUserKind;

use OdontoApp\IdentityAccess\Application\Plan\SeatGuard;
use OdontoApp\IdentityAccess\Domain\PermissionManagement;
use OdontoApp\IdentityAccess\Domain\UserKind;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Professional ↔ Collaborator (RN-IAM-024, D-031). A Professional needs an
 * agenda colour; a Collaborator has neither colour nor CRO (RN-IAM-013,
 * RN-IAM-016). A new Professional needs a seat of the plan (RN-ASS-007); a
 * removed user takes none until they come back. Audited with the old and the
 * new kind.
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular and of Professionals, not a key of the catalog (ADR-0015 §4); PermissionManagement checks it.')]
final readonly class ChangeUserKind
{
    public function __construct(
        private UserRepository $users,
        private SeatGuard $seats,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException USER_NOT_FOUND, USER_KIND_CHANGE_NOT_ALLOWED, VALIDATION_FAILED, PLAN_LIMIT_REACHED or VERSION_CONFLICT
     */
    public function handle(ChangeUserKindCommand $command): void
    {
        $target = $this->users->get($command->userId);
        $manager = $this->users->get($command->actor->userId);
        PermissionManagement::assertMayChangeKind($manager, $target);

        $from = $target->profile()->kind;
        $profile = MemberProfile::fromInput($target->profile()->name->value, $command->kind, $command->agendaColor, $command->croNumber, $command->croState);

        $this->transactions->transactional(function () use ($command, $target, $profile, $from): void {
            if ($target->isActive() && $from !== UserKind::Professional && $profile->kind === UserKind::Professional) {
                $this->seats->assertRoomForProfessional();
            }

            $target->changeKind($profile, $this->clock->now());
            $this->users->save($target);

            $this->audit->record(new AuditEntry('identity.user_kind_changed', 'identity.user', $target->id(), $command->actor->userId, [
                'from' => $from->value,
                'to' => $profile->kind->value,
            ]));
        });
    }
}
