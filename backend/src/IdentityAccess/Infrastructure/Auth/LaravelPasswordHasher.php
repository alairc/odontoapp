<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Auth;

use Illuminate\Contracts\Hashing\Hasher;
use OdontoApp\IdentityAccess\Application\Port\PasswordHasher;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordHash;
use SensitiveParameter;

/** Laravel's hasher, configured as Argon2id in config/hashing.php (T-071). */
final class LaravelPasswordHasher implements PasswordHasher
{
    /** Hash of a random secret, checked when the e-mail is unknown, so both answers take the same time. */
    private ?string $decoy = null;

    public function __construct(private readonly Hasher $hasher) {}

    public function hash(#[SensitiveParameter] string $password): PasswordHash
    {
        return new PasswordHash($this->hasher->make($password));
    }

    public function verify(#[SensitiveParameter] string $password, ?PasswordHash $hash): bool
    {
        if ($hash === null) {
            $this->decoy ??= $this->hasher->make(bin2hex(random_bytes(16)));
            $this->hasher->check($password, $this->decoy);

            return false;
        }

        return $this->hasher->check($password, $hash->value);
    }
}
