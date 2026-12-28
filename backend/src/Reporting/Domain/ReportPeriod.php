<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;

/**
 * The days a report of patients covers, both ends included and up to 12
 * months (RN-REL-021, RN-REL-023), as midnights in the clinic. It may cross
 * the year (CA-REL-006).
 */
final readonly class ReportPeriod
{
    public const int MAX_MONTHS = 12;

    private function __construct(
        public DateTimeImmutable $from,
        public DateTimeImmutable $to,
    ) {}

    /**
     * @throws DomainException VALIDATION_FAILED with DATE_INVALID, PERIOD_INVALID or PERIOD_TOO_LONG
     */
    public static function fromInput(string $from, string $to, DateTimeZone $timeZone): self
    {
        $violations = new Violations;
        $start = self::day($from, 'from', $timeZone, $violations);
        $end = self::day($to, 'to', $timeZone, $violations);

        if ($start !== null && $end !== null) {
            if ($start > $end) {
                $violations->add(new Violation('PERIOD_INVALID', 'O início do período vem antes do fim.', 'to'));
            } elseif ($end >= CalendarMonths::shift($start, self::MAX_MONTHS)) {
                $violations->add(new Violation('PERIOD_TOO_LONG', 'O período pode ter no máximo 12 meses.', 'to'));
            }
        }

        $violations->throwIfAny();

        /** @var DateTimeImmutable $start */
        /** @var DateTimeImmutable $end */
        return new self($start, $end);
    }

    /** "Y-m-d". */
    public function firstDay(): string
    {
        return $this->from->format('Y-m-d');
    }

    /** "Y-m-d". */
    public function lastDay(): string
    {
        return $this->to->format('Y-m-d');
    }

    private static function day(string $typed, string $field, DateTimeZone $timeZone, Violations $violations): ?DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $typed, $timeZone);

        if ($day === false || $day->format('Y-m-d') !== $typed) {
            $violations->add(new Violation('DATE_INVALID', 'Data inválida.', $field));

            return null;
        }

        return $day;
    }
}
