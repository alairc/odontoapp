<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Users of the current tenant (ADR-0004): another clinic's user does not exist here. */
interface UserRepository
{
    /**
     * @throws DomainException EMAIL_IN_USE (409) when the e-mail already logs in anywhere (RN-IAM-011),
     *                         or TITULAR_ALREADY_EXISTS (409) for a second titular (RN-IAM-014)
     */
    public function add(User $user): void;

    /**
     * Saves a changed user, checking the version it was read with.
     *
     * @throws DomainException VERSION_CONFLICT (409)
     */
    public function save(User $user): void;

    /**
     * @throws DomainException USER_NOT_FOUND (404), also for a user of another clinic (RN-IAM-001)
     */
    public function get(Uuid $id): User;

    /** Whether the current clinic already has its titular (RN-IAM-014). */
    public function hasTitular(): bool;
}
