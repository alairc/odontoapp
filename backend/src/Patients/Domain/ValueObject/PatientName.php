<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\PersonName;

/** The name of the patient: a person's name of 5 to 150 characters (RN-PAC-001). */
final readonly class PatientName
{
    public const int MIN_LENGTH = 5;

    public string $value;

    public function __construct(string $value)
    {
        $name = new PersonName($value);

        if (mb_strlen($name->value) < self::MIN_LENGTH) {
            throw DomainException::businessRule('NAME_TOO_SHORT', 'O nome precisa ter pelo menos 5 caracteres.');
        }

        $this->value = $name->value;
    }
}
