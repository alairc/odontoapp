<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\Port\CredentialDirectory;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Restores the user of a session on each request, without Eloquent (ADR-0001)
 * and before any tenant exists: the user's clinic comes from the SECURITY DEFINER
 * lookup, its time zone from Clinics (T-068). Anything missing → no user (401).
 *
 * Credentials are checked only by the LogIn use case, never through this
 * provider, and there is no "remember me" token.
 */
final readonly class IdentityUserProvider implements UserProvider
{
    public function __construct(
        private CredentialDirectory $credentials,
        private ClinicDirectory $clinics,
    ) {}

    public function retrieveById($identifier): ?SessionUser
    {
        try {
            $userId = new Uuid((string) $identifier);
        } catch (DomainException) {
            return null;
        }

        $credentials = $this->credentials->findByUserId($userId);
        $clinic = $credentials === null ? null : $this->clinics->find($credentials->clinicId);

        if ($credentials === null || $clinic === null) {
            return null;
        }

        return new SessionUser($userId->value, $credentials->passwordHash->value, new Tenant($clinic->clinicId, $clinic->timeZone));
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void {}

    /** @param  array<string, mixed>  $credentials */
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Authenticatable
    {
        return null;
    }

    /** @param  array<string, mixed>  $credentials */
    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        return false;
    }

    /** @param  array<string, mixed>  $credentials */
    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void {}
}
