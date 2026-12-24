<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Who may become the titular of an account (RN-BKO-025, RN-IAM-014): another
 * user of the same account, any kind. The account must have a titular to hand
 * over; one without (invitation never accepted) gets a new invitation instead.
 */
final class TitularChange
{
    /**
     * @param  Uuid|null  $current  the titular today
     * @param  bool  $newIsMember  the chosen user belongs to the account (under RLS, another account's user does not exist)
     *
     * @throws DomainException USER_NOT_FOUND, TITULAR_NOT_FOUND or TITULAR_UNCHANGED
     */
    public static function assertAllowed(?Uuid $current, Uuid $new, bool $newIsMember): void
    {
        if (! $newIsMember) {
            throw DomainException::notFound('USER_NOT_FOUND', 'Usuário não encontrado.');
        }

        if ($current === null) {
            throw DomainException::conflict('TITULAR_NOT_FOUND', 'Esta conta ainda não tem titular. Envie de novo o convite do titular.');
        }

        if ($current->equals($new)) {
            throw DomainException::businessRule('TITULAR_UNCHANGED', 'Este usuário já é o titular da conta.');
        }
    }
}
