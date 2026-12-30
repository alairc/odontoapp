<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Signup;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Phone;

/** Who signs up and becomes the titular (RN-ASS-020): name, e-mail and mobile. */
final readonly class SignupContact
{
    public function __construct(
        public PersonName $name,
        public Email $email,
        public Phone $mobile,
    ) {}

    /**
     * @throws DomainException VALIDATION_FAILED with a violation per broken field
     */
    public static function fromInput(string $name, string $email, string $mobile): self
    {
        $violations = new Violations;

        $parts = [
            $violations->collect('titular.name', static fn (): PersonName => new PersonName($name)),
            $violations->collect('titular.email', static fn (): Email => new Email($email)),
            $violations->collect('titular.mobile', static fn (): Phone => self::mobile($mobile)),
        ];

        $violations->throwIfAny();

        /** @var array{PersonName, Email, Phone} $parts */
        return new self(...$parts);
    }

    private static function mobile(string $value): Phone
    {
        $phone = new Phone($value);

        return $phone->isMobile() ? $phone : throw DomainException::businessRule('MOBILE_INVALID', 'Celular inválido. Informe o DDD e o número, com o 9.');
    }
}
