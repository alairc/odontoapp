<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\ValueObject;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The day of an exam request (RN-PRO-021): a real calendar day, never after
 * today in the clinic's time zone (D-082). Kept as "YYYY-MM-DD".
 */
final readonly class RequestDate
{
    public string $value;

    /**
     * @param  string  $today  today in the clinic's time zone, "YYYY-MM-DD"
     *
     * @throws DomainException DATE_INVALID or EXAM_REQUEST_DATE_IN_FUTURE
     */
    public function __construct(string $value, string $today)
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw DomainException::businessRule('DATE_INVALID', 'Informe uma data válida.');
        }

        if ($value > $today) {
            throw DomainException::businessRule('EXAM_REQUEST_DATE_IN_FUTURE', 'A data da solicitação não pode ser futura.');
        }

        $this->value = $value;
    }

    /** A date read back from storage, already checked when it was written. */
    public static function stored(string $value): self
    {
        return new self($value, $value);
    }
}
