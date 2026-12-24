<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Inscrição municipal (RN-ASS-027): kept as typed, because the format changes
 * from one municipality to another. Only letters, digits and the usual
 * separators; no check digit in v1.
 */
final readonly class MunicipalRegistration
{
    public const int MAX_LENGTH = 30;

    public string $value;

    public function __construct(string $value)
    {
        $value = strtoupper(trim($value));

        if ($value === '') {
            throw DomainException::businessRule('TEXT_REQUIRED', 'Preencha este campo.');
        }

        if (strlen($value) > self::MAX_LENGTH || preg_match('#^[A-Z0-9](?:[A-Z0-9./ -]*[A-Z0-9])?$#D', $value) !== 1) {
            throw DomainException::businessRule('MUNICIPAL_REGISTRATION_INVALID', 'Inscrição municipal inválida: use letras, números, ponto, hífen, barra ou espaço (até 30).');
        }

        $this->value = $value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
