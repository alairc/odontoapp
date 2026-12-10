<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Tenancy;

use DateTimeZone;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The account a request or job works for (ADR-0004): the clinic and its time
 * zone, which the Clock uses for "today" and deadlines (RN-GER-003).
 */
final readonly class Tenant
{
    public function __construct(
        public Uuid $clinicId,
        public DateTimeZone $timeZone,
    ) {}

    public function equals(self $other): bool
    {
        return $this->clinicId->equals($other->clinicId)
            && $this->timeZone->getName() === $other->timeZone->getName();
    }
}
