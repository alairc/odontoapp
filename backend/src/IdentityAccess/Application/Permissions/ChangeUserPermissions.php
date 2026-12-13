<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Permissions;

use OdontoApp\IdentityAccess\Application\Authorization\RequestGrants;
use OdontoApp\IdentityAccess\Application\Port\PermissionStore;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\IdentityAccess\Domain\PermissionManagement;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Sets the permissions of another user (D-004): the keys sent are the ones the
 * user holds afterwards; the others are revoked. Every grant and revocation is
 * audited with who, for whom, which key and when (RN-IAM-028). The change holds
 * on the user's next request, without a new login (RN-IAM-027).
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular and of Professionals, not a key of the catalog (ADR-0015 §4); PermissionManagement checks it.')]
final readonly class ChangeUserPermissions
{
    public function __construct(
        private UserRepository $users,
        private PermissionCatalog $catalog,
        private PermissionStore $store,
        private RequestGrants $grants,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException USER_NOT_FOUND, PERMISSION_CHANGE_NOT_ALLOWED,
     *                         PERMISSION_MANAGEMENT_NOT_ALLOWED or VALIDATION_FAILED (PERMISSION_UNKNOWN)
     */
    public function handle(ChangeUserPermissionsCommand $command): void
    {
        $target = $this->users->get($command->userId);
        $manager = $this->users->get($command->actor->userId);
        PermissionManagement::assertMayChangePermissions($manager, $target);

        $wanted = $this->known($command->permissions);

        $this->transactions->transactional(function () use ($command, $target, $wanted): void {
            $held = $this->store->grantedTo($target->id());
            $granted = array_values(array_diff($wanted, $held));
            $revoked = array_values(array_diff($held, $wanted));

            $this->store->grant($target->id(), $granted, $command->actor->userId, $this->clock->now());
            $this->store->revoke($target->id(), $revoked);

            foreach ([...array_fill_keys($granted, 'identity.permission_granted'), ...array_fill_keys($revoked, 'identity.permission_revoked')] as $key => $action) {
                $this->audit->record(new AuditEntry($action, 'identity.user', $target->id(), $command->actor->userId, ['permission' => (string) $key]));
            }
        });

        $this->grants->forget($target->id());
    }

    /**
     * @param  list<string>  $keys
     * @return list<string> the keys without repetition, in catalog order
     *
     * @throws DomainException VALIDATION_FAILED with PERMISSION_UNKNOWN on permissions.N
     */
    private function known(array $keys): array
    {
        $violations = new Violations;

        foreach ($keys as $index => $key) {
            if (! $this->inCatalog($key)) {
                $violations->add(new Violation('PERMISSION_UNKNOWN', 'Permissão desconhecida.', "permissions.{$index}"));
            }
        }

        $violations->throwIfAny();

        return array_values(array_intersect($this->catalog->keys(), $keys));
    }

    private function inCatalog(string $key): bool
    {
        try {
            return $this->catalog->has(new Permission($key));
        } catch (\InvalidArgumentException) {
            return false;
        }
    }
}
