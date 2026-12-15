<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\RemoveUser;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Domain\UserRemoval;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Brings a removed user back, with the permissions they had (RN-IAM-036). They
 * log in again with their old password.
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular, not a key of the catalog (RN-IAM-036); UserRemoval checks it.')]
final readonly class ReactivateUser
{
    public function __construct(
        private UserRepository $users,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException USER_NOT_FOUND, USER_REACTIVATION_NOT_ALLOWED, USER_NOT_REMOVED or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $userId): void
    {
        UserRemoval::assertMayReactivate($this->users->get($actor->userId));
        $target = $this->users->get($userId);

        $this->transactions->transactional(function () use ($actor, $target): void {
            $target->reactivate($this->clock->now());
            $this->users->save($target);

            $this->audit->record(new AuditEntry('identity.user_reactivated', 'identity.user', $target->id(), $actor->userId, []));
        });
    }
}
