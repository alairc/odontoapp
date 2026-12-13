<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use SensitiveParameter;

/**
 * A new password as typed, before hashing (RN-IAM-012): at least 8 characters,
 * typed twice the same. The upper limit bounds the cost of hashing. Whether it
 * is in a list of leaked passwords is checked by the application (PasswordPolicy),
 * which owns that list.
 */
final readonly class Password
{
    public const int MIN_LENGTH = 8;

    public const int MAX_LENGTH = 128;

    private function __construct(public string $value) {}

    /**
     * Reports every broken rule at once, on the fields password and password_confirmation.
     *
     * @throws DomainException VALIDATION_FAILED
     */
    public static function fromInput(#[SensitiveParameter] string $password, #[SensitiveParameter] string $confirmation): self
    {
        $violations = new Violations;
        $length = mb_strlen($password);

        if ($length < self::MIN_LENGTH) {
            $violations->add(new Violation('PASSWORD_TOO_SHORT', 'A senha precisa ter pelo menos 8 caracteres.', 'password'));
        }

        if ($length > self::MAX_LENGTH) {
            $violations->add(new Violation('PASSWORD_TOO_LONG', 'A senha pode ter no máximo 128 caracteres.', 'password'));
        }

        if (! hash_equals($password, $confirmation)) {
            $violations->add(new Violation('PASSWORD_CONFIRMATION_MISMATCH', 'A confirmação não é igual à senha.', 'password_confirmation'));
        }

        $violations->throwIfAny();

        return new self($password);
    }
}
