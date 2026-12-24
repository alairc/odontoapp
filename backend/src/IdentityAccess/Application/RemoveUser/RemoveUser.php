<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\RemoveUser;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\IdentityAccess\Domain\UserRemoval;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Removes a user of the clinic (RN-IAM-015, RN-IAM-036): the user is
 * deactivated, their login and open sessions stop at once, and the name stays
 * on everything they recorded. Needs users.delete; UserRemoval adds who may
 * remove whom.
 */
#[RequiresPermission(Permissions::USERS_DELETE)]
final readonly class RemoveUser
{
    public function __construct(
        private Authorizer $authorizer,
        private UserRepository $users,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, USER_NOT_FOUND, USER_REMOVAL_NOT_ALLOWED, USER_ALREADY_REMOVED or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $userId): void
    {
        $this->authorizer->check($actor, Permissions::of(Permissions::USERS_DELETE));

        $target = $this->users->get($userId);
        UserRemoval::assertMayRemove($this->users->get($actor->userId), $target);

        $this->transactions->transactional(function () use ($actor, $target): void {
            $target->deactivate($this->clock->now());
            $this->users->save($target);

            $this->audit->record(new AuditEntry('identity.user_removed', 'identity.user', $target->id(), $actor->userId, [
                'kind' => $target->profile()->kind->value,
            ]));
        });
    }
}
