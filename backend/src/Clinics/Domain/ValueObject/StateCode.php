<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/** A Brazilian state (UF), as the two upper-case letters of IBGE. */
final readonly class StateCode
{
    private const string PATTERN = '/^(AC|AL|AP|AM|BA|CE|DF|ES|GO|MA|MT|MS|MG|PA|PB|PR|PE|PI|RJ|RN|RS|RO|RR|SC|SP|SE|TO)$/D';

    public string $value;

    public function __construct(string $value)
    {
        $value = strtoupper(trim($value));

        if (preg_match(self::PATTERN, $value) !== 1) {
            throw DomainException::businessRule('STATE_INVALID', 'UF inválida.');
        }

        $this->value = $value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
