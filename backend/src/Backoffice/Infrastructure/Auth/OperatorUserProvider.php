<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Restores the operator of a session on each request, without Eloquent. An
 * operator deactivated, or whose second factor was reset by command, has no
 * session any more (RN-BKO-008, RN-BKO-014). Credentials are checked only by
 * the login use cases, never through this provider.
 */
final readonly class OperatorUserProvider implements UserProvider
{
    public function __construct(private OperatorRepository $operators) {}

    public function retrieveById($identifier): ?OperatorSessionUser
    {
        try {
            $operator = $this->operators->get(new Uuid((string) $identifier));
        } catch (DomainException) {
            return null;
        }

        if (! $operator->isActive() || $operator->totpConfirmedAt() === null) {
            return null;
        }

        return new OperatorSessionUser($operator->id()->value, $operator->name()->value);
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
