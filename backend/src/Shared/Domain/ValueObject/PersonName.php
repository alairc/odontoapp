<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A person's name as typed: Unicode letters (accents included), spaces,
 * apostrophes, hyphens and dots ("Maria D'Ávila", "João da Silva-Neto", "Ana M. Souza").
 * Surrounding and repeated spaces are removed and the text is normalized (NFC),
 * so the same name typed on different devices compares equal.
 *
 * Whether a module requires a full name (first and last) is a rule of that module.
 */
final readonly class PersonName
{
    public const int MAX_LENGTH = 150;

    public string $value;

    public function __construct(string $value)
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);

        // Normalizer and the /u regex both refuse text that is not valid UTF-8.
        if ($normalized === false) {
            throw self::invalid();
        }

        $value = trim((string) preg_replace('/\s+/u', ' ', $normalized));

        if ($value === '') {
            throw DomainException::businessRule('PERSON_NAME_REQUIRED', 'Informe o nome.');
        }

        if (mb_strlen($value) > self::MAX_LENGTH) {
            throw DomainException::businessRule('PERSON_NAME_TOO_LONG', 'O nome pode ter no máximo 150 caracteres.');
        }

        if (preg_match("/^\\p{L}[\\p{L}\\p{M} '’.\\-]*$/u", $value) !== 1) {
            throw self::invalid();
        }

        $this->value = $value;
    }

    /** First word of the name ("Maria" in "Maria da Silva"). */
    public function firstName(): string
    {
        return explode(' ', $this->value)[0];
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private static function invalid(): DomainException
    {
        return DomainException::businessRule('PERSON_NAME_INVALID', 'O nome só pode ter letras, espaços, apóstrofo, hífen e ponto.');
    }
}
