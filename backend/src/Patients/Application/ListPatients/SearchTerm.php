<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\ListPatients;

/**
 * What the user typed in the patient search (RN-PAC-020). Letters search the
 * name (without accents or case) and the e-mail; a term of digits and mask
 * characters only (".", "-", "(", ")", "/", spaces) also searches the CPF, the
 * mobile and the phone by its digits, so "529.982" and "529982" find the same.
 */
final readonly class SearchTerm
{
    public const int MAX_LENGTH = 150;

    public string $text;

    /** The digits of a numeric term; empty when the term has letters. */
    public string $digits;

    public function __construct(string $text)
    {
        $this->text = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, self::MAX_LENGTH);
        $numeric = $this->text !== '' && preg_match('/^[\d.\-()\/\s]+$/', $this->text) === 1;
        $this->digits = $numeric ? (string) preg_replace('/\D/', '', $this->text) : '';
    }

    public function isEmpty(): bool
    {
        return $this->text === '';
    }

    public function length(): int
    {
        return mb_strlen($this->text);
    }
}
