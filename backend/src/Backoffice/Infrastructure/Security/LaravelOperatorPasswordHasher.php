<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure\Security;

use Illuminate\Contracts\Hashing\Hasher;
use OdontoApp\Backoffice\Application\Port\OperatorPasswordHasher;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPasswordHash;
use SensitiveParameter;

/** Laravel's hasher, Argon2id as configured in config/hashing.php (T-071). */
final class LaravelOperatorPasswordHasher implements OperatorPasswordHasher
{
    /** Hash of a random secret, checked when the e-mail is unknown, so both answers take the same time. */
    private ?string $decoy = null;

    public function __construct(private readonly Hasher $hasher) {}

    public function hash(#[SensitiveParameter] string $password): OperatorPasswordHash
    {
        return new OperatorPasswordHash($this->hasher->make($password));
    }

    public function verify(#[SensitiveParameter] string $password, ?OperatorPasswordHash $hash): bool
    {
        if ($hash === null) {
            $this->decoy ??= $this->hasher->make(bin2hex(random_bytes(16)));
            $this->hasher->check($password, $this->decoy);

            return false;
        }

        return $this->hasher->check($password, $hash->value);
    }
}
