<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Password reset links of the current tenant (ADR-0004). */
interface PasswordResetRepository
{
    public function add(PasswordReset $reset): void;

    /**
     * @throws DomainException VERSION_CONFLICT (409)
     */
    public function save(PasswordReset $reset): void;

    /**
     * @throws DomainException PASSWORD_RESET_NOT_FOUND (404)
     */
    public function get(Uuid $id): PasswordReset;

    /** @return list<PasswordReset> the links of the user neither used nor replaced */
    public function openFor(Uuid $userId): array;
}
