<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain\SavedFilters;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/** The name of a saved filter (RN-REL-026): 3 to 60 characters on one line. */
final readonly class FilterName
{
    public const int MIN_LENGTH = 3;

    public const int MAX_LENGTH = 60;

    public string $value;

    /**
     * @throws DomainException FILTER_NAME_INVALID
     */
    public function __construct(string $value)
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);
        $value = trim((string) preg_replace('/\s+/u', ' ', $normalized === false ? '' : $normalized));

        if (mb_strlen($value) < self::MIN_LENGTH || mb_strlen($value) > self::MAX_LENGTH) {
            throw DomainException::businessRule('FILTER_NAME_INVALID', 'Dê um nome de 3 a 60 caracteres.');
        }

        $this->value = $value;
    }

    /** The key two filters of a user in a report may not share: case and accents ignored. */
    public function key(): string
    {
        $decomposed = Normalizer::normalize(mb_strtolower($this->value), Normalizer::FORM_D);

        return (string) preg_replace('/\p{Mn}/u', '', $decomposed === false ? '' : $decomposed);
    }
}
