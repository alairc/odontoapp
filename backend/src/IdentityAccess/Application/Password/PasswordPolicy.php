<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Password;

use OdontoApp\IdentityAccess\Application\Port\CommonPasswords;
use OdontoApp\IdentityAccess\Domain\ValueObject\Password;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use SensitiveParameter;

/**
 * Every rule of a new password at once (RN-IAM-012): length and confirmation
 * (Password) plus the list of common leaked passwords.
 */
final readonly class PasswordPolicy
{
    public function __construct(private CommonPasswords $commonPasswords) {}

    /**
     * @throws DomainException VALIDATION_FAILED with every broken rule
     */
    public function validate(#[SensitiveParameter] string $password, #[SensitiveParameter] string $confirmation): Password
    {
        $violations = new Violations;

        $valid = $violations->collectAll(static fn (): Password => Password::fromInput($password, $confirmation));

        if ($this->commonPasswords->contains($password)) {
            $violations->add(new Violation('PASSWORD_TOO_COMMON', 'Esta senha aparece em listas de senhas vazadas. Escolha outra.', 'password'));
        }

        $violations->throwIfAny();

        /** @var Password $valid */
        return $valid;
    }
}
