<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Who may remove or bring back a user (RN-IAM-036, D-057), on top of the
 * users.delete key the use case checks. Both users are of the same clinic: the
 * repository found them under RLS.
 */
final class UserRemoval
{
    /**
     * Nobody removes themselves nor the titular (RN-IAM-014); a Professional is
     * removed only by the titular, like their permissions (RN-IAM-022).
     *
     * @throws DomainException USER_REMOVAL_NOT_ALLOWED (403)
     */
    public static function assertMayRemove(User $manager, User $target): void
    {
        $refusal = self::removalRefusal($manager, $target->id(), $target->isTitular(), $target->profile()->kind);

        if ($refusal !== null) {
            throw DomainException::notAllowed('USER_REMOVAL_NOT_ALLOWED', $refusal);
        }
    }

    /** The same rule as assertMayRemove, for the list of users (T-132). */
    public static function mayRemove(User $manager, Uuid $targetId, bool $targetIsTitular, UserKind $targetKind): bool
    {
        return self::removalRefusal($manager, $targetId, $targetIsTitular, $targetKind) === null;
    }

    /**
     * Only the titular brings a removed user back (RN-IAM-036).
     *
     * @throws DomainException USER_REACTIVATION_NOT_ALLOWED (403)
     */
    public static function assertMayReactivate(User $manager): void
    {
        if (! self::mayReactivate($manager)) {
            throw DomainException::notAllowed('USER_REACTIVATION_NOT_ALLOWED', 'Só o titular reativa um usuário removido.');
        }
    }

    public static function mayReactivate(User $manager): bool
    {
        return $manager->isTitular();
    }

    /** Why the manager may not remove the target, or null when they may. */
    private static function removalRefusal(User $manager, Uuid $targetId, bool $targetIsTitular, UserKind $targetKind): ?string
    {
        if ($manager->id()->equals($targetId)) {
            return 'Ninguém remove o próprio usuário.';
        }

        if ($targetIsTitular) {
            return 'O titular da conta não pode ser removido.';
        }

        if ($targetKind === UserKind::Professional && ! $manager->isTitular()) {
            return 'Só o titular remove um profissional.';
        }

        return null;
    }
}
