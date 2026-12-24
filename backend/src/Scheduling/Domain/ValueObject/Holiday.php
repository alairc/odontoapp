<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A holiday on one day (RN-AGE-040): a national one, worked out by the system
 * and only a warning, or one of the clinic's own, which may block the agenda
 * (D-061). The id is the clinic holiday's; national ones have none.
 */
final readonly class Holiday
{
    public const string NATIONAL = 'national';

    public const string CLINIC = 'clinic';

    public function __construct(
        public CalendarDate $date,
        public string $name,
        public string $source,
        public bool $blocksAgenda,
        public ?Uuid $clinicHolidayId = null,
    ) {}
}
