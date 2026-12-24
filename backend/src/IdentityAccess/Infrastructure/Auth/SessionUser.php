<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use OdontoApp\Shared\Application\Tenancy\ClinicMember;
use OdontoApp\Shared\Application\Tenancy\Tenant;

/**
 * The authenticated user as Laravel's session guard sees it: an ID, the password
 * hash (Sanctum's AuthenticateSession compares it to end other sessions after a
 * password change, RN-IAM-018) and the clinic the request works for (ADR-0004 §2).
 * No profile data: use cases read the user from the repository.
 */
final readonly class SessionUser implements Authenticatable, ClinicMember
{
    public function __construct(
        private string $userId,
        private string $passwordHash,
        private Tenant $memberOf,
    ) {}

    public function tenant(): Tenant
    {
        return $this->memberOf;
    }

    public function getAuthIdentifierName(): string
    {
        return 'user_id';
    }

    public function getAuthIdentifier(): string
    {
        return $this->userId;
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return $this->passwordHash;
    }

    /** No "remember me": the session lasts 4 hours of inactivity (RN-IAM-018). */
    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return '';
    }
}
