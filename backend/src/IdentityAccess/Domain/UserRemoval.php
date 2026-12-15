<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;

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
        if ($manager->id()->equals($target->id())) {
            throw DomainException::notAllowed('USER_REMOVAL_NOT_ALLOWED', 'Ninguém remove o próprio usuário.');
        }

        if ($target->isTitular()) {
            throw DomainException::notAllowed('USER_REMOVAL_NOT_ALLOWED', 'O titular da conta não pode ser removido.');
        }

        if ($target->profile()->kind === UserKind::Professional && ! $manager->isTitular()) {
            throw DomainException::notAllowed('USER_REMOVAL_NOT_ALLOWED', 'Só o titular remove um profissional.');
        }
    }

    /**
     * Only the titular brings a removed user back (RN-IAM-036).
     *
     * @throws DomainException USER_REACTIVATION_NOT_ALLOWED (403)
     */
    public static function assertMayReactivate(User $manager): void
    {
        if (! $manager->isTitular()) {
            throw DomainException::notAllowed('USER_REACTIVATION_NOT_ALLOWED', 'Só o titular reativa um usuário removido.');
        }
    }
}
