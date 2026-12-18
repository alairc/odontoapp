<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Who may change another user's permissions or kind (ADR-0015 §4). Not a key of
 * the catalog: since everyone holds every key by default, a key would let
 * anyone give themselves everything. Both users are of the same clinic: the
 * repository found them under RLS.
 */
final class PermissionManagement
{
    /**
     * RN-IAM-023: nobody changes their own permissions nor the titular's.
     * RN-IAM-022, D-031: the titular changes anyone else's; a Professional only a
     * Collaborator's; a Collaborator nobody's.
     *
     * @throws DomainException PERMISSION_CHANGE_NOT_ALLOWED or PERMISSION_MANAGEMENT_NOT_ALLOWED (403)
     */
    public static function assertMayChangePermissions(User $manager, User $target): void
    {
        if ($manager->id()->equals($target->id())) {
            throw DomainException::notAllowed('PERMISSION_CHANGE_NOT_ALLOWED', 'Ninguém altera as próprias permissões.');
        }

        if ($target->isTitular()) {
            throw DomainException::notAllowed('PERMISSION_CHANGE_NOT_ALLOWED', 'As permissões do titular não podem ser alteradas: ele tem todas, sempre.');
        }

        if ($manager->isTitular()) {
            return;
        }

        if ($manager->profile()->kind !== UserKind::Professional) {
            throw DomainException::notAllowed('PERMISSION_MANAGEMENT_NOT_ALLOWED', 'Só o titular e os profissionais alteram permissões de outros usuários.');
        }

        if ($target->profile()->kind === UserKind::Professional) {
            throw DomainException::notAllowed('PERMISSION_MANAGEMENT_NOT_ALLOWED', 'Só o titular altera as permissões de outro profissional.');
        }
    }

    /** The answer of assertMayChangePermissions as a yes or no, for the screen to show the switches as read-only. */
    public static function mayChangePermissions(User $manager, User $target): bool
    {
        try {
            self::assertMayChangePermissions($manager, $target);
        } catch (DomainException) {
            return false;
        }

        return true;
    }

    /**
     * RN-IAM-024, D-031: the titular changes anyone's kind; a Professional only a
     * Collaborator's; a Collaborator nobody's. The kind gives the prerogative
     * above, hence the same people.
     *
     * @throws DomainException USER_KIND_CHANGE_NOT_ALLOWED (403)
     */
    public static function assertMayChangeKind(User $manager, User $target): void
    {
        if ($manager->isTitular()) {
            return;
        }

        if ($manager->profile()->kind !== UserKind::Professional) {
            throw DomainException::notAllowed('USER_KIND_CHANGE_NOT_ALLOWED', 'Só o titular e os profissionais mudam o tipo de um usuário.');
        }

        if ($target->profile()->kind === UserKind::Professional) {
            throw DomainException::notAllowed('USER_KIND_CHANGE_NOT_ALLOWED', 'Só o titular muda o tipo de um profissional.');
        }
    }

    /** The answer of assertMayChangeKind as a yes or no, for the screen. */
    public static function mayChangeKind(User $manager, User $target): bool
    {
        try {
            self::assertMayChangeKind($manager, $target);
        } catch (DomainException) {
            return false;
        }

        return true;
    }
}
