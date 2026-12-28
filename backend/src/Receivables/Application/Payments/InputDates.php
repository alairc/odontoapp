<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Payments;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;

/** A date typed as "Y-m-d", read in the clinic's time zone. */
final readonly class InputDates
{
    public function __construct(private Clock $clock) {}

    public function read(?string $date, string $field, string $requiredMessage, Violations $violations): ?DateTimeImmutable
    {
        if ($date === null) {
            $violations->add(new Violation('DATE_REQUIRED', $requiredMessage, $field));

            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->clock->timeZone());

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $violations->add(new Violation('DATE_INVALID', 'Data inválida.', $field));

            return null;
        }

        return $parsed;
    }
}
